'use strict';
const fs=require('node:fs');
const path=require('node:path');
const assert=require('node:assert/strict');

const root=process.argv[2];
assert(root,'Usage: node tests/guide_pages_smoke.cjs SITE_DIR');
const repo=path.join(__dirname,'..');
const config=JSON.parse(fs.readFileSync(path.join(repo,'config','representative-spots.json'),'utf8'));
const spots=config.spots;
assert.equal(spots.length,9,'nine representative spots');
const site='https://kanto.rss7.net/';
// Kansai KS editorial order (白兎型); roadside is optional, the last three are generated for every guide.
const order=['access','parking','wave','swell','level','caution','sightseeing','roadside','food_stay','course','faq','advertise','guides','sources'];
const titles=new Set(),descriptions=new Set();
const overlayMedia=['taito-guide-hero-muted.mp4','taito-guide-hero-poster.jpg'];
const sourceMedia=overlayMedia.map(name=>fs.existsSync(path.join(repo,'media',name)));
assert(sourceMedia.every(x=>x===sourceMedia[0]),'complete Taito guide media pair');
const hasGuideOverlay=sourceMedia[0];
const hash=(file)=>require('node:crypto').createHash('sha256').update(fs.readFileSync(file)).digest('hex');


for(const spot of spots){
  const slug=spot.slug,name=spot.display_name;
  const file=path.join(root,'guides',slug,'index.html');
  const html=fs.readFileSync(file,'utf8');
  const guide=JSON.parse(fs.readFileSync(path.join(repo,'content','guides',slug+'.json'),'utf8'));
  const canonical=site+'guides/'+slug+'/';
  const at=(s)=>html.indexOf(s);

  assert.match(html,/<html lang="ja">/,slug+' lang');
  assert(html.includes('<meta name="robots" content="index,follow">'),slug+' robots');
  assert(!/noindex/.test(html),slug+' must be indexable');
  assert(html.includes('<link rel="canonical" href="'+canonical+'">'),slug+' self canonical');
  const title=(html.match(/<title>([^<]+)<\/title>/)||[])[1];
  assert(title&&title.startsWith(name+'サーフィンガイド｜')&&title.endsWith('【関東サーファーKS】'),slug+' title pattern: '+title);
  assert(!titles.has(title),slug+' duplicate title');titles.add(title);
  const description=(html.match(/<meta name="description" content="([^"]+)">/)||[])[1];
  assert(description&&description.length>=60,slug+' description');
  assert(!descriptions.has(description),slug+' duplicate description');descriptions.add(description);
  assert.equal((html.match(/<h1>/g)||[]).length,1,slug+' single H1');
  assert(html.includes('<h1>'+name+'サーフィンガイド</h1>'),slug+' H1');
  assert(html.includes('<meta property="og:url" content="'+canonical+'">'),slug+' og:url');
  assert(html.includes('<meta property="og:title" content="'+title+'">'),slug+' og:title matches title');
  assert(!html.includes('og:image'),slug+' no unverified OG image');
  // The only images allowed are the site's own local-blog hero images inside the region blog block.
  const regionBlock=(html.match(/<!-- ks-region-blog:start -->[\s\S]*?<!-- ks-region-blog:end -->/)||[''])[0];
  assert(!/<img\b/.test(html.replace(regionBlock,'')),slug+' no images without verified rights');
  for(const img of regionBlock.match(/<img\b[^>]*>/g)||[])assert(/^<img src="\/blog\/\d{4}-\d{2}-\d{2}-[a-z0-9-]+\/hero\.webp"/.test(img),slug+' region blog image is a blog hero: '+img);

  // Guide overlay is isolated to Taito and activated only by the verified media pair.
  const overlay=slug==='taito'&&hasGuideOverlay;
  assert.equal(html.includes('id="ks-taito-guide-overlay"'),overlay,slug+' guide overlay scope');
  assert.equal(html.includes('class="ks-taito-guide-hero"'),overlay,slug+' guide hero scope');
  if(overlay){
    assert(html.includes('data-src="../../media/taito-guide-hero-muted.mp4"')&&html.includes('poster="../../media/taito-guide-hero-poster.jpg"'),slug+' guide media paths');
    assert(html.includes('video.defaultPlaybackRate=.5;video.playbackRate=.5;'),slug+' half-speed');
    assert(html.includes('href="#guide-start"')&&html.includes('id="guide-start"'),slug+' hero anchor');
    assert(html.includes('MutationObserver(update)')&&html.includes('IntersectionObserver'),slug+' overlay keyboard and reveals');
    assert(html.includes('背景はイメージ映像（ライブではありません）'),slug+' footage label');
  }
  // Shared Kanto header/footer and scoped styles.
  assert(html.includes('class="site-header"')&&html.includes('class="site-footer"'),slug+' shared header/footer');
  assert(html.includes('id="ks-info-styles"')&&html.includes('id="ks-guide-styles"'),slug+' scoped CSS');
  assert(html.includes('KANTO SURFER KS / SURF GUIDE'),slug+' eyebrow');

  // Breadcrumb + JSON-LD consistency.
  const crumbs=(html.match(/<nav class="ks-guide-crumbs"[\s\S]*?<\/nav>/)||[''])[0];
  assert(crumbs.includes('href="../../"')&&crumbs.includes('href="../../spots/'+slug+'/"')&&crumbs.includes('aria-current="page"'),slug+' breadcrumb');
  const ld=JSON.parse((html.match(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/)||[])[1]);
  const bc=ld['@graph'].find(x=>x['@type']==='BreadcrumbList');
  assert.deepEqual(bc.itemListElement.map(x=>x.item),[site,site+'spots/'+slug+'/',canonical],slug+' BreadcrumbList URLs');
  const faq=ld['@graph'].find(x=>x['@type']==='FAQPage');
  const details=(html.match(/<details><summary>/g)||[]).length;
  assert.equal(faq.mainEntity.length,details,slug+' FAQPage matches visible FAQ');
  assert.equal(details,guide.sections.faq.items.length,slug+' FAQ count');
  for(const q of faq.mainEntity) assert(html.includes('<summary>'+q.name.replace(/&/g,'&amp;')+'</summary>'),slug+' FAQ question visible: '+q.name);

  // Kansai section order and sequential numbering.
  let last=-1;
  for(const id of order){
    const pos=at('id="'+id+'" aria-labelledby');
    if(id==='roadside'&&pos<0) continue;
    assert(pos>last,slug+' section order at '+id);
    last=pos;
  }
  const numbers=[...html.matchAll(/<p class="ks-guide-num"><span>(\d{2})<\/span>/g)].map(m=>Number(m[1]));
  assert.deepEqual(numbers,numbers.map((_,i)=>i+1),slug+' sequential section numbers');
  for(const m of html.matchAll(/<nav class="ks-guide-toc"[\s\S]*?<\/nav>/g)){
    for(const a of m[0].matchAll(/href="#([a-z_]+)"/g)) assert(at('id="'+a[1]+'"')>0,slug+' TOC target '+a[1]);
  }

  // Bidirectional links: guide -> spot forecast, guide -> all nine guides.
  assert(html.includes('class="ks-cta" href="../../spots/'+slug+'/"'),slug+' link to wave forecast');
  for(const other of spots) assert(html.includes('href="../../guides/'+other.slug+'/"'),slug+' link to guide '+other.slug);
  assert(html.includes('href="../../contact/"'),slug+' advertise contact link');
  assert(html.includes('https://www.google.com/maps/search/?api=1&amp;query='),slug+' Google Maps link');

  // Sources: every reference resolves, count matches JSON, all https, external links safe.
  const items=(html.match(/<li id="src-\d+">/g)||[]).length;
  assert.equal(items,guide.sources.length,slug+' source list');
  for(const m of html.matchAll(/href="#src-(\d+)"/g)) assert(Number(m[1])>=1&&Number(m[1])<=items,slug+' ref target '+m[1]);
  for(const s of guide.sources) assert(html.includes('href="'+s.url.replace(/&/g,'&amp;')+'"'),slug+' source url '+s.id);
  for(const m of html.matchAll(/<a href="(https?:[^"]+)"([^>]*)>/g)){
    assert(m[1].startsWith('https://'),slug+' https only: '+m[1]);
    if(!m[1].startsWith(site)) assert(/rel="noopener noreferrer"/.test(m[2]),slug+' rel noopener: '+m[1]);
  }
  assert(html.includes('情報確認日：'),slug+' checked date');

  // Kansai-style card links (2026-12-09): no official-site links on cards. Each card has exactly one
  // stretched link: Googleマップ「{name}へ行く」, a Googleマップ search, or Yahoo!トラベル 安い順 (si1).
  const escapeHtml=s=>s.replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/'/g,'&#039;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
  const cards=[...html.matchAll(/<ul class="ks-guide-cards">([\s\S]*?)<\/ul>/g)].flatMap(m=>[...m[1].matchAll(/<li([^>]*)>([\s\S]*?)<\/li>/g)]);
  const expectedCards=['sightseeing','roadside','food_stay'].flatMap(key=>guide.sections[key]?.cards||[]);
  assert.equal(cards.length,expectedCards.length,slug+' card count');
  const sourceUrls=new Set(guide.sources.map(s=>escapeHtml(s.url)));
  for(let i=0;i<cards.length;i++){
    const card=expectedCards[i],m=cards[i];
    assert(m[1].includes('ks-guide-card-tappable'),slug+' every card tappable');
    assert(!m[2].includes('公式情報を見る'),slug+' no official-site label');
    const links=[...m[2].matchAll(/<a href="([^"]+)" class="ks-guide-card-link" target="_blank" rel="noopener noreferrer">([\s\S]*?)<\/a>/g)];
    assert.equal(links.length,1,slug+' one native card link: '+card.name);
    const [,href,text]=links[0];
    assert(!sourceUrls.has(href),slug+' card does not link to a source page: '+card.name);
    const kinds=['go','search','yahoo'].filter(k=>k in card);
    assert.equal(kinds.length,1,slug+' one link kind: '+card.name);
    if(card.go){
      assert.equal(href,escapeHtml('https://www.google.com/maps/dir/?api=1&destination='+encodeURIComponent(card.go)),slug+' maps directions '+card.name);
      assert(text.startsWith(escapeHtml(card.name)+'へ行く'),slug+' 「へ行く」 label '+card.name);
    }else if(card.search){
      assert.equal(href,escapeHtml('https://www.google.com/maps/search/?api=1&query='+encodeURIComponent(card.search)),slug+' maps search '+card.name);
    }else{
      assert(/^https:\/\/travel\.yahoo\.co\.jp\/[A-Za-z0-9\/._-]+\/si1\/$/.test(card.yahoo),slug+' Yahoo!トラベル 安い順 '+card.name);
      assert.equal(href,escapeHtml(card.yahoo),slug+' yahoo href '+card.name);
    }
  }
  const foodStay=guide.sections.food_stay.cards;
  assert(foodStay.some(c=>c.name===name+'周辺のグルメ'&&c.search),slug+' 周辺のグルメ card');
  assert(foodStay.some(c=>c.name===name+'周辺の宿泊施設'&&c.yahoo),slug+' 周辺の宿泊施設 card');
  assert(html.includes('.ks-guide-card-link::after{content:"";position:absolute;inset:0;z-index:1'),slug+' stretched hit area');
  assert(html.includes('.ks-guide-card-tappable .ks-guide-ref a{position:relative;z-index:2}'),slug+' citations remain separate');

  // Safety: emergency numbers inside the caution section; new-tab links announce themselves.
  const emergency=at('class="ks-guide-emergency"');
  assert(emergency>at('id="caution" aria-labelledby')&&emergency<at('id="sightseeing" aria-labelledby'),slug+' emergency block in caution');
  assert(html.includes('<b>118番</b>')&&html.includes('<b>119番</b>'),slug+' 118/119 numbers');
  const guideBody=html.slice(at('<div class="ks-guide">'),at('</main>'));
  for(const m of guideBody.matchAll(/<a [^>]*target="_blank"[^>]*>([\s\S]*?)<\/a>/g)) assert(m[1].includes('新しいタブで開きます'),slug+' new-tab notice');
  for(const m of html.matchAll(/<a href="#src-(\d+)"([^>]*)>/g)) assert(m[2].includes('aria-label="出典'+m[1]+'"'),slug+' citation label');

  // Forbidden content.
  assert(!html.includes('href="#"'),slug+' placeholder link');
  assert(!/kansai\.rss7\.net|nami\.rss7\.net|関西サーファー/.test(html),slug+' Kansai copy');
  assert(!/affiliate|a8\.net|afl\.rakuten|valuecommerce|ck\.jp\.ap/i.test(html),slug+' affiliate link');
  assert(!/password|api[_-]?key|Authorization: Bearer/i.test(html),slug+' secret-like text');

  // Spot page -> guide (single link after the access map, before footer).
  const spotHtml=fs.readFileSync(path.join(root,'spots',slug,'index.html'),'utf8');
  const link='href="../../guides/'+slug+'/"';
  const entry=spotHtml.match(/<nav class="spot-guide-link"[\s\S]*?<\/nav>/)?.[0];
  assert(entry&&entry.split(link).length-1===1,slug+' one body guide entry');
  assert.equal(spotHtml.split(link).length-1,2,slug+' body and menu guide links');
  const id=slug.replaceAll('-','_');
  const windy=spotHtml.indexOf('id="'+id+'-windy"');
  const map=spotHtml.indexOf('id="'+id+'-access-map"');
  const info=spotHtml.indexOf('aria-labelledby="spot-info-title"');
  const wide=spotHtml.indexOf('aria-labelledby="wide-wave-title"');
  assert(windy>=0&&windy<map&&map<info&&info<wide,slug+' Windy then Google map then spot info');
  const windyEnd=spotHtml.indexOf('</section>',windy)+10;
  assert.equal(spotHtml.slice(windyEnd,spotHtml.lastIndexOf('<section',map)).replace(/<script\b[^>]*>[\s\S]*?<\/script>/g,'').replace(/<!--[\s\S]*?-->/g,'').trim(),'',
    slug+' map immediately follows Windy');
  const p=spotHtml.indexOf(entry);
  assert(p>spotHtml.indexOf('id="daily-forecast"')&&p<spotHtml.indexOf('<footer'),slug+' guide link position');
  assert(spotHtml.indexOf('class="spot-guide-link"')>spotHtml.indexOf('-access-map"'),slug+' guide link after access map');
}

for(const name of overlayMedia){
  const deployed=path.join(root,'media',name);
  assert.equal(fs.existsSync(deployed),hasGuideOverlay,'guide asset copy scope '+name);
  if(hasGuideOverlay)assert.equal(hash(deployed),hash(path.join(repo,'media',name)),'guide asset byte identity '+name);
}
for(const spot of spots)assert(!fs.readFileSync(path.join(root,'spots',spot.slug,'index.html'),'utf8').includes('taito-guide-hero-muted.mp4'),'forecast video remains independent '+spot.slug);
// Sitemap: original 13 URLs first and unchanged, then 9 guides, then the model page, then the local blog.
const sitemap=fs.readFileSync(path.join(root,'sitemap.xml'),'utf8');
const allLocs=[...sitemap.matchAll(/<loc>([^<]+)<\/loc>/g)].map(m=>m[1]);
const blogStart=allLocs.indexOf(site+'blog/');
assert(blogStart>0,'sitemap lists the local blog');
assert(allLocs.slice(blogStart+1).every(u=>/^https:\/\/kanto\.rss7\.net\/blog\/\d{4}-\d{2}-\d{2}-[a-z0-9-]+\/$/.test(u)),'only blog posts follow the blog index');
const locs=allLocs.slice(0,blogStart);
const expected=[site,...spots.map(s=>site+'spots/'+s.slug+'/'),site+'about/',site+'privacy/',site+'contact/',site+'line/',...spots.map(s=>site+'guides/'+s.slug+'/'),site+'model/'];
assert.deepEqual(locs,expected,'sitemap order');

// Existing pages must not pick up guide markup.
for(const page of ['index.html','about/index.html','contact/index.html','privacy/index.html','contact/thanks/index.html']){
  const html=fs.readFileSync(path.join(root,page),'utf8');
  assert(!html.includes('ks-guide-styles')&&!html.includes('class="ks-guide"')&&!html.includes('class="ks-guide-crumbs"'),page+' unchanged by guides');
}
assert(!fs.readFileSync(path.join(root,'index.html'),'utf8').includes('spot-guide-link'),'home has no spot guide link');
for(const page of ['index.html',...spots.flatMap(s=>['spots/'+s.slug+'/index.html','guides/'+s.slug+'/index.html']),'about/index.html','contact/index.html','privacy/index.html','contact/thanks/index.html']){
  const html=fs.readFileSync(path.join(root,page),'utf8');
  const menu=html.match(/<nav class="site-menu" id="site-menu"[\s\S]*?<\/nav>/)?.[0];
  assert(menu,page+' hamburger menu');
  const rows=[...menu.matchAll(/<div class="menu-spot-row"><a class="menu-forecast-link" href="([^"]+)"[^>]*>[^<]+<\/a><a class="menu-guide-badge" href="([^"]+)" aria-label="[^"]+">GUIDE<\/a><\/div>/g)];
  assert.equal(rows.length,9,page+' nine independent forecast/guide pairs');
  for(let i=0;i<rows.length;i++){
    const slug=spots[i].slug;
    assert(rows[i][1].endsWith('spots/'+slug+'/'),page+' forecast '+slug);
    assert.equal(rows[i][2],rows[i][1].replace('spots/','guides/'),page+' guide '+slug);
  }
  assert.equal((html.match(/class="menu-guide-badge"/g)||[]).length,9,page+' menu only');
  assert(html.includes('id="ks-menu-guide-styles"'),page+' menu CSS');
}

assert(!fs.readFileSync(path.join(root,'styles.css'),'utf8').includes('ks-guide'),'guide CSS is not in shared styles.css');
console.log('PASS Kanto surf guides: 9 /guides/{slug}/ pages, Kansai section order, self canonical/OG/JSON-LD, sources, bidirectional links, sitemap');

require("./kugenuma_motion_smoke.cjs");

const marukiGuideFiles=['kamogawa_maruki-guide-hero-muted.mp4','kamogawa_maruki-guide-hero-02.mp4','kamogawa_maruki-guide-poster.jpg'];
const marukiGuideSources=marukiGuideFiles.map(n=>fs.existsSync(path.join(repo,'media',n)));
assert(marukiGuideSources.every(x=>x===marukiGuideSources[0]),'Maruki guide media is complete');
if(marukiGuideSources[0]){
  const file=path.join(root,'guides','kamogawa-maruki','index.html');
  const html=fs.readFileSync(file,'utf8');
  const v=html.match(/<video[^>]*>/)?.[0];assert(v);
  assert(!/\b(loop|autoplay)\b/.test(v)&&v.includes('muted')&&v.includes('playsinline')&&v.includes('preload="none"'));
  assert(html.includes('data-src="../../media/'+marukiGuideFiles[0]+'"'));
  assert(v.includes('poster="../../media/'+marukiGuideFiles[2]+'"'));
  assert(html.includes('url("../../media/'+marukiGuideFiles[2]+'")'));
  for(const n of marukiGuideFiles)assert.equal(hash(path.join(root,'media',n)),hash(path.join(repo,'media',n)));
  for(const spot of spots){
    for(const kind of ['guides','spots']){
      if(kind==='guides'&&spot.slug==='kamogawa-maruki')continue;
      const other=fs.readFileSync(path.join(root,kind,spot.slug,'index.html'),'utf8');
      for(const n of marukiGuideFiles)assert(!other.includes(n),kind+'/'+spot.slug+' guide assets must not leak');
    }
  }
  const js=[...html.matchAll(/<script>([\s\S]*?)<\/script>/g)].map(x=>x[1]).find(x=>x.includes('var playlist='));
  assert(js,'Maruki guide playlist script');
  function harness(saveData=false,reduce=false){
    const ev={},source={dataset:{src:'../../media/'+marukiGuideFiles[0]}},motion={matches:reduce,addEventListener(n,f){(ev['motion:'+n]??=[]).push(f)}};
    const button={hidden:true,addEventListener(n,f){ev['button:'+n]=[f]}},loader={hidden:true};
    let plays=0,loads=0;
    const video={paused:true,readyState:4,querySelector(){return source;},addEventListener(n,f){(ev[n]??=[]).push(f)},play(){this.paused=false;plays++;return Promise.resolve()},pause(){this.paused=true},load(){loads++}};
    const hero={querySelector(s){return s==='video'?video:s==='button'?button:loader}};
    const document={querySelector(){return hero},readyState:'complete',addEventListener(){}};
    require('node:vm').runInNewContext(js,{document,navigator:{connection:{saveData}},window:{matchMedia(){return motion},requestIdleCallback(f){f()},addEventListener(){}},setTimeout(){return 1},clearTimeout(){}});
    return {source,motion,video,emit(n){for(const f of ev[n]??[])f()},counts(){return [plays,loads]}};
  }
  const h=harness();assert.equal(h.source.src,'../../media/'+marukiGuideFiles[0]);assert.equal(h.video.playbackRate,.5);
  h.emit('ended');assert.equal(h.source.src,'../../media/'+marukiGuideFiles[1]);assert.equal(h.video.playbackRate,.5);
  h.emit('ended');assert.equal(h.source.src,'../../media/'+marukiGuideFiles[0]);assert.deepEqual(h.counts(),[3,3]);
  h.emit('button:click');h.emit('ended');assert.deepEqual(h.counts(),[3,3]);assert(h.video.paused);
  const saver=harness(true);assert.deepEqual(saver.counts(),[0,0]);saver.emit('button:click');assert.deepEqual(saver.counts(),[1,1]);
  const reduced=harness(false,true);assert.deepEqual(reduced.counts(),[0,0]);
  console.log('PASS Maruki guide: deferred, 0.5x, ordered ended loop, pause, save-data, reduced motion, media hashes and isolation');
}
