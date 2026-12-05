<?php

declare(strict_types=1);

function kantoAppHead(): string
{
    return '<link rel="manifest" href="/kanto.webmanifest">'
        . '<link rel="apple-touch-icon" sizes="180x180" href="/app-icons/icon-180.png">' . kantoInstallPrompt();
}

function kantoInstallPrompt(): string
{
    return <<<'HTML'
<!-- kanto-install:start -->
<style>
#ks-install-banner[hidden],#ks-install-menu[hidden]{display:none!important}
#ks-install-banner{position:fixed;z-index:90;left:50%;transform:translateX(-50%);bottom:max(12px,env(safe-area-inset-bottom));box-sizing:border-box;width:min(420px,calc(100% - 24px));max-height:45vh;overflow:auto;padding:12px;border:1px solid #547381;border-radius:12px;background:#082331;color:#fff;box-shadow:0 4px 20px #0005;font:inherit}
#ks-install-banner .ks-install-top{display:flex;align-items:center;gap:10px}
#ks-install-banner img{width:44px;height:44px;border-radius:8px;flex:none}
#ks-install-banner p{margin:8px 0;font-size:13px;line-height:1.55}
#ks-install-banner button,#ks-install-banner a{font:inherit;font-size:13px;cursor:pointer;min-height:44px;box-sizing:border-box}
#ks-install-banner .ks-install-close{margin-left:auto;background:transparent;color:inherit;border:0;min-width:44px}
#ks-install-banner .ks-install-actions{display:flex;gap:8px;flex-wrap:wrap}
#ks-install-banner .ks-install-action{display:inline-flex;align-items:center;justify-content:center;flex:1;background:#fff;color:#082331;border:0;border-radius:6px;padding:6px 12px;text-decoration:none;font-weight:700}
#ks-install-banner .ks-install-later{background:transparent;color:#fff;border:1px solid #547381;border-radius:6px;padding:6px 12px}
#ks-install-banner :focus-visible,#ks-install-menu:focus-visible{outline:2px solid #73d8ff;outline-offset:2px}
</style>
<script>
(function(){
'use strict';
var KEY='ks.install.dismiss.v1', INSTALLED='ks.install.done.v1', WEEK=7*86400000;
var pending=null, banner=null, menu=null, ready=false, delayed=false, suppressed=false, installed=false, busy=false;
var standalone=window.matchMedia('(display-mode: standalone)');
var appMode=function(){return standalone.matches||navigator.standalone===true||window.matchMedia('(display-mode: fullscreen)').matches||window.matchMedia('(display-mode: minimal-ui)').matches;};
var read=function(k){try{return localStorage.getItem(k);}catch(e){return null;}};
var write=function(k,v){try{localStorage.setItem(k,v);}catch(e){}};
var dismissed=function(){return suppressed||Number(read(KEY)||0)>Date.now();};
var ios=/iPad|iPhone|iPod/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1);
var mobile=ios||/Android/.test(navigator.userAgent);
var home=location.pathname==='/'||location.pathname==='/index.html';
function hidden(){return installed||appMode()||read(INSTALLED)==='1';}
function refresh(){
 if(menu)menu.hidden=hidden();
 if(!banner)return;
 var action=banner.querySelector('.ks-install-action');
 action.textContent=pending?'アプリをインストール':'追加方法を見る';
 banner.hidden=!(home&&ready&&delayed&&!hidden()&&!dismissed()&&!busy&&(pending||mobile)&&!document.hidden);
}
function dismiss(){suppressed=true;write(KEY,String(Date.now()+WEEK));refresh();}
function done(){installed=true;pending=null;write(INSTALLED,'1');refresh();}
window.addEventListener('beforeinstallprompt',function(e){if(hidden())return;e.preventDefault();pending=e;refresh();});
window.addEventListener('appinstalled',done);
window.addEventListener('storage',refresh);
document.addEventListener('visibilitychange',refresh);
if(standalone.addEventListener)standalone.addEventListener('change',refresh);
else if(standalone.addListener)standalone.addListener(refresh);
async function activate(e){
 if(busy){e.preventDefault();return;}
 if(!pending||hidden())return;
 e.preventDefault();
 var current=pending;pending=null;busy=true;refresh();
 try{
   await current.prompt();
   var choice=await current.userChoice;
   if(choice&&choice.outcome==='dismissed')dismiss();
   else {suppressed=true;refresh();}
 }catch(err){location.assign('/app/');}
 finally{busy=false;refresh();}
}
function init(){
 var group=document.querySelector('#ko-full-menu .ko-menu-links .menu-info-group')||document.querySelector('#ko-full-menu .ko-menu-links')||document.querySelector('#site-menu .menu-info-group')||document.querySelector('#site-menu');
 if(group){
   menu=document.createElement('a');menu.id='ks-install-menu';menu.href='/app/';menu.textContent='アプリを追加';
   menu.addEventListener('click',activate);group.appendChild(menu);
 }
 if(home){
   banner=document.createElement('aside');banner.id='ks-install-banner';banner.hidden=true;banner.setAttribute('aria-label','関東サーファーKS アプリのご案内');
   banner.innerHTML='<div class="ks-install-top"><strong>関東サーファーKS</strong><button class="ks-install-close" type="button" aria-label="案内を閉じる">×</button></div><p><strong>波情報をもっと手軽に。</strong></p><p>ホーム画面に追加して、毎日の波予報・ランキング・ライブカメラをすぐにチェック。無料・アプリストア不要。</p><div class="ks-install-actions"><a class="ks-install-action" href="/app/">追加方法を見る</a><button class="ks-install-later" type="button">今はしない</button></div>';
   var logo=document.createElement('img');logo.src='/app-icons/icon-192.png';logo.width=44;logo.height=44;logo.alt='';
   banner.querySelector('.ks-install-top').prepend(logo);
   banner.querySelector('.ks-install-action').addEventListener('click',activate);
   banner.querySelector('.ks-install-close').addEventListener('click',dismiss);
   banner.querySelector('.ks-install-later').addEventListener('click',dismiss);
   document.body.appendChild(banner);
 }
 ready=true;refresh();
 window.setTimeout(function(){delayed=true;refresh();},Math.max(0,5000-performance.now()));
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();
</script>
<!-- kanto-install:end -->
HTML;
}

function buildKantoAppHelp(): string
{
    return '<h2>Android（Chrome）</h2><ol><li>Chromeで関東サーファーKSのホームを開きます。</li>'
        . '<li>右上の︙から「ホーム画面に追加」または「アプリをインストール」を選びます。</li></ol>'
        . '<h2>iPhone（Safari）</h2><ol><li>Safariの共有ボタンをタップします。</li>'
        . '<li>「ホーム画面に追加」を選び、「Webアプリとして開く」が表示される場合はオンにして追加します。</li></ol>'
        . '<p>アプリストアからのダウンロードは不要です。波予報の表示にはインターネット接続が必要です。アプリ内ブラウザで追加できない場合はChromeまたはSafariで開いてください。</p>'
        . '<p><a class="back-home" href="/">関東の波予報を開く</a></p>'
        . '<h2 id="guides">関東のサーフガイド</h2>'
        . buildSurfFooterLinks();
}
