'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const enhanced = process.argv[2] || 'build/pages';
const before = process.argv[3];
const read = file => fs.readFileSync(path.join(enhanced, file));
const head = '<link rel="manifest" href="/kanto.webmanifest"><link rel="apple-touch-icon" sizes="180x180" href="/app-icons/icon-180.png">';
const installBlock = /<!-- kanto-install:start -->[\s\S]*?<!-- kanto-install:end -->/g;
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
    assert.equal((html.match(installBlock)||[]).length, 1, p);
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
        else assert.equal(read(p).toString().replace(installBlock,'').replace(head+'\n','').replace(link,''), original.toString(), p);
    }
}
const vm = require('node:vm');
const script = help.match(/<!-- kanto-install:start -->[\s\S]*?<script>([\s\S]*?)<\/script>/)[1];
function simulate({ua='Android',route='/',stored={},storageFails=false,standalone=false,overlay=false}={}) {
    const listeners={}, docListeners={}, nodes={}, fields={};
    function node() { return {hidden:false,events:{},addEventListener(k,v){this.events[k]=v;},setAttribute(){},prepend(x){this.firstChild=x;},appendChild(x){nodes[x.id]=x;},querySelector(k){return fields[k]||(fields[k]=node());}}; }
    const group=node(), overlayGroup=node(), body=node(), doc={readyState:'complete',hidden:false,body,querySelector:selector=>selector.startsWith('#ko-full-menu')?(overlay?overlayGroup:null):group,createElement:node,addEventListener(k,v){docListeners[k]=v;}};
    group.appendChild=child=>{nodes[child.id]=child;child.menuTarget='standard';}; overlayGroup.appendChild=child=>{nodes[child.id]=child;child.menuTarget='overlay';};
    let timer, navigated;
    const window={matchMedia:q=>({matches:standalone&&q.includes('standalone'),addEventListener(){}}),addEventListener(k,v){listeners[k]=v;},setTimeout(f){timer=f;}};
    const localStorage={getItem(k){if(storageFails)throw Error('blocked');return stored[k]||null;},setItem(k,v){if(storageFails)throw Error('blocked');stored[k]=v;}};
    vm.runInNewContext(script,{window,document:doc,navigator:{userAgent:ua},location:{pathname:route,assign(v){navigated=v;}},localStorage,Date,performance:{now:()=>0}});
    return {listeners,nodes,fields,tick:()=>timer(),stored,navigation:()=>navigated};
}
async function checkInstall(){
    assert.equal(simulate({overlay:true}).nodes["ks-install-menu"].menuTarget,"overlay");
    assert.equal(simulate().nodes["ks-install-menu"].menuTarget,"standard");
    let s=simulate();const banner=s.nodes['ks-install-banner'];assert(banner.hidden);assert.equal(s.fields['.ks-install-top'].firstChild.src,'/app-icons/icon-192.png');s.tick();assert(!banner.hidden);
    assert.equal(s.fields['.ks-install-action'].textContent,'追加方法を見る');
    let prompted=0, prevented=0;
    s.listeners.beforeinstallprompt({preventDefault(){prevented++;},prompt(){prompted++;},userChoice:Promise.resolve({outcome:'dismissed'})});
    assert.equal(prevented,1);assert.equal(s.fields['.ks-install-action'].textContent,'アプリをインストール');
    await s.fields['.ks-install-action'].events.click({preventDefault(){}});assert.equal(prompted,1);assert(banner.hidden);
    assert(Number(s.stored['ks.install.dismiss.v1'])>Date.now());
    let next=simulate({stored:s.stored});next.tick();assert(next.nodes['ks-install-banner'].hidden);
    s=simulate({ua:'iPhone',storageFails:true});s.tick();assert(!s.nodes['ks-install-banner'].hidden);s.fields['.ks-install-later'].events.click();assert(s.nodes['ks-install-banner'].hidden);
    s=simulate({ua:'Desktop'});s.tick();assert(s.nodes['ks-install-banner'].hidden);
    s.listeners.beforeinstallprompt({preventDefault(){}});assert(!s.nodes['ks-install-banner'].hidden);s.listeners.appinstalled();assert(s.nodes['ks-install-banner'].hidden);assert(s.nodes['ks-install-menu'].hidden);
    s=simulate({standalone:true});s.tick();assert(s.nodes['ks-install-banner'].hidden);assert(s.nodes['ks-install-menu'].hidden);
    s=simulate({route:'/spots/kugenuma/'});s.tick();assert(!s.nodes['ks-install-banner']);assert(s.nodes['ks-install-menu']);
}
checkInstall().then(()=>console.log('PASS install prompt simulated lifecycle')).catch(e=>{console.error(e);process.exitCode=1;});
console.log('PASS Kanto install manifest, branded PNG dimensions, '+pages.length+' HTML routes, install help, favicon, and byte-for-byte additive scope.');
