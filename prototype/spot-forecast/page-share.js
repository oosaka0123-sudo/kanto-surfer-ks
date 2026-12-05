/* Share the current canonical Kanto page without third-party widgets. */
(function () {
  "use strict";
  const button = document.querySelector(".ks-page-share");
  if (!button) return;
  const status = document.querySelector(".ks-page-share-status");
  let timer;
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
    } catch (_) {
      window.prompt("URLをコピーしてください", url);
    }
  }
  button.addEventListener("click", async () => {
    const canonical = document.querySelector('link[rel="canonical"]');
    const url = canonical ? canonical.href : window.location.origin + window.location.pathname;
    const data = {title: document.title, url};
    try {
      if (typeof navigator.share === "function" &&
          (typeof navigator.canShare !== "function" || navigator.canShare(data))) {
        await navigator.share(data);
        return;
      }
    } catch (error) {
      if (error && error.name === "AbortError") return;
    }
    await copy(url);
  });
}());
