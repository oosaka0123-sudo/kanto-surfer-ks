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
  assert.equal((section.match(/<svg viewBox="0 0 24 24"/g)||[]).length,selector==='footer-sns'?3:2,file+': SVG icons');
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
 assert.equal((html.match(/<button type="button" class="ks-page-share"/g)||[]).length,1,file+': exactly one share button');
 assert(html.includes('aria-label="このページを共有"'),file+': accessible share name');
 assert(/<link rel="stylesheet" href="\/page-share\.css\?v=[a-f0-9]{12}">/.test(html),file+': versioned share CSS');
 assert(/<script defer src="\/page-share\.js\?v=[a-f0-9]{12}"><\/script>/.test(html),file+': versioned share JS');
 assert(/<nav class="footer-sns"[^>]*>[\s\S]*?class="ks-page-share"[\s\S]*?<\/nav>/.test(html),file+': footer placement');
}
for(const file of ['404.html','contact/thanks/index.html']){
 assert(!fs.readFileSync(path.join(root,file),'utf8').includes('class="ks-page-share"'),file+': not shareable');
}
const shareJs=fs.readFileSync(path.join(root,'page-share.js'),'utf8');
assert(fs.readFileSync(path.join(root,'page-share.css'),'utf8').includes('width:48px;height:48px'));
async function simulate(navigator){
 const calls=[],status={textContent:''};let click;
 const url='https://kanto.rss7.net/spots/ichinomiya/';
 const document={title:'一宮 波情報',querySelector(selector){
  if(selector==='.ks-page-share')return {addEventListener(type,fn){assert.equal(type,'click');click=fn;}};
  if(selector==='.ks-page-share-status')return status;
  return {href:url};
 }};
 vm.runInNewContext(shareJs,{document,navigator:navigator(calls),window:{location:{origin:'https://kanto.rss7.net',pathname:'/wrong/'},prompt:(label,value)=>calls.push(['prompt',value])},setTimeout:()=>1,clearTimeout:()=>{}});
 await click();
 return {calls,status:status.textContent,url};
}
(async()=>{
 let r=await simulate(calls=>({share:async data=>calls.push(['share',data.url,data.title]),canShare:()=>true}));
 assert.deepEqual(r.calls,[['share',r.url,'一宮 波情報']]);
 r=await simulate(calls=>({share:async()=>{throw {name:'AbortError'};},clipboard:{writeText:async x=>calls.push(['copy',x])}}));
 assert.deepEqual(r.calls,[]);
 r=await simulate(calls=>({clipboard:{writeText:async x=>calls.push(['copy',x])}}));
 assert.deepEqual(r.calls,[['copy',r.url]]);assert.equal(r.status,'URLをコピーしました');
 r=await simulate(calls=>({share:async()=>{throw Error('unsupported');},clipboard:{writeText:async()=>{throw Error('denied');}}}));
 assert.deepEqual(r.calls,[['prompt',r.url]]);
 r=await simulate(calls=>({canShare:()=>false,share:async()=>calls.push(['unexpected']),clipboard:{writeText:async x=>calls.push(['copy',x])}}));
 assert.deepEqual(r.calls,[['copy',r.url]]);
 console.log('PASS: icon-only page sharing across '+publicPages.length+' pages; native, cancel, clipboard, manual fallback, canonical URL');
})().catch(error=>{console.error(error);process.exitCode=1;});

require('./maruki_overlay_smoke.cjs');
