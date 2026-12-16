'use strict';
// Read a saved candidate as data only. Never execute code from its branch.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { retryRead } = require('./check_editorial_slot.cjs');
const repo = 'oosaka0123-sudo/kanto-surfer-ks';
const api = resource => retryRead(() => JSON.parse(execFileSync('gh',
  ['api', 'repos/' + repo + '/' + resource], { encoding: 'utf8', timeout: 30000 })));

function handoff(branch, commit, open, read = api) {
  const match = /^(?:dot\/recover-kanto-held-|automation\/editorial\/)(morning|evening)-(\d{4}-\d\d-\d\d)$/.exec(branch);
  assert(match && /^[a-f0-9]{40}$/.test(commit), 'Expected research branch and exact commit SHA');
  const [, slot, date] = match;
  const target = 'content/research/' + slot + '/' + date + '.json';
  assert.equal(read('git/ref/heads/' + branch).object.sha, commit, 'Branch moved');
  const main = read('git/ref/heads/main').object.sha;
  const file = read('contents/' + target + '?ref=' + commit);
  assert(file.type === 'file' && file.encoding === 'base64' && file.path === target);
  const bytes = Buffer.from(file.content, 'base64');
  const doc = JSON.parse(bytes.toString('utf8'));
  assert(doc.slot === slot && doc.date === date && file.size === bytes.length, 'Wrong slot/date or incomplete file');
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'ks-research-'));
  try {
    const local = path.join(dir, 'candidate.json');
    fs.writeFileSync(local, bytes, { mode: 0o600 });
    const validate = write => JSON.parse(execFileSync(process.execPath, [
      path.join(__dirname, 'check_editorial_slot.cjs'), '--slot', slot, '--research', local,
      '--resume', commit, ...(write ? ['--open-pr', 'yes'] : []),
    ], { encoding: 'utf8', timeout: 180000 }));
    const verified = validate(false);
    assert.equal(verified.receipts[0].blob, file.sha);
    const tree = read('git/trees/' + main + '?recursive=1');
    assert.equal(tree.truncated, false);
    const saved = tree.tree.find(x => x.path === target);
    const result = { slot, date, commit, blob: file.sha, status: doc.status };
    if (saved) {
      assert(saved.mode === '100644' && saved.sha === file.sha, 'Conflicting main input');
      return { ...result, state: 'already_merged', main };
    }
    const diff = read('compare/' + main + '...' + commit);
    assert(diff.ahead_by === 1 && diff.files?.length === 1 &&
      diff.files[0].filename === target && diff.files[0].status === 'added' &&
      diff.files[0].sha === file.sha, 'Expected one new research JSON only');
    const prs = read('pulls?state=all&head=oosaka0123-sudo:' + encodeURIComponent(branch));
    if (prs.length) {
      assert(prs.length === 1 && prs[0].state === 'open' && prs[0].base.ref === 'main' &&
        prs[0].head.sha === commit, 'Closed, ambiguous or changed PR');
      return { ...result, state: 'awaiting_review', pr: prs[0].html_url };
    }
    if (open) return validate(true);
    return { ...result, state: 'needs_pr', branch };
  } finally {
    fs.rmSync(dir, { recursive: true, force: true });
  }
}
if (require.main === module) {
  const [branch, sha, flag, ...extra] = process.argv.slice(2);
  assert(!extra.length && (!flag || flag === '--open-pr'), 'Unexpected argument');
  const receipt = handoff(branch, sha, flag === '--open-pr');
  console.log(JSON.stringify(receipt));
  if (receipt.state === 'needs_pr') {
    console.error('Verified branch without PR. Run on trusted main with existing GitHub access: node scripts/research_handoff.cjs ' + branch + ' ' + sha + ' --open-pr');
    process.exitCode = 2;
  }
}
module.exports = { handoff };
