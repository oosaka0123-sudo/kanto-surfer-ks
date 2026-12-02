/* Kanto Surfer: shared, progressive-enhancement scroll effects. */
(() => {
  "use strict";
  const start = () => {
    if (!document.body || document.querySelector(".ks-scroll-progress")) return;
    const motion = window.matchMedia("(prefers-reduced-motion: reduce)");
    const bar = document.createElement("div");
    bar.className = "ks-scroll-progress";
    bar.setAttribute("aria-hidden", "true");
    document.body.appendChild(bar);
    let frame = 0;
    let previous = -1;
    const paint = () => {
      frame = 0;
      const root = document.scrollingElement || document.documentElement;
      const range = Math.max(0, root.scrollHeight - root.clientHeight);
      const ratio = range ? Math.min(1, Math.max(0, root.scrollTop / range)) : 0;
      if (ratio !== previous) {
        bar.style.transform = "scaleX(" + ratio + ")";
        previous = ratio;
      }
    };
    const schedule = () => {
      if (!frame) frame = window.requestAnimationFrame(paint);
    };
    window.addEventListener("scroll", schedule, { passive: true });
    window.addEventListener("resize", schedule, { passive: true });
    window.addEventListener("load", schedule, { once: true });
    window.addEventListener("pageshow", schedule);
    if ("ResizeObserver" in window) {
      const resize = new ResizeObserver(schedule);
      resize.observe(document.body);
      resize.observe(document.documentElement);
    }
    paint();

    // Leave first-screen content and unsupported browsers fully visible.
    // Do not change layout, existing transform/animation declarations, or scrollable charts.
    if (motion.matches || !("IntersectionObserver" in window) ||
        !("animate" in Element.prototype) || !window.CSS ||
        !CSS.supports("translate", "0 15px")) return;
    // The legacy overlay observer may still run; only the shared motion paints its targets.
    document.documentElement.classList.add("ks-motion-ready");
    const selector = [
      "main .ks-model-item", "main .ks-model-info", "main .ks-model-day > h2",
      "main .ks-slot", "main .spot-link", "main .section-title",
      "main .forecast-shell", "main .forecast-section",
      "main .spot-guide-link", "main .permanent-pages",
      "main .ks-guide-section", "main .ks-guide-section > h2",
      "main .ks-guide-section img", "main .ks-guide-emergency", "main .ks-guide-actions",
      "main .ks-guide-cards > li", "main .ks-guide-plan", "main .ks-guide-facts",
      "main .ks-guide-toc", "main .ks-area", "main .ks-section",
      "main .ks-section > h2", "main .ks-value-grid > *",
      "main .ks-facts-grid > *", "main .ks-legal-section",
      "main .ks-contact-channels > *", "main .ks-inquiry-form",
      "main .ks-thankyou-card", "main .ks-end-cta", "main .ks-legal-end",
      "main .ks-legal-toc", "main.info-page > p", "main.info-page > h1"
    ].join(",");
    const active = new Map();
    const observer = new IntersectionObserver(entries => {
      const groups = new Map();
      for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        const el = entry.target;
        observer.unobserve(el);
        if (motion.matches || el.contains(document.activeElement) ||
            getComputedStyle(el).animationName !== "none") continue;
        const parent = el.parentElement;
        const index = groups.get(parent) || 0;
        groups.set(parent, index + 1);
        try {
          const animation = el.animate([
            { opacity: 0, translate: "0 15px" },
            { opacity: getComputedStyle(el).opacity, translate: "none" }
          ], {
            duration: 500, delay: Math.min(index, 4) * 55,
            easing: "cubic-bezier(.22,.61,.36,1)", fill: "backwards"
          });
          active.set(el, animation);
          animation.onfinish = animation.oncancel = () => active.delete(el);
        } catch (_) { /* Unsupported animation: content remains visible. */ }
      }
    }, { threshold: 0 });
    const candidates = Array.from(document.querySelectorAll(selector));
    // Animate leaf blocks only: no double animation on parent + child.
    for (const el of candidates) {
      if (el.querySelector(selector) || el.closest("[hidden], [inert]")) continue;
      const rect = el.getBoundingClientRect();
      if (rect.width && rect.height && rect.top >= window.innerHeight) observer.observe(el);
    }
    // Keyboard focus must never land on temporarily transparent content.
    document.addEventListener("focusin", event => {
      for (const [el, animation] of active) {
        if (el.contains(event.target)) animation.cancel();
      }
    });
    const reduce = event => {
      if (!event.matches) return;
      observer.disconnect();
      for (const animation of active.values()) animation.cancel();
      active.clear();
    };
    if (motion.addEventListener) motion.addEventListener("change", reduce);
    else if (motion.addListener) motion.addListener(reduce);
  };
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start, { once: true });
  else start();
})();
