'use strict';
// Dry-run by default. Explicit --open-pr yes can create an isolated draft PR; never merges or deploys.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const { createHash } = require('node:crypto');
const root = path.resolve(__dirname, '..');
const config = path.join(root, 'config/representative-spots.json');
const repo = 'oosaka0123-sudo/kanto-surfer-ks';
const hash = bytes => createHash('sha256').update(bytes).digest('hex');
const jstDate = t => new Date(t + 9 * 3600000).toISOString().slice(0, 10);
function args(argv) {
  const out = {};
  for (let i = 0; i < argv.length; i += 2) {
    const k = argv[i], v = argv[i + 1];
    assert(/^--(slot|research|editorial|data-dir|ref|now|open-pr|resume|late-evening|branch)$/.test(k) && v && !v.startsWith('--') && !(k in out), 'Unknown, duplicate or missing option: ' + k);
    out[k] = v;
  }
  return out;
}
function execute(bin, argv, input) {
  const p = spawnSync(bin, argv, { input, encoding: 'utf8', timeout: 30000, windowsHide: true });
  if (p.error || p.status !== 0) throw Error(p.error?.message || String(p.stderr || p.stdout).trim().slice(0, 1500));
  return p.stdout;
}
function git(argv, input, env) {
  const p = spawnSync('git', argv, { input, cwd: root, encoding: 'utf8', timeout: 60000, windowsHide: true,
    env: env ? { ...process.env, ...env } : process.env });
  if (p.error || p.status !== 0) throw Error(p.error?.message || String(p.stderr || p.stdout).trim().slice(0, 1500));
  return p.stdout.trim();
}
// Claude sessions may push only to their own claude/ branch, and GitHub refuses ref creation
// through the API there (HTTP 403). In that case build the one commit locally and push it.
function pushToSessionBranch(branch, main, changes, message, gitCall = git) {
  gitCall(['fetch', '--quiet', 'origin', 'main']);
  assert(gitCall(['rev-parse', 'FETCH_HEAD']) === main, 'Local fetch of main differs from GitHub main');
  const index = path.join(os.tmpdir(), 'kanto-slot-index-' + process.pid + '-' + Date.now());
  const env = { GIT_INDEX_FILE: index };
  try {
    gitCall(['read-tree', main], undefined, env);
    for (const x of changes) {
      const blob = gitCall(['hash-object', '-w', '--stdin'], x.bytes);
      assert(/^[a-f0-9]{40}$/.test(blob), 'Invalid local blob');
      gitCall(['update-index', '--add', '--cacheinfo', '100644,' + blob + ',' + x.path], undefined, env);
    }
    const tree = gitCall(['write-tree'], undefined, env);
    const ident = { GIT_AUTHOR_NAME: 'Kanto editorial slot', GIT_AUTHOR_EMAIL: 'noreply@anthropic.com',
      GIT_COMMITTER_NAME: 'Kanto editorial slot', GIT_COMMITTER_EMAIL: 'noreply@anthropic.com' };
    const commit = gitCall(['commit-tree', tree, '-p', main, '-m', message], undefined, ident);
    assert(/^[a-f0-9]{40}$/.test(commit), 'Invalid local commit');
    // Plain push: no force, so it is refused if the branch already moved past main.
    gitCall(['push', '--quiet', 'origin', commit + ':refs/heads/' + branch]);
    return commit;
  } finally {
    try { fs.rmSync(index, { force: true }); } catch { /* temporary index only */ }
  }
}
function gh(argv, body) {
  const read = !body;
  return retryRead(() => JSON.parse(execute('gh', argv, body && JSON.stringify(body))), read);
}
function retryRead(run, read = true) {
  for (let attempt = 0; ; attempt++) {
    try { return run(); }
    catch (error) {
      if (!read || attempt >= 2 || !/ETIMEDOUT|ECONNRESET|timeout|unexpected EOF|HTTP 50[0234]/i.test(error.message)) throw error;
      Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 500 * 2 ** attempt);
    }
  }
}
function getContent(target, ref, ghCall = gh) {
  return ghCall(['api', 'repos/' + repo + '/contents/' + target + '?ref=' + ref]);
}
function checkBytes(res, bytes, target) {
  assert(res.encoding === 'base64' && /^[a-f0-9]{40}$/.test(res.sha) &&
    Buffer.from(res.content, 'base64').equals(bytes), 'GitHub readback differs: ' + target);
  return res.sha;
}
function openPR(slot, date, changes, ghCall = gh, now = Date.now, resume, late = false, session = {}) {
  const prefix = 'repos/' + repo;
  const main = ghCall(['api', prefix + '/git/ref/heads/main']).object.sha;
  assert(/^[a-f0-9]{40}$/.test(main), 'Invalid main commit');
  const tree = ghCall(['api', prefix + '/git/trees/' + main + '?recursive=1']);
  assert(tree.truncated === false && Array.isArray(tree.tree), 'Main tree incomplete');
  for (const x of changes) {
    assert(!tree.tree.some(f => f.path === x.path), 'Existing main input; never overwrite: ' + x.path);
  }
  if (late) assert(!resume && slot === 'evening' && changes.length === 1 &&
    changes[0].path === 'content/research/evening/' + date + '.json', 'Late recovery requires evening research only');
  const current = () => jstDate(now() + (slot === 'evening' && !late ? 86400000 : 0));
  assert(resume ? date <= current() : date === current(), 'JST date changed during validation');
  const primary = 'automation/editorial/' + slot + '-' + date;
  const candidates = [primary];
  if (changes.some(x => x.path.startsWith('content/research/'))) {
    candidates.push('dot/recover-kanto-held-' + slot + '-' + date);
  }
  const existing = [];
  for (const name of candidates) {
    const refs = ghCall(['api', prefix + '/git/matching-refs/heads/' + name]);
    const hit = refs.find(x => x.ref === 'refs/heads/' + name);
    if (hit) existing.push({ name, sha: hit.object?.sha });
  }
  assert(existing.length <= 1, 'Multiple slot branches; inspect manually');
  const own = session.branch;
  if (own) {
    assert(/^claude\/[A-Za-z0-9._\/-]{1,100}$/.test(own) && !own.includes('..'), '--branch must be this session\'s claude/ branch');
    assert(!resume && !existing.length, 'A slot branch already exists; inspect before saving from a session branch');
    const refs = ghCall(['api', prefix + '/git/matching-refs/heads/' + own]);
    const hit = refs.find(x => x.ref === 'refs/heads/' + own);
    assert(!hit || hit.object?.sha === main, 'Session branch already has other commits; use a fresh session branch');
  }
  const branch = own || existing[0]?.name || primary;
  // A lost ref creation response can leave a branch pointing to unchanged main.
  const empty = branch === primary && existing[0]?.sha === main &&
    changes.length === 1 && changes[0].path === 'content/research/' + slot + '/' + date + '.json';
  if (resume) {
    assert(existing[0]?.sha === resume && changes.length === 1 &&
      changes[0].path === 'content/research/' + slot + '/' + date + '.json', 'Unexpected recovery branch or input');
    const diff = ghCall(['api', prefix + '/compare/' + main + '...' + resume]);
    assert(diff.ahead_by === 1 && diff.files?.length === 1 && diff.files[0].status === 'added' &&
      diff.files[0].filename === changes[0].path, 'Recovery must only add this research file');
  } else assert(empty || !existing.length, 'Slot branch already exists; inspect before resuming: ' + branch);
  // REST only: Claude Code sessions cannot use GitHub GraphQL.
  const open = ghCall(['api', prefix + '/pulls?state=open&base=main&per_page=100']);
  assert(Array.isArray(open) && open.length < 100, 'Could not fully check open PRs for overlap');
  for (const pr of open) {
    const files = ghCall(['api', prefix + '/pulls/' + pr.number + '/files?per_page=100']);
    assert(Array.isArray(files) && files.length < 100, 'Could not fully check files on open PR #' + pr.number);
    assert(!files.some(f => changes.some(x => x.path === f.filename)), 'Input already on open PR #' + pr.number);
  }
  const before = ghCall(['api', prefix + '/git/ref/heads/main']).object.sha;
  assert(before === main, 'Main changed during preflight, rerun from scratch');
  const prior = () => ghCall(['api', prefix + '/pulls?state=all&head=oosaka0123-sudo:' + encodeURIComponent(branch)]);
  assert(prior().length === 0, 'Slot PR already exists or closed');
  let commit = resume;
  if (own) {
    assert(current() === date, 'JST date changed before write');
    const message = 'Stage ' + date + ' ' + slot + ' Kanto inputs';
    try { commit = pushToSessionBranch(own, main, changes, message, session.gitCall); }
    catch (error) {
      // A lost push response may follow a successful push. Accept it only if the branch is exactly one
      // commit ahead of main and adds just these files; otherwise stop for inspection.
      const tip = ghCall(['api', prefix + '/git/matching-refs/heads/' + own]).find(x => x.ref === 'refs/heads/' + own)?.object?.sha;
      if (!tip || tip === main) throw error;
      const diff = ghCall(['api', prefix + '/compare/' + main + '...' + tip]);
      assert(diff.status === 'ahead' && diff.ahead_by === 1 && diff.files?.length === changes.length &&
        changes.every(x => diff.files.some(f => f.status === 'added' && f.filename === x.path)),
        'Unexpected branch changes after lost push response');
      commit = tip;
    }
    assert(/^[a-f0-9]{40}$/.test(commit), 'Missing commit SHA; inspect the session branch before retrying');
  } else if (!resume) {
    assert(current() === date, 'JST date changed before write');
    if (!empty) {
      const ref = ghCall(['api', prefix + '/git/refs', '--input', '-'], { ref: 'refs/heads/' + branch, sha: main });
      assert(ref.object.sha === main, 'Unexpected staging branch head');
    }
    // One commit on top of main with exactly these files, made with the REST git data API.
    // The ref update is a fast-forward only (force: false), so it fails if the branch moved.
    const blobs = changes.map(x => ghCall(['api', prefix + '/git/blobs', '--input', '-'],
      { content: x.bytes.toString('base64'), encoding: 'base64' }).sha);
    const newTree = ghCall(['api', prefix + '/git/trees', '--input', '-'], {
      base_tree: main, tree: changes.map((x, i) => ({ path: x.path, mode: '100644', type: 'blob', sha: blobs[i] })),
    }).sha;
    const made = ghCall(['api', prefix + '/git/commits', '--input', '-'], {
      message: 'Stage ' + date + ' ' + slot + ' Kanto inputs', tree: newTree, parents: [main],
    });
    assert(/^[a-f0-9]{40}$/.test(made?.sha) && (!made.parents || (made.parents.length === 1 && made.parents[0].sha === main)),
      'Unexpected staging commit');
    try {
      const moved = ghCall(['api', prefix + '/git/refs/heads/' + branch, '-X', 'PATCH', '--input', '-'], { sha: made.sha, force: false });
      commit = moved?.object?.sha;
    } catch (error) {
      // A lost ref update response may follow a successful update. Never replay it.
      if (!/ETIMEDOUT|ECONNRESET|timeout|unexpected EOF|HTTP 50[0234]/i.test(error.message)) throw error;
      const tip = ghCall(['api', prefix + '/git/ref/heads/' + branch]).object.sha;
      if (tip === main || !/^[a-f0-9]{40}$/.test(tip)) throw error;
      const diff = ghCall(['api', prefix + '/compare/' + main + '...' + tip]);
      assert(diff.status === 'ahead' && diff.ahead_by === 1 && diff.files?.length === changes.length &&
        changes.every(x => diff.files.some(f => f.status === 'added' && f.filename === x.path)),
        'Unexpected branch changes after lost commit response');
      commit = tip;
    }
    assert(/^[a-f0-9]{40}$/.test(commit), 'Missing commit SHA; inspect staging branch before retrying');
  }
  const receipts = changes.map(x => ({
    path: x.path, status: x.status, sha256: x.sha256, commit, blob: checkBytes(getContent(x.path, commit, ghCall), x.bytes, x.path),
  }));
  const stagedKinds = receipts.map(x => '- ' + x.path + ' (' + x.status + ')').join('\n');
  const head = ghCall(['api', prefix + '/git/ref/heads/' + branch]);
  assert(head.object.sha === commit, 'Staging branch moved');
  assert(ghCall(['api', prefix + '/git/ref/heads/main']).object.sha === main, 'Main changed before PR');
  const payload = {
    title: 'Stage Kanto editorial ' + slot + ' / ' + date,
    head: branch, base: 'main', draft: true,
    body: '## 変更内容\n' + stagedKinds
      + '\n\n## テスト結果\nSlot validator and exact GitHub readback passed. '
      + commit + '\n\n## 未確認の点\nCI and production are not yet verified. No merge or deployment performed.',
  };
  let pr;
  try { pr = ghCall(['api', prefix + '/pulls', '--input', '-'], payload); }
  catch (error) {
    // A lost POST response is not permission to POST twice.
    const matches = prior().filter(p => p.state === 'open' && p.base.ref === 'main' && p.head.sha === commit);
    if (matches.length !== 1) throw error;
    [pr] = matches;
  }
  assert(pr.head.sha === commit && pr.draft === true, 'PR head or draft state changed');
  assert(Number.isInteger(pr.number) && typeof pr.html_url === 'string', 'Missing PR receipt; inspect the slot branch');
  return { status: 'draft_pr_readback_verified', slot, date, pr: pr.html_url, receipts };
}
function check(argv) {
  const a = args(argv), slot = a['--slot'];
  assert(['morning', 'evening'].includes(slot), 'Specify --slot morning|evening');
  assert(a['--research'] || a['--editorial'], 'Supply --research and/or --editorial candidate JSON');
  assert(!a['--open-pr'] || a['--open-pr'] === 'yes', '--open-pr requires explicit yes');
  assert(!a['--branch'] || a['--open-pr'] === 'yes', '--branch is only for --open-pr yes');
  assert(!(a['--open-pr'] && (a['--ref'] || a['--now'])), 'Writer needs current JST and cannot be combined with readback');
  if (a['--ref']) assert(/^[a-f0-9]{40}$/.test(a['--ref']), '--ref is an exact GitHub commit SHA');
  // --now is useful for local fixtures only. Production readback always binds to current JST.
  assert(!(a['--ref'] && a['--now']), 'Readback must use real current JST');
  const resume = a['--resume'];
  const late = a['--late-evening'];
  if (late) assert(late === 'yes' && slot === 'evening' && a['--research'] && !a['--editorial'] && !resume,
    'Late recovery requires evening research only');
  if (resume) assert(/^[a-f0-9]{40}$/.test(resume) && a['--research'] && !a['--editorial'] &&
    !a['--ref'] && !a['--now'], 'Resume needs an exact research commit only');
  const candidate = resume && fs.readFileSync(a['--research']);
  const now = resume ? Date.parse(JSON.parse(candidate).generated_at) :
    a['--now'] ? Date.parse(a['--now']) : Date.now();
  assert(!resume || now <= Date.now(), 'Future recovery candidate');
  assert(Number.isFinite(now), 'Invalid time');
  const date = jstDate(now + (slot === 'evening' && !late ? 86400000 : 0));
  const stage = fs.mkdtempSync(path.join(os.tmpdir(), 'kanto-slot-check-'));
  try {
    const spots = JSON.parse(fs.readFileSync(config, 'utf8')).spots;
    assert(spots.length === 9);
    const site = path.join(stage, 'site');
    fs.mkdirSync(path.join(site, 'data'), { recursive: true });
    const files = ['index.html', ...spots.map(s => 'spots/' + s.slug + '/index.html')];
    for (const name of files) {
      const f = path.join(site, name);
      fs.mkdirSync(path.dirname(f), { recursive: true });
      fs.writeFileSync(f, '<!doctype html><html><head></head><body><main><section class="forecast-section" data-forecast>Unmodified baseline</section></main></body></html>');
    }
    const inputs = [
      ['--research', 'research', 'render_research_v2.cjs', '--research-dir'],
      ['--editorial', 'model-editorial', 'render_model_rankings.cjs', '--editorial-dir'],
    ];
    const receipts = [], changes = [];
    for (const [flag, kind, script, rendererFlag] of inputs) {
      if (!a[flag]) continue;
      const bytes = candidate || fs.readFileSync(a[flag]), doc = JSON.parse(bytes.toString('utf8'));
      assert(doc.slot === slot && doc.date === date, kind + ': expected ' + slot + '/' + date);
      const base = path.join(stage, kind), f = path.join(base, slot, date + '.json');
      fs.mkdirSync(path.dirname(f), { recursive: true });
      fs.writeFileSync(f, bytes);
      const options = ['--root', site, '--config', config, rendererFlag, base, '--now', new Date(now).toISOString()];
      if (kind === 'model-editorial') {
        assert(a['--data-dir'], '--editorial requires nine exact model data files with --data-dir');
        options.push('--data-dir', path.resolve(a['--data-dir']));
      }
      const log = execute(process.execPath, [path.join(root, 'scripts', script), ...options]);
      if (kind === 'research') {
        const field = slot === 'morning' ? 'morning' : late ? 'prior' : 'tomorrow';
        assert(['held', 'partial', 'published'].includes(doc.status) &&
          log.includes(field + '=' + doc.status) && log.includes('10 pages staged'), 'Research renderer did not adopt candidate');
      } else {
        assert(log.includes('PASS: applied nine validated editorial articles for ' + slot + '/' + date),
          'Editorial renderer rejected candidate; inspect slot/model drift before publication');
      }
      const target = 'content/' + kind + '/' + slot + '/' + date + '.json';
      const receipt = { path: target, sha256: hash(bytes), status: doc.status };
      const verify = a['--ref'] || (resume && !a['--open-pr'] ? resume : undefined);
      if (verify) {
        receipt.commit = verify;
        receipt.blob = checkBytes(getContent(target, verify), bytes, target);
      }
      receipts.push(receipt);
      changes.push({ ...receipt, bytes });
    }
    console.log(JSON.stringify(a['--open-pr'] ? openPR(slot, date, changes, gh, Date.now, resume, !!late, { branch: a['--branch'] }) : { status: (a['--ref'] || resume) ? 'readback_verified' : 'staged_not_saved', date, slot, receipts }));
  } finally {
    fs.rmSync(stage, { recursive: true, force: true });
  }
}
if (require.main === module) {
  try { check(process.argv.slice(2)); }
  catch (e) { console.error('BLOCKED: ' + e.message); process.exitCode = 1; }
}
module.exports = { openPR, retryRead };
