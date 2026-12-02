<?php
declare(strict_types=1);

/** Scoped guide hero; media are site-local, not shared template assets. */
function taitoGuideOverlayMedia(string $root): array
{
    $expected = [
        'taito-guide-hero-muted.mp4' => '1c33ae69108dbab2ce10bb65fccdbee87d3b85d91e292caad5a7917af376cbe1',
        'taito-guide-hero-poster.jpg' => '528e37072eac245102c98212f18ef278da6256a992e48a7f05adfe9c368dd24d',
    ];
    $present = array_filter(array_keys($expected), static fn($name) => is_file($root . '/media/' . $name));
    if ($present === []) return []; // Keep the existing guide intact until the approved pair is registered.
    if (count($present) !== count($expected)) guideFail('Incomplete Taito guide media pair');
    foreach ($expected as $name => $sha) {
        if (!hash_equals($sha, (string)hash_file('sha256', $root . '/media/' . $name))) guideFail('Taito guide media hash mismatch: ' . $name);
    }
    return array_keys($expected);
}

function applyTaitoGuideOverlay(string $html): string
{
    $main = '<main class="info-page ks-info-page">';
    $oldHeading = '<p class="beta-label">KANTO SURFER KS / SURF GUIDE</p><h1>太東サーフィンガイド</h1>';
    foreach (['<body>', $main, $oldHeading, '<nav class="ks-guide-crumbs"', '</head>'] as $marker) {
        if (substr_count($html, $marker) !== 1) guideFail('Unexpected Taito guide markup: ' . $marker);
    }
    $css = <<<'CSS'
<style id="ks-taito-guide-overlay">
.ks-taito-guide-overlay .site-header{position:fixed;inset:0 0 auto;z-index:80;width:100%;height:88px;padding:0 22px;background:transparent;border:0;box-shadow:none;transition:background-color .22s ease,box-shadow .22s ease}
.ks-taito-guide-overlay.is-scrolled .site-header{background:rgba(6,30,42,.96);box-shadow:0 5px 22px #0004}
.ks-taito-guide-overlay .site-header .brand{color:#fff;text-shadow:0 2px 18px #000b}
.ks-taito-guide-overlay .menu-button{color:#fff;background:#04141d26;border:1px solid #ffffff85;position:relative;z-index:2}
.ks-taito-guide-overlay .site-menu:not([hidden]){position:fixed;inset:0;width:100%;max-width:none;height:100dvh;max-height:none;padding:100px clamp(24px,8vw,120px) 32px;border:0;border-radius:0;box-shadow:none;overflow-y:auto;overscroll-behavior:contain;background:#082331;z-index:1}
.ks-taito-guide-overlay .site-header:has(.menu-button[aria-expanded="true"]) .brand{position:relative;z-index:2;pointer-events:none}
.ks-taito-guide-overlay .site-menu a{font-size:clamp(16px,2.2vw,24px);min-height:44px;padding:12px 8px}
.ks-taito-guide-overlay .menu-spot-group{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 14px}
.ks-taito-guide-overlay .menu-group-label{grid-column:1/-1}
.ks-taito-guide-overlay main.ks-info-page{width:100%;max-width:none;padding-top:0}
.ks-taito-guide-overlay .ks-guide,.ks-taito-guide-overlay .ks-guide-crumbs{width:min(calc(100% - 40px),1080px);margin-inline:auto}
.ks-taito-guide-overlay .ks-guide-crumbs{padding-top:30px}
.ks-taito-guide-overlay #guide-start,.ks-taito-guide-overlay .ks-guide-section,.ks-taito-guide-overlay .ks-guide-sources li{scroll-margin-top:110px}
.ks-taito-guide-hero{position:relative;isolation:isolate;overflow:hidden;min-height:100svh;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:112px 18px 36px;background:#082331 url("../../media/taito-guide-hero-poster.jpg") 50% center/cover no-repeat;color:white;gap:16px}
.ks-taito-guide-hero video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:50% center;z-index:-2}
.ks-taito-guide-hero:before{content:"";position:absolute;inset:0;z-index:-1;background:linear-gradient(180deg,#020e176b,#020e174d 32%,#020e17b3 100%)}
.ks-taito-guide-hero .beta-label{color:#fff;font:700 12px/1.5 system-ui,sans-serif;letter-spacing:.18em;margin:0;text-shadow:0 2px 8px #000}
.ks-taito-guide-hero h1{font-size:clamp(40px,7vw,72px);font-weight:500;line-height:1.2;letter-spacing:.035em;margin:0;color:#fff;text-shadow:0 3px 16px #000b;overflow-wrap:anywhere}
.ks-taito-guide-hero .ks-taito-guide-lead{color:#fff;font-size:clamp(13px,2.7vw,16px);line-height:1.7;margin:0;max-width:30em;text-shadow:0 1px 6px #000}
.ks-taito-guide-controls{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:8px 12px;margin:8px 0 0;color:#fff;font:12px/1.6 system-ui,sans-serif;text-shadow:0 1px 5px #000}
.ks-taito-guide-toggle,.ks-taito-guide-cta{min-height:44px;padding:10px 18px;color:#fff!important;background:rgba(4,20,29,.74);border:1px solid #ffffffb3;border-radius:3px;font:600 13px/1.5 system-ui,sans-serif;cursor:pointer;text-decoration:none}
.ks-taito-guide-toggle[hidden]{display:none}
.ks-taito-guide-cta{display:inline-flex;align-items:center;justify-content:center;gap:12px;min-height:48px}
.ks-taito-guide-actions{display:flex;flex-wrap:wrap;justify-content:center;gap:10px}
.ks-taito-guide-overlay .site-header a:focus-visible,.ks-taito-guide-overlay .menu-button:focus-visible{outline:2px solid #fff;outline-offset:3px}
@media(min-width:760px){.ks-taito-guide-overlay .menu-spot-group{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:760px){.ks-taito-guide-overlay .ks-guide,.ks-taito-guide-overlay .ks-guide-crumbs{width:calc(100% - 28px)}}
@media(max-width:520px){.ks-taito-guide-overlay .site-header{height:76px;padding:0 16px}.ks-taito-guide-hero{padding:88px 16px 24px;gap:14px}.ks-taito-guide-hero h1{font-size:clamp(30px,8.5vw,42px)}}
@media(prefers-reduced-motion:no-preference){.ks-taito-guide-hero h1,.ks-taito-guide-hero .beta-label,.ks-taito-guide-lead,.ks-taito-guide-actions{animation:ks-guide-enter .8s cubic-bezier(.22,1,.36,1) both}.ks-taito-guide-actions{animation-delay:.12s}.ks-taito-guide-overlay .ks-guide-reveal-in{animation:ks-guide-enter .7s cubic-bezier(.22,1,.36,1) both}@keyframes ks-guide-enter{from{opacity:.4;transform:translateY(14px)}to{opacity:1;transform:none}}}
@media(prefers-reduced-motion:reduce){.ks-taito-guide-hero video,.ks-taito-guide-toggle{display:none!important}.ks-taito-guide-overlay .site-header{transition:none}}
</style>
CSS;
    $hero = <<<'HTML'
<section class="ks-taito-guide-hero" aria-label="太東サーフィンガイド">
  <video poster="../../media/taito-guide-hero-poster.jpg" muted loop playsinline preload="none" aria-hidden="true" disablepictureinpicture data-src="../../media/taito-guide-hero-muted.mp4"></video>
  <p class="beta-label">KANTO SURFER KS / SURF GUIDE</p>
  <h1>太東サーフィンガイド</h1>
  <p class="ks-taito-guide-lead">駐車場・アクセス・設備・波の特徴・周辺情報</p>
  <div class="ks-taito-guide-controls"><span>背景はイメージ映像（ライブではありません）</span><button type="button" class="ks-taito-guide-toggle" hidden>背景動画を停止</button></div>
  <div class="ks-taito-guide-actions"><a class="ks-taito-guide-cta" href="#guide-start">ガイドを見る <span aria-hidden="true">↓</span></a><a class="ks-taito-guide-cta" href="../../spots/taito/">波予報を見る <span aria-hidden="true">→</span></a></div>
</section>
<script id="ks-taito-guide-motion">
(function(){
  var hero=document.querySelector(".ks-taito-guide-hero"),video=hero.querySelector("video"),button=hero.querySelector(".ks-taito-guide-toggle");
  var motion=window.matchMedia("(prefers-reduced-motion: reduce)"),userPaused=false;
  function rate(){video.defaultPlaybackRate=.5;video.playbackRate=.5;}
  function sync(){button.textContent=video.paused?"背景動画を再生":"背景動画を停止";}
  function play(){rate();video.play().catch(sync);}
  function preference(){
    if(motion.matches){video.pause();button.hidden=true;return;}
    if(!video.getAttribute("src")){video.src=video.dataset.src;video.muted=true;rate();}
    button.hidden=false;
    if(!userPaused)play();else sync();
  }
  video.addEventListener("play",sync);video.addEventListener("pause",sync);video.addEventListener("loadedmetadata",rate);
  button.addEventListener("click",function(){if(video.paused){userPaused=false;play();}else{userPaused=true;video.pause();}});
  if(motion.addEventListener)motion.addEventListener("change",preference);else if(motion.addListener)motion.addListener(preference);
  preference();
  function updateHeader(){document.body.classList.toggle("is-scrolled",window.scrollY>36);}
  window.addEventListener("scroll",updateHeader,{passive:true});window.addEventListener("pageshow",updateHeader);updateHeader();
  document.addEventListener("DOMContentLoaded",function(){
    var menu=document.getElementById("site-menu"),trigger=document.querySelector(".menu-button");
    if(menu&&trigger){
      var open=false,priorOverflow="",blocked=[];
      function update(){
        var next=!menu.hidden;if(next===open)return;open=next;
        if(open){
          priorOverflow=document.documentElement.style.overflow;document.documentElement.style.overflow="hidden";
          blocked=Array.from(document.querySelectorAll("main,footer,.site-header .brand,.site-header .sns-buttons")).map(function(el){var old=el.inert;el.inert=true;return [el,old];});
          (menu.querySelector("a[href]")||trigger).focus({preventScroll:true});
        }else{
          document.documentElement.style.overflow=priorOverflow;
          blocked.forEach(function(pair){pair[0].inert=pair[1];});blocked=[];trigger.focus({preventScroll:true});
        }
      }
      new MutationObserver(update).observe(menu,{attributes:true,attributeFilter:["hidden"]});
      document.addEventListener("keydown",function(e){
        if(!open||e.key!=="Tab")return;
        var nodes=[trigger].concat(Array.from(menu.querySelectorAll("a[href]")));
        var index=nodes.indexOf(document.activeElement);
        if(index<0||(!e.shiftKey&&index===nodes.length-1)||(e.shiftKey&&index===0)){e.preventDefault();nodes[e.shiftKey?nodes.length-1:0].focus();}
      });
    }
    if(!document.querySelector('script[src*="scroll-effects.js"]')&&!motion.matches&&"IntersectionObserver" in window){
      var observer=new IntersectionObserver(function(entries){entries.forEach(function(entry){if(entry.isIntersecting){entry.target.classList.add("ks-guide-reveal-in");observer.unobserve(entry.target);}});},{threshold:.1});
      document.querySelectorAll(".ks-guide-section h2,.ks-guide-cards,.ks-guide-plans").forEach(function(el){observer.observe(el);});
    }
  });
})();
</script>
HTML;
    return str_replace(
        ['</head>', '<body>', $main, $oldHeading, '<nav class="ks-guide-crumbs"'],
        [$css . "\n</head>", '<body class="ks-taito-guide-overlay">', $main . $hero, '', '<nav class="ks-guide-crumbs" id="guide-start"'],
        $html
    );
}
