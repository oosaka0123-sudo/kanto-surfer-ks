const fs=require('fs'),assert=require('node:assert/strict'),vm=require('node:vm'),path=require('path');
const root=process.argv[2];assert(root);
const html=fs.readFileSync(path.join(root,'spots/kamogawa-maruki/index.html'),'utf8');
const videoTag=html.match(/<video[^>]*>/)[0];assert(!/\bloop\b/.test(videoTag));assert(!/\bautoplay\b/.test(videoTag));assert(videoTag.includes('muted')&&videoTag.includes('playsinline')&&videoTag.includes('preload="none"'));
for(const f of ['kamogawa_maruki-hero-muted.mp4','kamogawa_maruki-hero-02.mp4','kamogawa_maruki-hero-poster.jpg']){assert(fs.statSync(path.join(root,'media',f)).size>0);assert(html.includes(f));}
const js=[...html.matchAll(/<script>([\s\S]*?)<\/script>/g)].map(m=>m[1]).find(s=>s.includes('var marukiClips='));
assert(js);
const events={},button={hidden:true,addEventListener(){}},source={dataset:{src:'../../media/kamogawa_maruki-hero-muted.mp4'}},motion={matches:false,addEventListener(){}};
let plays=0,loads=0;const video={paused:true,querySelector(){return source;},addEventListener(n,f){events[n]=f;},play(){plays++;return Promise.resolve()},pause(){this.paused=true},load(){loads++}};
const document={querySelector(s){return s.includes('toggle')?button:video;},readyState:'complete',addEventListener(){}};
vm.runInNewContext(js,{document,navigator:{},window:{matchMedia(){return motion},requestIdleCallback(f){f()},addEventListener(){}}});
assert.equal(source.src,'../../media/kamogawa_maruki-hero-muted.mp4');assert.equal(video.playbackRate,.5);assert.equal(plays,1);
events.ended();assert.equal(source.src,'../../media/kamogawa_maruki-hero-02.mp4');assert.equal(video.playbackRate,.5);
events.ended();assert.equal(source.src,'../../media/kamogawa_maruki-hero-muted.mp4');assert.equal(plays,3);assert.equal(loads,3);
motion.matches=true;events.ended();assert.equal(plays,3);
for(const id of ['ichinomiya','onjuku','katakai','taito','yuigahama','oarai-onuki'])assert(!fs.readFileSync(path.join(root,'spots',id,'index.html'),'utf8').includes('marukiClips='));
console.log('PASS Maruki overlay: deferred 0.5x, full clip playlist, reduced motion, asset copies and scope');
