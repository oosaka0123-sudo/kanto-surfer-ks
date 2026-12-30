'use strict';
const assert = require('node:assert/strict');
const { openPR, retryRead } = require('../scripts/check_editorial_slot.cjs');
const main = 'a'.repeat(40);
const commit = 'b'.repeat(40);
const input = { path: 'content/research/morning/2026-12-09.json', bytes: Buffer.from('fixture'), sha256: 'fixture', status: 'held' };
const paths = [input], now = () => Date.parse('2026-12-08T23:00:00Z');
function harness(option) {
  const calls = [];
  let refs = 0;
  return { calls, gh: (args, body) => {
    const p = args[1];
    calls.push(p);
    if (p.includes('/git/refs/heads/automation/') && args.includes('PATCH')) {
      assert.deepEqual(body, { sha: commit, force: false });
      return { object: { sha: commit } };
    }
    if (p.endsWith('/git/ref/heads/main')) return { object: { sha: option === 'moving' && ++refs > 1 ? commit : main } };
    if (p.includes('/git/trees/')) return { truncated: option === 'incomplete', tree: option === 'existing' ? [{ path: input.path }] : [] };
    if (p.includes('/pulls?state=open&base=main')) return option === 'open-pr' ? [{ number: 7 }] : [];
    if (p.includes('/pulls/7/files')) return [{ filename: input.path }];
    if (p.includes('/pulls?')) return [];
    if (p.includes('/git/ref/heads/automation/')) return { object: { sha: commit } };
    if (p.includes('/compare/')) return { ahead_by: 1, files: [{ filename: input.path, status: 'added' }] };
    if (['resume', 'empty'].includes(option) && p.endsWith('automation/editorial/morning-2026-12-09'))
      return [{ ref: 'refs/heads/automation/editorial/morning-2026-12-09', object: { sha: option === 'empty' ? main : commit } }];
    if (p.includes('/git/matching-refs/')) return option === 'duplicate' ? [{ ref: 'refs/heads/automation/editorial/morning-2026-12-09' }] : [];
    if (p.endsWith('/git/refs')) { assert.equal(body.sha, main); assert.ok(body.ref.startsWith('refs/heads/automation/editorial/')); return { object: { sha: main } }; }
    if (p.endsWith('/git/blobs')) {
      assert.deepEqual(body, { content: input.bytes.toString('base64'), encoding: 'base64' });
      return { sha: 'c'.repeat(40) };
    }
    if (p.endsWith('/git/trees')) {
      assert.equal(body.base_tree, main);
      assert.deepEqual(body.tree, [{ path: input.path, mode: '100644', type: 'blob', sha: 'c'.repeat(40) }]);
      return { sha: 'd'.repeat(40) };
    }
    if (p.endsWith('/git/commits')) {
      assert.deepEqual(body.parents, [main]);
      assert.equal(body.tree, 'd'.repeat(40));
      return { sha: commit, parents: [{ sha: main }] };
    }
    if (p.includes('/contents/')) return { encoding: 'base64', sha: main, content: option === 'tampered' ? 'YQ==' : input.bytes.toString('base64') };
    if (p.endsWith('/pulls')) { assert.equal(body.base, 'main'); assert.equal(body.draft, true); return { draft: true, head: { sha: commit }, number: 1, html_url: 'https://example.invalid/pull/1' }; }
    throw Error('Unexpected request ' + p);
  } };
}
const normal = harness();
assert.equal(openPR('morning', '2026-12-09', paths, normal.gh, now).status, 'draft_pr_readback_verified');
assert.ok(!normal.calls.includes('graphql'), 'writer must not use GitHub GraphQL');
for (const [option, pattern] of [['existing', /never overwrite/], ['duplicate', /already exists/], ['moving', /Main changed/], ['incomplete', /incomplete/], ['tampered', /readback differs/], ['open-pr', /already on open PR/]]) {
  const h = harness(option);
  assert.throws(() => openPR('morning', '2026-12-09', paths, h.gh, now), pattern);
  assert.ok(!h.calls.some(p => p.endsWith('/pulls')));
  if (option !== 'tampered') assert.ok(!h.calls.some(p => p.endsWith('/git/refs') || p.endsWith('/git/blobs')));
}
assert.throws(() => openPR('morning', '2026-12-08', paths, harness().gh, now), /date changed/);
console.log('PASS writer: REST only, draft only, atomic fast-forward commit, duplicate/no-overwrite, stale JST, incomplete tree, moving main and readback failure');
const recovered = harness('resume');
const nextDay = () => now() + 86400000;
assert.equal(openPR('morning', '2026-12-09', paths, recovered.gh, nextDay, commit).receipts[0].commit, commit);
assert(!recovered.calls.some(p => p.endsWith('/git/refs')));
assert.throws(() => openPR('morning', '2026-12-09', paths, recovered.gh, nextDay, main), /Unexpected recovery/);
let posts = 0;
const lost = harness();
const result = openPR('morning', '2026-12-09', paths, (args, body) => {
  if (args[1].endsWith('/pulls')) { posts++; throw Error('ETIMEDOUT'); }
  if (posts && args[1].includes('/pulls?')) return [{
    state: 'open', draft: true, head: { sha: commit }, base: { ref: 'main' }, number: 2, html_url: 'https://example.invalid/pull/2',
  }];
  return lost.gh(args, body);
}, now);
assert.equal(posts, 1);
assert.equal(result.pr, 'https://example.invalid/pull/2');
for (const [read, message, expected] of [[true, 'HTTP 503', 3], [false, 'ETIMEDOUT', 1], [true, 'HTTP 403', 1]]) {
  let tries = 0;
  assert.throws(() => retryRead(() => { tries++; throw Error(message); }, read));
  assert.equal(tries, expected);
}
console.log('PASS recovery, lost POST response, bounded read retries and permanent errors');
const empty = harness('empty');
assert.equal(openPR('morning', '2026-12-09', paths, empty.gh, now).receipts[0].commit, commit);
assert(!empty.calls.some(p => p.endsWith('/git/refs')));

// Replay checked-in independent reports without submitting historical data.
const { spawnSync } = require('node:child_process');
const path = require('node:path');
for (const [slot, date, day] of [['morning', '2026-12-06', '2026-12-06'], ['evening', '2026-11-30', '2026-11-29']]) {
  const run = (time, ...extra) => spawnSync(process.execPath, ['scripts/check_editorial_slot.cjs', '--slot', slot,
    '--research', 'content/research/' + slot + '/' + date + '.json', '--now', time, ...extra],
  { cwd: path.resolve(__dirname, '..'), encoding: 'utf8' });
  const before = run(day + 'T23:59:59+09:00');
  assert.equal(before.status, 0, before.stderr);
  const receipt = JSON.parse(before.stdout);
  assert.equal(receipt.date, date);
  assert.equal(receipt.receipts[0].status, 'partial');
  const after = run(day + 'T15:00:00Z');
  assert.equal(after.status, 1);
  assert.match(after.stderr, /research: expected/);
  const late = run(day + 'T15:00:00Z', '--late-evening', 'yes');
  if (slot === 'morning') assert.match(late.stderr, /evening research only/);
  else {
    assert.equal(late.status, 0, late.stderr);
    assert.equal(JSON.parse(late.stdout).date, date);
    assert.equal(run(date + 'T15:00:00Z', '--late-evening', 'yes').status, 1);
  }
}
console.log('PASS saved partial reports before and after JST midnight');

for (const option of ['normal', 'tampered', 'extra']) {
  const h = harness(option);
  let mutations = 0;
  const save = () => openPR('morning', '2026-12-09', paths, (args, body) => {
    if (args.includes('PATCH')) { mutations++; throw Error('ETIMEDOUT'); }
    const value = h.gh(args, body);
    if (args[1].includes('/compare/')) {
      value.status = 'ahead';
      if (option === 'extra') value.files.push({ filename: 'other', status: 'added' });
    }
    return value;
  }, now);
  if (option === 'normal') assert.equal(save().receipts[0].commit, commit);
  else assert.throws(save, /readback differs|Unexpected branch changes/);
  assert.equal(mutations, 1);
  assert.equal(h.calls.filter(p => p.endsWith('/pulls')).length, option === 'normal' ? 1 : 0);
}

// Session branch mode: commit locally and push to this session's own claude/ branch (no API ref writes).
{
  const own = 'claude/project-thread-abc123';
  function sessionHarness(option) {
    const calls = [], gits = [];
    let pushed = false;
    const base = harness();
    const ghCall = (args, body) => {
      const p = args[1];
      calls.push(p);
      if (p.endsWith('/git/matching-refs/heads/' + own)) {
        if (option === 'busy') return [{ ref: 'refs/heads/' + own, object: { sha: 'e'.repeat(40) } }];
        if (option === 'lost' && pushed) return [{ ref: 'refs/heads/' + own, object: { sha: commit } }];
        return [];
      }
      if (p.includes('/compare/')) return { status: 'ahead', ahead_by: 1, files: [{ filename: input.path, status: 'added' }] };
      if (p.includes('/git/ref/heads/claude/')) return { object: { sha: commit } };
      if (p.endsWith('/git/blobs') || p.endsWith('/git/trees') || p.endsWith('/git/commits') || p.endsWith('/git/refs'))
        throw Error('API write must not be used in session branch mode: ' + p);
      if (p.endsWith('/pulls')) { assert.equal(body.head, own); return base.gh(args, body); }
      return base.gh(args, body);
    };
    const gitCall = (argv, data, env) => {
      gits.push(argv.join(' '));
      if (argv[0] === 'rev-parse') return option === 'stale' ? 'f'.repeat(40) : main;
      if (argv[0] === 'hash-object') { assert.ok(Buffer.isBuffer(data) && data.equals(input.bytes)); return 'c'.repeat(40); }
      if (argv[0] === 'write-tree') { assert.ok(env.GIT_INDEX_FILE); return 'd'.repeat(40); }
      if (argv[0] === 'read-tree' || argv[0] === 'update-index') { assert.ok(env.GIT_INDEX_FILE); return ''; }
      if (argv[0] === 'commit-tree') { assert.deepEqual(argv.slice(1, 4), ['d'.repeat(40), '-p', main]); return commit; }
      if (argv[0] === 'push') {
        assert.ok(!argv.some(x => /force|^\+/.test(x)), 'push must not force');
        assert.equal(argv.at(-1), commit + ':refs/heads/' + own);
        pushed = true;
        if (option === 'lost') throw Error('ETIMEDOUT');
        return '';
      }
      return '';
    };
    return { calls, gits, ghCall, gitCall };
  }
  const ok = sessionHarness();
  const saved = openPR('morning', '2026-12-09', paths, ok.ghCall, now, undefined, false, { branch: own, gitCall: ok.gitCall });
  assert.equal(saved.status, 'draft_pr_readback_verified');
  assert.equal(saved.receipts[0].commit, commit);
  assert.ok(ok.gits.some(x => x.startsWith('push')));
  const lost = sessionHarness('lost');
  assert.equal(openPR('morning', '2026-12-09', paths, lost.ghCall, now, undefined, false, { branch: own, gitCall: lost.gitCall }).receipts[0].commit, commit);
  for (const [option, branch, pattern] of [['busy', own, /other commits/], ['stale', own, /Local fetch/], [undefined, 'automation/x', /claude\//], [undefined, 'claude/../main', /claude\//]]) {
    const h = sessionHarness(option);
    assert.throws(() => openPR('morning', '2026-12-09', paths, h.ghCall, now, undefined, false, { branch, gitCall: h.gitCall }), pattern);
    assert.ok(!h.gits.some(x => x.startsWith('push')));
    assert.ok(!h.calls.some(p => p.endsWith('/pulls')));
  }
  console.log('PASS session branch: local commit, plain push to own claude/ branch, lost push response, busy/stale/invalid branch refused');
}
