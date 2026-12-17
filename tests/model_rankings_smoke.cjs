'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),os=require('node:os');
const {spawnSync}=require('node:child_process');
const base=path.resolve(__dirname,'..'),config=path.join(base,'config/representative-spots.json');
const spots=JSON.parse(fs.readFileSync(config,'utf8')).spots;
const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'ks-model-v3-')),site=path.join(tmp,'site');
const pages=[{id:'ranking',path:'index.html'},...spots.map(s=>({id:s.id,path:'spots/'+s.slug+'/index.html'}))];
const editorialDir=path.join(tmp,'editorial');
const original='<html><main><section class="forecast-section" data-forecast><h2>Wave</h2></section></main></html>';
const homeOriginal='<html><main><!-- KS-RESEARCH:ranking:START --><details>独立調査未保存</details><!-- KS-RESEARCH:ranking:END --><p>No default spot chart.</p></main></html>';
const today='2026-11-27',tomorrow='2026-11-28',gen='2026-11-27T07:20:00+09:00';
for(const p of pages){const f=path.join(site,p.path);fs.mkdirSync(path.dirname(f),{recursive:true});fs.writeFileSync(f,p.id==='ranking'?homeOriginal:original);}
for(const [i,s] of spots.entries()){
 const hourly=[];
 for(const [di,date] of [today,tomorrow].entries()){
  hourly.push({time:date+'T09:00:00+09:00',model_wave_height_m:+(0.48+i*.08+di*.1).toFixed(2),period_s:6+(i%4),model_wave_direction_deg:[190,165,135,45,135,90,70,135,135][i],wind_speed_ms:2+i*.2,wind_direction_label:['北','北西','西','西南西','東'][i%5]});
 }
 const data={spot:{id:s.id},generated_at:gen,hourly,tide:{days:[{date:today,hourly_cm:Array.from({length:24},(_,h)=>100+h*2)},{date:tomorrow,hourly_cm:Array.from({length:24},(_,h)=>90+h*3)}]}};
 fs.mkdirSync(path.join(site,'data'),{recursive:true});
 fs.writeFileSync(path.join(site,'data',s.id+'.json'),JSON.stringify(data));
}
function render(expectSuccess=true){
 const p=spawnSync(process.execPath,[path.join(base,'scripts/render_model_rankings.cjs'),'--root',site,'--config',config,'--editorial-dir',editorialDir,'--now','2026-11-27T09:20:00+09:00'],{encoding:'utf8'});
 assert.equal(p.status===0,expectSuccess,p.stderr||p.stdout);
}
function snap(){return pages.map(p=>fs.readFileSync(path.join(site,p.path),'utf8'));}
function strip(s,id){return s.replace(new RegExp('<!-- KS-MODEL:'+id+':START -->[\\s\\S]*?<!-- KS-MODEL:'+id+':END -->'),'');}
try{
 render();
 const ranking=JSON.parse(fs.readFileSync(path.join(site,'data/model-ranking.json'),'utf8'));
 for(const day of [ranking.today,ranking.tomorrow]){
  assert.equal(day.status,'model_reference');assert.equal(day.entries.length,9);
  assert.deepEqual(day.entries.map(e=>e.rank),[1,2,3,4,5,6,7,8,9]);
  assert.equal(new Set(day.entries.map(e=>e.id)).size,9);
  for(const e of day.entries){
   assert.ok(Array.from(e.home).length>=90&&Array.from(e.home).length<=120,e.id+' home');
   assert.ok(Array.from(e.detail).length>=90&&Array.from(e.detail).length<=120,e.id+' detail');
   assert.notEqual(e.home,e.detail);
   assert.equal(e.surf_size.status,'experimental');
   assert.match(e.surf_size.label,/^(フラット|スネ|ヒザ|モモ|コシ|ハラ|ムネ|カタ|アタマ)(〜.+)?$/);
   assert.ok(e.home.includes('モデル')&&e.detail.includes('モデル'));
  }
 }
 const before=snap();
 for(const [i,p] of pages.entries()){
  const html=before[i];
  assert.equal((html.match(/<!-- KS-MODEL:[a-z0-9_]+:START -->/g)||[]).length,1);
  assert.equal(strip(html,p.id),p.id==='ranking'?homeOriginal:original);
  if(p.id==='ranking')assert.ok(!html.includes('data-forecast')&&!html.includes('daily-forecast'));
  assert.ok(html.includes('ks-model'));
  if(p.id==='ranking'){
   assert.equal(html.split('関東 波ランキング BEST9</span>').length,3);
   assert.ok(html.includes('今日 <time datetime="'+today+'">11月27日（金）</time> 朝9時'));
   assert.ok(html.includes('明日 <time datetime="'+tomorrow+'">11月28日（土）</time> 朝9時'));
   assert.equal(html.split('11月27日（金） 07:20 更新').length,3);
   assert.ok(!html.includes('予報データ生成：'));
  }else assert.ok(html.includes('<div class="ks-model-day" data-day="today"><h2>今日') && html.includes('<div class="ks-model-day" data-day="tomorrow"><h2>明日'),'day colors on '+p.id);
  assert.ok(html.includes('--day-head:#075985')&&html.includes('--day-head:#9a3412'),'distinct palette on '+p.id);

  if(p.id!=='ranking')assert.ok(html.includes('（'+today+'）')&&html.includes('（'+tomorrow+'）'),'absolute dates on '+p.id);
  if(p.id!=='ranking')assert.ok(html.includes('<time datetime="'+gen+'">2026-11-27 07:20 JST</time>'),'JST generation time on '+p.id);
  const modelMarkup=html.slice(html.indexOf('<!-- KS-MODEL:'), html.indexOf('<!-- KS-MODEL:'+p.id+':END -->')).replace(/<style[^>]*>[\s\S]*?<\/style>/g,'');
  assert.doesNotMatch(modelMarkup,/試験推定|波サイズ予想/);
  assert.match(modelMarkup,/朝9時の沖合モデル：波高 [0-9.]+ m ／ 周期 [0-9.]+ 秒 ／ 風/);
  if(i===0){
   assert.equal((modelMarkup.match(/KSモデル参考ランキング BEST9/g)||[]).length,2);
   assert.equal((modelMarkup.match(/<ol class="ks-model-list">/g)||[]).length,2);
   assert.match(modelMarkup,/Open-Meteo.*参考順位.*安全性を示すものではありません/);
   assert.deepEqual([...modelMarkup.matchAll(/<h3>([1-9])位 <a href="spots\/([^/]+)\/"/g)].map(m=>[Number(m[1]),m[2]]),
     [...ranking.today.entries,...ranking.tomorrow.entries].map(e=>[e.rank,e.slug]));
   assert.ok(html.indexOf('KS-MODEL:ranking:END')<html.indexOf('KS-RESEARCH:ranking:START'));
  }else{
   assert.doesNotMatch(modelMarkup,/BEST9|参考ランキング|[1-9]位|<ol/);
   assert.match(modelMarkup,/順位・おすすめは付けていません/);
   assert.ok(html.includes('今日のモデル予報'));assert.ok(html.includes('明日のモデル予報'));
  }
 }
 render();assert.deepEqual(snap(),before,'Idempotent rendering');
 // Verified editorial should replace only the articles, never ranks or forecast metadata.
 const edited={schema_version:1,status:'ready',slot:'morning',date:today,generated_at:'2026-11-27T08:00:00+09:00',model_generated_at:gen,articles:{}};
 for(const e of ranking.today.entries){
   edited.articles[e.id]={
     home:e.home.replace('朝9時','朝の9時'),detail:e.detail.replace('朝9時','朝の9時'),
     wave_9_m:e.model_wave_min_m,period_9_s:e.model_period_s,wind_label:e.wind.label
   };
 }
 fs.mkdirSync(path.join(editorialDir,'morning'),{recursive:true});
 const editorialFile=path.join(editorialDir,'morning',today+'.json');
 fs.writeFileSync(editorialFile,JSON.stringify(edited));
 render();
 let updated=JSON.parse(fs.readFileSync(path.join(site,'data/model-ranking.json'),'utf8'));
 assert.ok(updated.today.entries.every(e=>e.editorial==='reviewed'));
 const renderedHome=fs.readFileSync(path.join(site,'index.html'),'utf8');
 assert.equal((renderedHome.match(/class="ks-model-editorial"/g)||[]).length,9,'reviewed home editorial must actually render');
 for(const p of pages.filter(p=>p.id!=='ranking')){
  const rendered=fs.readFileSync(path.join(site,p.path),'utf8');
  assert.equal((rendered.match(/class="ks-model-editorial"/g)||[]).length,1,'reviewed detail editorial must actually render');
 }
 assert.deepEqual(updated.today.entries.map(e=>e.rank),ranking.today.entries.map(e=>e.rank));
 // Drift in a single spot rejects all editorial entries and keeps verified fallback.
 edited.articles[spots[0].id].wave_9_m+=1;
 fs.writeFileSync(editorialFile,JSON.stringify(edited));render();
 updated=JSON.parse(fs.readFileSync(path.join(site,'data/model-ranking.json'),'utf8'));
 assert.ok(updated.today.entries.every(e=>!e.editorial));
 // Human copy with numeric placeholders can survive small model revisions, with the
 // fresh model values interpolated before the 90-120 character quality gate.
 for(const e of ranking.today.entries){
   const a=edited.articles[e.id];
   a.home=e.home.replace(e.model_wave_min_m.toFixed(2),'{{wave_9_m}}').replace(e.model_period_s.toFixed(1),'{{period_9_s}}');
   a.detail=e.detail.replace(e.model_wave_min_m.toFixed(2),'{{wave_9_m}}').replace(e.model_period_s.toFixed(1),'{{period_9_s}}');
   assert.ok(a.home.includes('{{wave_9_m}}')&&a.home.includes('{{period_9_s}}'));
   a.wave_9_m=e.model_wave_min_m+0.1;a.period_9_s=e.model_period_s+0.5;
 }
 fs.writeFileSync(editorialFile,JSON.stringify(edited));render();
 updated=JSON.parse(fs.readFileSync(path.join(site,'data/model-ranking.json'),'utf8'));
 assert.ok(updated.today.entries.every(e=>e.editorial==='reviewed'));
 assert.ok(updated.today.entries.every(e=>!e.home.includes('{{')));
 // Missing 09h wave direction must never produce a made-up surf-size estimate.
 const missingDirection=path.join(site,'data',spots[1].id+'.json');
 const existing=JSON.parse(fs.readFileSync(missingDirection,'utf8'));
 existing.hourly[0].model_wave_direction_deg=null;
 fs.writeFileSync(missingDirection,JSON.stringify(existing));
 render();
 const heldDirection=JSON.parse(fs.readFileSync(path.join(site,'data/model-ranking.json'),'utf8'));
 assert.equal(heldDirection.today.status,'held');
 assert.equal(heldDirection.tomorrow.status,'model_reference');
 const half=snap()[0];
 assert.match(half,/今日の関東 波情報.*参考順位は保留です/);
 assert.match(half,/明日の関東 KSモデル参考ランキング BEST9/);
 assert.equal((half.match(/KSモデル参考ランキング BEST9/g)||[]).length,1);
 existing.hourly[0].model_wave_direction_deg=165;
 fs.writeFileSync(missingDirection,JSON.stringify(existing));
 // A missing or malformed numeric field must not silently become zero.
 const originalRow={...existing.hourly[0]};
 for(const [field,value] of [
   ['model_wave_height_m',null],['model_wave_height_m',''],['model_wave_height_m','0.5'],
   ['model_wave_height_m',false],['model_wave_height_m',-1],
   ['wind_speed_ms',null],['wind_speed_ms',''],['wind_speed_ms',false],['wind_speed_ms',-1],
   ['period_s',null],['period_s','6'],['period_s',0]
 ]){
   existing.hourly[0]={...originalRow,[field]:value};
   fs.writeFileSync(missingDirection,JSON.stringify(existing));
   render();
   const result=JSON.parse(fs.readFileSync(path.join(site,'data/model-ranking.json'),'utf8'));
   assert.equal(result.today.status,'held',field+'='+String(value));
   assert.equal(result.tomorrow.status,'model_reference');
   assert.deepEqual(result.today.missing,[spots[1].display_name]);
 }
 // True numeric zero is valid for both wave height and wind speed.
 existing.hourly[0]={...originalRow,model_wave_height_m:0,wind_speed_ms:0};
 fs.writeFileSync(missingDirection,JSON.stringify(existing));render();
 const calm=JSON.parse(fs.readFileSync(path.join(site,'data/model-ranking.json'),'utf8'));
 assert.equal(calm.today.status,'model_reference');
 const calmEntry=calm.today.entries.find(e=>e.id===spots[1].id);
 assert.equal(calmEntry.model_wave_min_m,0);
 assert.equal(calmEntry.wind.speed,0);
 existing.hourly[0]=originalRow;
 fs.writeFileSync(missingDirection,JSON.stringify(existing));
 fs.rmSync(path.join(site,'data',spots[0].id+'.json'));
 render();
 const held=JSON.parse(fs.readFileSync(path.join(site,'data/model-ranking.json'),'utf8'));
 assert.equal(held.today.status,'held');assert.equal(held.tomorrow.status,'held');
 assert.ok(snap()[0].includes('参考順位は保留です'));
 assert.ok(snap().every((html,i)=>i===0?html.includes("11月27日（金）")&&html.includes("11月28日（土）"):html.includes('（'+today+'）')&&html.includes('（'+tomorrow+'）')),'held dates remain visible');
 assert.ok(!snap()[0].includes('KSモデル参考ランキング BEST9'));
 console.log('PASS model: home-only today/tomorrow reference ranking, intact internal artifacts, baseline preservation, idempotence, held fallback');
}finally{fs.rmSync(tmp,{recursive:true,force:true});}
