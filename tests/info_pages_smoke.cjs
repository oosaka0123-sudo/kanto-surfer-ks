'use strict';
const fs=require('node:fs');
const path=require('node:path');
const assert=require('node:assert/strict');

const root=process.argv[2];
assert(root,'Usage: node tests/info_pages_smoke.cjs SITE_DIR');
const pages=['about','contact','privacy','model'];
const data={};
for(const slug of pages){
  const html=fs.readFileSync(path.join(root,slug,'index.html'),'utf8');
  data[slug]=html;
  assert.match(html,/<html lang="ja">/,'language '+slug);
  assert.match(html,/<meta name="robots" content="index,follow">/,'robots '+slug);
  assert(html.includes('rel="canonical" href="https://kanto.rss7.net/'+slug+'/"'),'canonical '+slug);
  assert(html.includes('id="ks-info-styles"'),'scoped inline CSS '+slug);
  assert(html.includes('class="info-page ks-info-page"'),'page layout '+slug);
  assert(html.includes('footer-spot-grid'),'preserved nine spot links '+slug);
  assert(html.includes('https://www.instagram.com/kanto_surfer_ks/'),'Kanto Instagram '+slug);
  assert(html.includes('https://www.facebook.com/profile.php?id=61595144364123'),'Kanto Facebook '+slug);
  assert(html.includes('../privacy/')&&html.includes('../contact/')&&html.includes('../about/'),'navigation '+slug);
  assert(!html.includes('kansaisurfer/'),'wrong Facebook '+slug);
  assert(!html.includes('href="#"'),'placeholder link '+slug);
}
for(const value of ['波の恵みを','大切にする5つのこと','予報のしくみと限界','湘南','茨城','千葉','鵠沼','鹿嶋・平井','鴨川・マルキ']){
  assert(data.about.includes(value),'Missing about '+value);
}
for(const value of ['藤沢 美緒','Mio Fujisawa','1999年4月8日','神奈川県藤沢市','163cm','O型','サーフィンインフルエンサー','15年','鵠沼海岸','神奈川県立七里ガ浜高等学校','日本大学 生物資源科学部','サーフィン・旅行・カフェ・写真','明るく自然体、そして芯が強い','桜ピンク','ネイビー','/media/model-sea.jpg','../spots/kugenuma/']){
  assert(data.model.includes(value),'Missing model '+value);
}
for(const removed of ['/media/model-wax.jpg','/media/model-cafe.jpg']) assert(!data.model.includes(removed),'removed photo still on model page '+removed);
assert.equal((data.model.match(/<img src="\/media\/model-sea\.jpg"/g)||[]).length,1,'one remaining gallery photo');
assert(data.model.includes('ks-model-hero" style="grid-template-columns:minmax(0,1fr)"'),'single-column hero without blank column');
assert(data.model.includes('ks-model-gallery" style="grid-template-columns:minmax(0,1fr);max-width:720px;margin-inline:auto"'),'remaining gallery photo centered');
assert(!data.model.includes('（モデル名）')&&!data.model.includes('ks-photo-slot'),'model placeholders remain');
for(const slug of ['about','contact','privacy','model']) assert(data[slug].includes('model/">モデル紹介</a>'),'footer model link '+slug);
for(const name of ['model-wax.jpg','model-cafe.jpg','model-sea.jpg']) assert(fs.existsSync(path.join(root,'media',name)),'model media '+name);
for(const value of ['個人情報の取得と利用','アクセス記録とCookie','外部サービス','AIによる記事と波予報','著作権','2026年11月27日']){
  assert(data.privacy.includes(value),'Missing privacy '+value);
}
assert(/<figure class="ks-model-card"><img src="\/media\/model-portrait-front\.webp"/.test(data.model),'model profile portrait');
assert(fs.existsSync(path.join(root,'media','model-portrait-front.webp')),'model profile portrait file');
const contact=data.contact;
for(const value of ['id="ks-inquiry-form"','id="ks-inquiry-kind"','id="ks-inquiry-name"','id="ks-inquiry-email"','id="ks-inquiry-phone"','id="ks-inquiry-message"','id="ks-inquiry-submit"','id="ks-inquiry-status"','id="ks-contact-token"','id="ks-contact-question"','id="ks-contact-retry"','name="website"','name="captcha"','action="send.php"','method="post"','id="ks-contact-success"','id="ks-contact-error"','id="ks-contact-script"','お問い合わせを受け付けました','関西サーファーKSと同じように']){
  assert(contact.includes(value),'Missing contact form '+value);
}
assert(/<form[^>]+action="send\.php"/.test(contact),'Contact must POST to send.php');
assert(contact.includes('challenge.php'),'The challenge endpoint must be called by the form helper');
assert(!data.about.includes('id="ks-contact-script"')&&!data.privacy.includes('id="ks-contact-script"'),'Contact helper should load on contact only');
assert((data.about.match(/class="ks-value-grid"/g)||[]).length===1);
assert((data.contact.match(/<option value=/g)||[]).length>=5);
console.log('PASS Kanto trust pages: 3 generated routes, Kansai-inspired sections, 9 spots, canonical/SEO, SNS and secure mail form');


// Every generated content page uses the same ordered site-info links.
function verifyFooterTree(dir) {
  for (const entry of fs.readdirSync(dir,{withFileTypes:true})) {
    const file=path.join(dir,entry.name);
    if(entry.isDirectory()){verifyFooterTree(file);continue;}
    if(entry.name!=='index.html')continue;
    const html=fs.readFileSync(file,'utf8');
    const footer=html.match(/<footer class="site-footer">([\s\S]*?)<\/footer>/g);
    assert.equal(footer?.length,1,'one shared footer '+file);
    const nav=footer[0].match(/<nav class="trust-links" aria-label="サイト情報">([\s\S]*?)<\/nav>/g);
    assert.equal(nav?.length,1,'one shared site-info navigation '+file);
    const links=[...nav[0].matchAll(/<a href="([^"]+)">([^<]+)<\/a>/g)].map(m=>[new URL(m[1],'https://kanto.rss7.net/'+path.relative(root,dir).split(path.sep).join('/')+(dir===root?'':'/')).pathname,m[2]]);
    const expected=[['/blog/','地域ブログ'],['/line/','サーフィン仲間募集'],['/about/','サイト概要'],['/model/','モデル紹介'],['/contact/','お問い合わせ'],['/privacy/','プライバシー']];
    if(fs.existsSync(path.join(root,'app','index.html')))expected.push(['/app/','アプリとして追加']);
    assert.deepEqual(links,expected,'shared footer links '+file);
  }
}
verifyFooterTree(root);

const lineHtml=fs.readFileSync(path.join(root,'line/index.html'),'utf8');
const lineUrl='https://kanto.rss7.net/line/';
assert.equal(lineHtml.match(/<h1\b/g)?.length,1);
assert(lineHtml.includes('rel="canonical" href="'+lineUrl+'"'));
assert(lineHtml.includes('name="robots" content="index,follow"'));
const schema=JSON.parse(lineHtml.match(/<script type="application\/ld\+json">(.*?)<\/script>/s)[1]);
assert.equal(schema.url,lineUrl);
assert.equal(schema.breadcrumb.itemListElement[1].item,lineUrl);
assert(fs.existsSync(path.join(root,new URL(schema.image).pathname)));
const invites=html=>html.match(/https:\/\/line\.me\/ti\/g2\/[^"]+/g)||[];
const regional=['kugenuma','yuigahama','katakai','ichinomiya','taito','onjuku','kamogawa-maruki']
  .flatMap(slug=>invites(fs.readFileSync(path.join(root,'spots',slug,'index.html'),'utf8')));
assert.equal(regional.length,7);
assert.equal(new Set(regional).size,3);
const ibaraki='https://line.me/ti/g2/hptwSJx9a7hOVYlrPAUbRyRtBuweUiETloEUtg?utm_source=invitation&amp;utm_medium=link_copy&amp;utm_campaign=default';
assert.deepEqual(invites(lineHtml),[...new Set(regional),ibaraki]);
assert(lineHtml.includes('茨城のLINEを開く'));
