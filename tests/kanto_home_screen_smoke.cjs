'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const enhanced = process.argv[2] || 'build/pages';
const before = process.argv[3];
const read = file => fs.readFileSync(path.join(enhanced, file));
const head = '<link rel="manifest" href="/kanto.webmanifest"><link rel="apple-touch-icon" sizes="180x180" href="/app-icons/icon-180.png">';
const link = '<a href="/app/">アプリとして追加</a>';
function entries(root, current = '') {
    return fs.readdirSync(path.join(root, current), {withFileTypes: true}).flatMap(e => {
        const f = path.posix.join(current, e.name);
        return e.isDirectory() ? entries(root, f) : [f];
    });
}
const m = JSON.parse(read('kanto.webmanifest'));
assert.equal(m.id, '/');
assert.equal(m.scope, '/');
assert.equal(m.start_url, '/');
assert.equal(m.display, 'standalone');
assert.equal(m.name, '関東サーファーKS');
assert.equal(m.lang, 'ja');
assert.deepEqual(m.icons.map(x => x.sizes), ['192x192', '512x512']);
for (const {src,sizes} of [...m.icons,{src:'/app-icons/icon-180.png',sizes:'180x180'}]) {
    const png = read(src.slice(1));
    assert.equal(png.subarray(0,8).toString('hex'), '89504e470d0a1a0a');
    assert.equal(png.readUInt32BE(16)+'x'+png.readUInt32BE(20), sizes);
}
const help = read('app/index.html').toString();
assert(help.includes('name="robots" content="noindex,follow"'));
assert(help.includes('Android（Chrome）') && help.includes('iPhone（Safari）'));
assert(help.includes('インターネット接続が必要') && help.includes('id="guides"'));
for (const s of m.shortcuts) {
    const url = new URL(s.url,'https://kanto.rss7.net');
    assert.equal(url.origin,'https://kanto.rss7.net');
    assert(read(url.pathname.slice(1)+'index.html').length > 0);
}
assert(!read('sitemap.xml').toString().includes('/app/'));
const pages = entries(enhanced).filter(f => f.endsWith('.html') && read(f).includes('</head>'));
for (const p of pages) {
    const html = read(p).toString();
    assert.equal(html.split(head).length, 2, p);
    assert(html.includes('href="/favicon.svg"'), p);
    if (html.includes('class="trust-links"')) assert.equal(html.split(link).length, 2, p);
    assert(!html.includes('serviceWorker.register'), p);
}
if (before) {
    const old = entries(before);
    assert.deepEqual(entries(enhanced).filter(f => !old.includes(f)).sort(),
        ['app-icons/icon-180.png','app-icons/icon-192.png','app-icons/icon-512.png','app/index.html','kanto.webmanifest'].sort());
    for (const p of old) {
        const original = fs.readFileSync(path.join(before, p));
        if (!pages.includes(p)) assert(read(p).equals(original), p);
        else assert.equal(read(p).toString().replace(head+'\n','').replace(link,''), original.toString(), p);
    }
}
console.log('PASS Kanto install manifest, branded PNG dimensions, '+pages.length+' HTML routes, install help, favicon, and byte-for-byte additive scope.');
