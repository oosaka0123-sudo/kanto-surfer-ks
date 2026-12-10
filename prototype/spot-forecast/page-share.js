/* Page share: X / LINE / Facebook links and URL copy, without third-party widgets. */
(function () {
  "use strict";
  const status = document.querySelector(".ks-page-share-status");
  let timer;
  function pageUrl() {
    const canonical = document.querySelector('link[rel="canonical"]');
    return canonical && canonical.href ? canonical.href : window.location.origin + window.location.pathname;
  }
  function notify(message) {
    if (!status) return;
    status.textContent = message;
    clearTimeout(timer);
    timer = setTimeout(() => { status.textContent = ""; }, 2400);
  }
  async function copy(url) {
    try {
      if (!navigator.clipboard || !navigator.clipboard.writeText) throw new Error("Clipboard unavailable");
      await navigator.clipboard.writeText(url);
      notify("URLをコピーしました");
      return true;
    } catch (_) {
      window.prompt("URLをコピーしてください", url);
      return false;
    }
  }
  document.querySelectorAll(".ks-share-copy").forEach((button) => {
    button.addEventListener("click", () => copy(button.getAttribute("data-url") || pageUrl()));
  });

  const toggle = document.querySelector(".ks-share-toggle");
  const pop = document.getElementById("ks-share-pop");
  if (!toggle || !pop) return;
  function setOpen(open) {
    pop.hidden = !open;
    toggle.setAttribute("aria-expanded", open ? "true" : "false");
  }
  toggle.addEventListener("click", (event) => {
    event.stopPropagation();
    setOpen(pop.hidden);
  });
  pop.addEventListener("click", (event) => {
    event.stopPropagation();
    if (event.target.closest && event.target.closest("a,button")) setTimeout(() => setOpen(false), 0);
  });
  document.addEventListener("click", () => { if (!pop.hidden) setOpen(false); });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && !pop.hidden) { setOpen(false); toggle.focus(); }
  });
}());
