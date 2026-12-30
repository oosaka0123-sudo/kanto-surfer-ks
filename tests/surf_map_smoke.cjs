'use strict';
// Usage: node tests/surf_map_smoke.cjs SITE_DIR — home surf map: nine points, positions, links, credit.
const fs=require('node:fs');
const path=require('node:path');
const assert=require('node:assert/strict');
const root=process.argv[2];
assert(root,'Usage: node tests/surf_map_smoke.cjs SITE_DIR');
const spots=JSON.parse(fs.readFileSync(path.join(__dirname,'..','config','representative-spots.json'),'utf8')).spots;
const home=fs.readFileSync(path.join(root,'index.html'),'utf8');
const start='<!-- KS-SURF-MAP:START -->',end='<!-- KS-SURF-MAP:END -->';
assert.equal(home.split(start).length,2,'one map on the home page');
const map=home.split(start)[1].split(end)[0];
assert(home.indexOf('ko-full-hero"')<home.indexOf(start)&&home.indexOf(end)<home.indexOf('<!-- KS-HOME-REGION:START -->'),'map sits between hero and regional article');
assert(map.includes('「地球地図日本 © 国土地理院」を加工して作成'),'map data credit');
assert.equal((map.match(/<button /g)||[]).length,spots.length,'one button per spot');
const boxes=[];
for(const spot of spots){
  const button=map.match(new RegExp('<button [^>]*data-point="'+spot.slug+'"[^>]*data-area="([^"]+)" style="left:([\\d.]+)%;top:([\\d.]+)%;width:([\\d.]+)%">([^<]+)</button>'));
  assert(button,spot.slug+' button');
  assert.equal(button[1],spot.region,spot.slug+' region');
  assert.equal(button[5],spot.display_name,spot.slug+' name');
  const [left,top,width]=button.slice(2,5).map(Number);
  assert(left>=0&&left+width<=100&&top>=0&&top+8.2<=100,spot.slug+' button inside the map');
  for(const box of boxes)assert(left>=box.left+box.width||box.left>=left+width||top>=box.top+8.2||box.top>=top+8.2,spot.slug+' overlaps '+box.slug);
  boxes.push({slug:spot.slug,left,top,width});
  const dot=map.match(new RegExp('<circle data-point="'+spot.slug+'" cx="([\\d.]+)" cy="([\\d.]+)"'));
  assert(dot,spot.slug+' dot');
  const lon=139.25+Number(dot[1])*1.8/390,lat=36.45-Number(dot[2])*1.8*Math.cos(35.6*Math.PI/180)/390;
  assert(Math.abs(lon-spot.longitude)<.001&&Math.abs(lat-spot.latitude)<.001,spot.slug+' dot at configured coordinates');
  assert.equal((map.match(new RegExp('<line data-point="'+spot.slug+'"','g'))||[]).length,1,spot.slug+' line');
  for(const section of ['spots','guides']){
    assert(fs.existsSync(path.join(root,section,spot.slug,'index.html')),section+'/'+spot.slug+' link target');
    if(section==='spots')assert(!fs.readFileSync(path.join(root,section,spot.slug,'index.html'),'utf8').includes(start),spot.slug+' page has no map');
  }
}
console.log('PASS surf map: '+spots.length+' points, coordinates, link targets, credit; home page only');
