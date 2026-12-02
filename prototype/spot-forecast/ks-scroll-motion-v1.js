/* Shared KS scroll effects. Independent of forecast and menu code. */
(function(){
  "use strict";
  if(document.getElementById("ks-scroll-progress"))return;
  var bar=document.createElement("div"), fill=document.createElement("span");
  bar.id="ks-scroll-progress";bar.setAttribute("aria-hidden","true");
  bar.appendChild(fill);document.body.prepend(bar);
  var reduced=window.matchMedia("(prefers-reduced-motion: reduce)"), frame=0;
  var active=new Map(), seen=new WeakSet(), observer=null;
  function update(){
    frame=0;
    var root=document.scrollingElement||document.documentElement;
    var max=root.scrollHeight-root.clientHeight;
    var p=max>0?Math.min(1,Math.max(0,root.scrollTop/max)):0;
    fill.style.transform="scaleX("+p+")";
  }
  function schedule(){if(!frame)frame=requestAnimationFrame(update);}
  window.addEventListener("scroll",schedule,{passive:true});
  window.addEventListener("resize",schedule,{passive:true});
  window.addEventListener("pageshow",schedule);
  window.addEventListener("load",schedule,{once:true});
  if("ResizeObserver" in window)new ResizeObserver(schedule).observe(document.body);
  update();
  var selector=[
    ".ks-model-item",".ks-guide-cards>li",".ks-guide-plan",
    ".spot-link",".ks-guide-index .ks-area",".ks-guide-section h2",
    ".ks-guide-section img",".ks-guide-toc",".ks-guide-facts",
    ".ks-guide-table-wrap",".ks-guide-faq",".ks-guide-emergency",
    ".ks-guide-actions",".ks-guide-advertise",".ks-section",
    ".forecast-section>.section-title",".forecast-section>.forecast-shell",
    ".forecast-section>.forecast-panel",".daily-section>.section-title",
    ".daily-section>.forecast-panel",".ks-model-day>h2",".ks-slot",
    ".ks-model-article",".kugenuma-video-hero__advice",
    ".kugenuma-video-hero__advice-details",".spot-guide-link",
    "main>h1","main.info-page>p:not(.beta-label)"
  ].join(",");
  function stop(el){var a=active.get(el);if(a){a.cancel();active.delete(el);}}
  function finishAll(){active.forEach(function(a){a.cancel();});active.clear();if(observer)observer.disconnect();}
  function setup(){
    finishAll();
    if(reduced.matches||!("IntersectionObserver" in window)||!Element.prototype.animate)return;
    document.documentElement.classList.add("ks-motion-ready");
    observer=new IntersectionObserver(function(entries){
      var batch=entries.filter(function(e){return e.isIntersecting&&!seen.has(e.target);});
      batch.sort(function(a,b){return a.boundingClientRect.top-b.boundingClientRect.top||a.boundingClientRect.left-b.boundingClientRect.left;});
      batch.forEach(function(e,i){
        var el=e.target;seen.add(el);observer.unobserve(el);el.dataset.ksMotionSeen="1";
        if(reduced.matches||el.contains(document.activeElement))return;
        var st=getComputedStyle(el);
        if(st.animationName!=="none"||st.opacity!=="1")return;
        var anim=el.animate([{opacity:.15,translate:"0 15px"},{opacity:1,translate:"0 0"}],
          {duration:500,delay:Math.min(i,3)*55,easing:"cubic-bezier(.22,.61,.36,1)",fill:"backwards"});
        active.set(el,anim);
        anim.onfinish=anim.oncancel=function(){if(active.get(el)===anim)active.delete(el);};
      });
    },{threshold:.02});
    var items=Array.from(document.querySelectorAll(selector)).filter(function(el){
      return !el.closest("header,footer,.ks-guide-entry-card,.ks-guide-hero,.ks-katakai-guide-hero,.ks-yuigahama-guide-hero,.ks-onjuku-guide-hero")&&!el.closest("[hidden]");
    });
    var selected=new Set(items);
    items.forEach(function(el){
      if(seen.has(el))return;
      for(var p=el.parentElement;p;p=p.parentElement)if(selected.has(p))return;
      observer.observe(el);
    });
  }
  document.addEventListener("focusin",function(e){active.forEach(function(a,el){if(el.contains(e.target))stop(el);});});
  function preference(){if(reduced.matches)finishAll();else setup();schedule();}
  if(reduced.addEventListener)reduced.addEventListener("change",preference);else reduced.addListener(preference);
  setup();
})();
