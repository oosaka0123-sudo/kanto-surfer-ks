'use strict';
const fs=require('fs'),path=require('path'),assert=require('node:assert/strict');
const root=process.argv[2];assert(root,'Usage: node tests/sns_links_smoke.cjs SITE_DIR');
const ids=['kugenuma','yuigahama','oarai-onuki','kashima-hirai','katakai','ichinomiya','taito','onjuku','kamogawa-maruki'];
const pages=['index.html',...ids.map(x=>'spots/'+x+'/index.html'),'about/index.html','contact/index.html','privacy/index.html'];
const socials=[
 ['https://www.instagram.com/kanto_surfer_ks/','関東サーファーKS Instagram'],
 ['https://www.facebook.com/profile.php?id=61595144364123','関東サーファーKS Facebook']
];
for(const file of pages){
 const html=fs.readFileSync(path.join(root,file),'utf8');
 const header=html.match(/<header class="site-header">([\s\S]*?)<\/header>/)?.[1];
 const footer=html.match(/<footer class="site-footer">([\s\S]*?)<\/footer>/)?.[1];
 assert(header&&footer,file+': missing header/footer');
 for(const [section,selector] of [[header,'sns-buttons'],[footer,'footer-sns']]){
  assert.equal(section.split('class="'+selector+'"').length-1,1,file+': '+selector+' count');
  for(const [href,label] of socials){
   assert(section.includes('href="'+href+'"'),file+': missing '+href);
   assert(section.includes('aria-label="'+label+'"'),file+': missing accessible label '+label);
  }
  const snsNav=section.split('class="'+selector+'"')[1].split('</nav>')[0].replace(/<span class="ks-share-head">[\s\S]*$/,'');
  assert.equal((snsNav.match(/<svg viewBox="0 0 24 24"/g)||[]).length,2,file+': SNS SVG icons');
 }
 assert(footer.includes('footer-spot-grid'),file+': existing 9-spot footer missing');
 const spotSegment=(footer.split('class="footer-spot-grid"')[1]||'').split('</div>')[0];
 assert.equal((spotSegment.match(/<a /g)||[]).length,9,file+': 9 spot links missing');
 assert(!html.includes('facebook.com/kansaisurfer/')&&!html.includes('instagram.com/kansaisurfer.ks'),file+': wrong Kansai SNS links');
}
const css=fs.readFileSync(path.join(root,'styles.css'),'utf8');
assert(css.includes('.sns-buttons')&&css.includes('.footer-sns')&&css.includes('@media(max-width:390px)'),'SNS responsive layout missing');
console.log('PASS: all 13 Kanto pages have two accessible SNS icons in Kansai-equivalent header/footer slots; 9 footer spot links preserved');

const vm=require('node:vm');
const publicPages=[...pages,...ids.map(x=>'guides/'+x+'/index.html')];
if(fs.existsSync(path.join(root,'app/index.html')))publicPages.push('app/index.html');
for(const file of publicPages){
 const html=fs.readFileSync(path.join(root,file),'utf8');
 const canonical=html.match(/<link rel="canonical" href="([^"]+)"/)[1];
 const enc=encodeURIComponent(canonical.replace(/&amp;/g,'&'));
 const header=html.match(/<header class="site-header">([\s\S]*?)<\/header>/)[1];
 const footer=html.match(/<footer class="site-footer">([\s\S]*?)<\/footer>/)[1];
 assert.equal((html.match(/class="ks-share-toggle"/g)||[]).length,1,file+': exactly one header share toggle');
 assert(/<nav class="sns-buttons"[^>]*>[\s\S]*?class="ks-share-toggle" aria-label="このページを共有"[^>]*aria-expanded="false" aria-controls="ks-share-pop"[\s\S]*?<\/nav>/.test(header),file+': header placement inside SNS nav');
 assert(header.includes('<span class="ks-share-pop" id="ks-share-pop" hidden>'),file+': popover hidden by default');
 assert.equal((footer.match(/<div class="ks-share" role="group" aria-label="このページを共有">/g)||[]).length,1,file+': one footer share row');
 assert(/<\/nav><div class="ks-share"/.test(footer),file+': footer row directly after SNS icons');
 assert(!html.includes('class="ks-page-share"'),file+': legacy single share button removed');
 for(const section of [header,footer]){
  assert(section.includes('href="https://x.com/intent/post?text=')&&section.includes('&amp;url='+enc+'"'),file+': X target');
  assert(section.includes('href="https://social-plugins.line.me/lineit/share?url='+enc+'"'),file+': LINE target');
  assert(section.includes('href="https://www.facebook.com/sharer/sharer.php?u='+enc+'"'),file+': Facebook target');
  assert(section.includes('class="ks-share-copy" data-url="'+canonical+'"'),file+': copy target');
  assert.equal((section.match(/class="ks-share-(x|line|facebook)"[^>]*target="_blank" rel="noopener noreferrer"/g)||[]).length,3,file+': external share links open safely');
 }
 assert(/<link rel="stylesheet" href="\/page-share\.css\?v=[a-f0-9]{12}">/.test(html),file+': versioned share CSS');
 assert(/<script defer src="\/page-share\.js\?v=[a-f0-9]{12}"><\/script>/.test(html),file+': versioned share JS');
}
for(const file of ['404.html','contact/thanks/index.html']){
 const html=fs.readFileSync(path.join(root,file),'utf8');
 assert(!html.includes('ks-share'),file+': not shareable');
}
const shareJs=fs.readFileSync(path.join(root,'page-share.js'),'utf8');
const shareCss=fs.readFileSync(path.join(root,'page-share.css'),'utf8');
assert(shareCss.includes('width:44px;height:44px')&&shareCss.includes('.ks-share-pop[hidden]{display:none}'),'share CSS: 44px targets and hidden popover');
function element(attrs={}){
 const listeners={};return {hidden:attrs.hidden,attrs:{...attrs},listeners,
  addEventListener(type,fn){listeners[type]=fn;},getAttribute(k){return this.attrs[k];},setAttribute(k,v){this.attrs[k]=v;},focus(){this.focused=true;}};
}
async function simulate(navigator,dataUrl){
 const calls=[],status={textContent:''};
 const url='https://kanto.rss7.net/spots/ichinomiya/';
 const copyBtn=element({'data-url':dataUrl});
 const toggle=element({'aria-expanded':'false'}),pop=element({hidden:true});
 const docListeners={};
 const document={title:'一宮 波情報',
  querySelector(selector){
   if(selector==='.ks-page-share-status')return status;
   if(selector==='.ks-share-toggle')return toggle;
   if(selector==='link[rel="canonical"]')return {href:url};
   return null;},
  querySelectorAll(selector){assert.equal(selector,'.ks-share-copy');return [copyBtn];},
  getElementById(id){assert.equal(id,'ks-share-pop');return pop;},
  addEventListener(type,fn){docListeners[type]=fn;}};
 vm.runInNewContext(shareJs,{document,navigator:navigator(calls),window:{location:{origin:'https://kanto.rss7.net',pathname:'/wrong/'},prompt:(label,value)=>calls.push(['prompt',value])},setTimeout:(fn)=>{fn();return 1;},clearTimeout:()=>{}});
 return {calls,status,url,copyBtn,toggle,pop,docListeners};
}
(async()=>{
 let r=await simulate(calls=>({clipboard:{writeText:async x=>calls.push(['copy',x])}}),'https://kanto.rss7.net/spots/ichinomiya/');
 await r.copyBtn.listeners.click();
 assert.deepEqual(r.calls,[['copy',r.url]]);
 r=await simulate(calls=>({clipboard:{writeText:async x=>calls.push(['copy',x])}}),undefined);
 await r.copyBtn.listeners.click();
 assert.deepEqual(r.calls,[['copy',r.url]],'falls back to canonical URL');
 r=await simulate(calls=>({clipboard:{writeText:async()=>{throw Error('denied');}}}),r.url);
 await r.copyBtn.listeners.click();
 assert.deepEqual(r.calls,[['prompt',r.url]],'manual copy fallback');
 r=await simulate(()=>({}),r.url);
 const ev={stopPropagation(){}};
 r.toggle.listeners.click(ev);
 assert.equal(r.pop.hidden,false);assert.equal(r.toggle.attrs['aria-expanded'],'true');
 r.docListeners.keydown({key:'Escape'});
 assert.equal(r.pop.hidden,true);assert.equal(r.toggle.attrs['aria-expanded'],'false');assert(r.toggle.focused);
 r.toggle.listeners.click(ev);r.docListeners.click();
 assert.equal(r.pop.hidden,true,'outside click closes popover');
 console.log('PASS: header + footer page sharing (X / LINE / Facebook / copy) across '+publicPages.length+' pages; canonical URLs, copy fallback, popover open/close');
})().catch(error=>{console.error(error);process.exitCode=1;});

require('./maruki_overlay_smoke.cjs');

// The floating recruitment link is a spot-page-only addition; other LINE controls remain independent.
const spotFiles=new Set(ids.map(id=>'spots/'+id+'/index.html'));
function findHtml(dir){
 return fs.readdirSync(dir,{withFileTypes:true}).flatMap(ent=>ent.isDirectory()?findHtml(path.join(dir,ent.name)):(ent.name.endsWith('.html')?[path.join(dir,ent.name)]:[]));
}
for(const file of findHtml(root)){
 const rel=path.relative(root,file).split(path.sep).join('/');
 const html=fs.readFileSync(file,'utf8');
 const links=html.match(/<a class="ks-line-float"[^>]*>/g)||[];
 const expected=spotFiles.has(rel);
 assert.equal(links.length,expected?1:0,rel+': floating recruitment link scope');
 assert.equal((html.match(/id="ks-line-float-style"/g)||[]).length,expected?1:0,rel+': floating styles scope');
 if(expected){
  assert.equal(links[0],'<a class="ks-line-float" href="/line/" aria-label="関東のサーフィン仲間募集（LINE）">',rel+': canonical recruitment destination');
  assert(html.includes('position:fixed;right:calc(12px + env(safe-area-inset-right,0px))'));
  assert(html.includes('width:56px;height:56px'));
  assert(html.includes('background:#8bdd43;color:#15340a'),rel+': bright lime button and dark label');
  assert(html.includes('background:#166534;border-radius:8px'),rel+': white LINE icon dark-green background');
  assert(html.includes('background:#9be956;color:#15340a'),rel+': accessible hover color');
  assert(html.includes('body:has(.menu-button[aria-expanded="true"],.ks-share-toggle[aria-expanded="true"])>.ks-line-float{display:none}'));
 }
}
const recruitment=fs.readFileSync(path.join(root,'line/index.html'),'utf8');
assert(recruitment.includes('https://kanto.rss7.net/line/')&&recruitment.includes('関東のサーフィン仲間募集'));
console.log('PASS: floating LINE recruitment button on exactly nine spot forecast pages; /line/ verified, no guides or other pages changed');

// Production homepage overlay is part of the canonical build, not a one-off server edit.
const home=fs.readFileSync(path.join(root,'index.html'),'utf8');
assert(home.includes('<body class="ko-overlay-home">'));
assert(home.includes('data-media="./media/ko-home-02.mp4 ./media/ko-home-03.mp4 ./media/ko-home-01.mp4"'));
assert(home.includes('href="#ks-model-ranking"') && home.includes('背景動画を停止'));
for(const name of ['ko-home-01.mp4','ko-home-02.mp4','ko-home-03.mp4','ko-home-overlay-v1.css','ko-home-overlay-v1.js']){
 assert(fs.statSync(path.join(root,'media',name)).size>0);
}
for(const file of findHtml(root)){
 if(path.relative(root,file)==='index.html')continue;
 assert(!fs.readFileSync(file,'utf8').includes('class="beta-intro ko-full-hero"'),file+': homepage-only overlay');
}
console.log('PASS: home-only production overlay, all three existing videos, existing rank CTA and fallback');
