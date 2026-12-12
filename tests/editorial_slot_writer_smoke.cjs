'use strict';
const assert = require('node:assert/strict');
const { openPR } = require('../scripts/check_editorial_slot.cjs');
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
    if (p.endsWith('/git/ref/heads/main')) return { object: { sha: option === 'moving' && ++refs > 1 ? commit : main } };
    if (p.includes('/git/trees/')) return { truncated: option === 'incomplete', tree: option === 'existing' ? [{ path: input.path }] : [] };
    if (p.includes('/git/matching-refs/')) return option === 'duplicate' ? [{ ref: 'refs/heads/automation/editorial/morning-2026-12-09' }] : [];
    if (p.endsWith('/git/refs')) { assert.equal(body.sha, main); assert.ok(body.ref.startsWith('refs/heads/automation/editorial/')); return { object: { sha: main } }; }
    if (p === 'graphql' && body.query.startsWith('query')) return { data: { repository: { pullRequests: { pageInfo: { hasNextPage: false }, nodes: option === 'open-pr' ? [{ number: 7, files: { pageInfo: { hasNextPage: false }, nodes: [{ path: input.path }] } }] : [] } } } };
    if (p === 'graphql') {
      const x = body.variables.input;
      assert.equal(x.expectedHeadOid, main);
      assert.deepEqual(x.fileChanges.additions, [{ path: input.path, contents: input.bytes.toString('base64') }]);
      return { data: { createCommitOnBranch: { commit: { oid: commit } } } };
    }
    if (p.includes('/contents/')) return { encoding: 'base64', sha: main, content: option === 'tampered' ? 'YQ==' : input.bytes.toString('base64') };
    if (p.endsWith('/pulls')) { assert.equal(body.base, 'main'); assert.equal(body.draft, true); return { number: 1, html_url: 'https://example.invalid/pull/1' }; }
    throw Error('Unexpected request ' + p);
  } };
}
const normal = harness();
assert.equal(openPR('morning', '2026-12-09', paths, normal.gh, now).status, 'draft_pr_readback_verified');
for (const [option, pattern] of [['existing', /never overwrite/], ['duplicate', /already exists/], ['moving', /Main changed/], ['incomplete', /incomplete/], ['tampered', /readback differs/], ['open-pr', /already on open PR/]]) {
  const h = harness(option);
  assert.throws(() => openPR('morning', '2026-12-09', paths, h.gh, now), pattern);
  assert.ok(!h.calls.some(p => p.endsWith('/pulls')));
  if (option !== 'tampered') assert.ok(!h.calls.some(p => p.endsWith('/git/refs')));
}
assert.throws(() => openPR('morning', '2026-12-08', paths, harness().gh, now), /date changed/);
console.log('PASS writer: draft only, atomic exact-head commit, duplicate/no-overwrite, stale JST, incomplete tree, moving main and readback failure');
