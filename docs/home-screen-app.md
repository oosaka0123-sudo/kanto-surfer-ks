Kanto home-screen web app
=========================

The standard Pages build produces `kanto.webmanifest`, the `app-icons/` files, and `/app/` installation instructions, while reusing the existing branded `/favicon.svg`. It does not add a service worker, notifications, or a forecast cache. Its shortcuts open the wave homepage and the guide links on `/app/#guides`. The help is omitted from the sitemap and marked `noindex,follow`.

Build and smoke-test with the site's normal forecast payloads:

```sh
php scripts/build_pages_site.php --public-dir=build/public --output-dir=build/pages
php scripts/build_pages_site.php --public-dir=build/public --output-dir=build/pages-base --without-web-app
node tests/kanto_home_screen_smoke.cjs build/pages build/pages-base
```

For an approved release use the existing Deploy Kanto Surfer workflow, then validate `https://kanto.rss7.net/kanto.webmanifest`, all three icons, `/app/` and `/app/#guides`, Android Chrome installability, iOS Safari home-screen behavior, and unchanged live forecast requests. No DNS changes or new deployment workflow are needed. Android installation requires an eligible browser; iOS steps are in Safari's Share menu.

## Install invitation (#115)

The generated pages reuse the official existing /app-icons/icon-192.png. The homepage shows a dismissible non-modal bottom invitation after five seconds on mobile or when the browser supplies beforeinstallprompt. The permanent header-menu link opens the native prompt when available, otherwise /app/. The footer help link remains as a no-JavaScript fallback. Native prompts require a user click. Closing or declining suppresses the invitation for seven days via localStorage, or for the current page if storage is blocked. Standalone launches and appinstalled events suppress the invitation; a saved success marker persists until site storage is cleared (uninstall detection is not reliable). iOS cannot reliably detect an installed app when launched in Safari. No new service worker, forecast cache, notification or billing API is added.

The smoke test additionally checks generated-page isolation and simulates early/late browser prompt availability, dismissal, storage failures, standalone mode and appinstalled. Simulation is not a substitute for device checks; verify iOS Safari, Android Chrome, desktop Chrome/Edge and in-app browser, safe-area, video/forecast rendering and menu on the real release before marking complete.
