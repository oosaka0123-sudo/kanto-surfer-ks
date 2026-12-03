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
