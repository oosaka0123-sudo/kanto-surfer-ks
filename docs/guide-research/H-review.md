# H review — UI / SEO / Accessibility / Security / Regression / Links (Issue #87, PR #88)

- Reviewer: H (independent, no implementation involvement)
- Date: 2026-12-01
- Target: branch `feat/guide-87-submit` @ `43e7398` (commits `1d25397`, `338d311`, `43e7398`)
- Method: static review of `scripts/guide_pages.php`, `scripts/build_pages_site.php` diff, `prototype/spot-forecast/guide-pages.css`, 9 × `content/guides/*.json`, `tests/guide_pages_smoke.cjs`, `.github/workflows/deploy-pages.yml`, plus read-only WebFetch of GitHub `main`, PR #88 and the live site.
- **Tool limitation:** after the first two `git` commands, every PowerShell call (including `php -v`) was denied by the permission system. php lint, build, smoke tests, local server and Chrome layout checks were therefore **not run by H** (see "Unverified"). H did not try to work around the denial (no Desktop Commander etc.).

## Summary verdict

**Approve with conditions. No BLOCKER found. Two MAJOR items to resolve before merge.**

The template escapes everything, allows only https links, keeps slugs on a whitelist, and adds no runtime routing or external scripts. SEO markup (self canonical, unique title/description, single H1, OG with no image, BreadcrumbList/FAQPage matching the visible content, sitemap append) is correct. The main risks are process and integration ones: CI does not run the guide checks, and the branch is behind `origin/main` (#80 OGP, #81 SEO monitor), so the SEO monitor's 13-URL config will flag the 9 new URLs.

## Findings

| ID | Severity | File:line | Issue | Evidence | Recommended fix |
|---|---|---|---|---|---|
| H-1 | MAJOR | `.github/workflows/deploy-pages.yml:7-34, 37-64, 90-114, 134-227` (same on `origin/main`) | CI does not run any guide checks. `scripts/guide_pages.php`, `content/guides/**` and `tests/guide_pages_smoke.cjs` are missing from the push/pull_request `paths`. `php -l scripts/guide_pages.php` is not in Syntax checks, and `node tests/guide_pages_smoke.cjs` is not in Verify. So the reported "CI success" did not run the guide smoke test, and a PR that only changes guide JSON will not trigger CI at all. | Read of the workflow file: no `guide` string. WebFetch of `main`'s deploy-pages.yml: "guide_pages_smoke or content/guides … Not referenced". STATUS.md §6-3 already says this. | After owner approval of the workflow change: add the 3 paths to both `paths` lists, add `php -l scripts/guide_pages.php` and `node --check tests/guide_pages_smoke.cjs` to Syntax checks, and add `node tests/guide_pages_smoke.cjs "$RUNNER_TEMP/site"` to Verify Pages artifact. |
| H-2 | MAJOR | Branch base vs `origin/main`; `config/seo-monitor.json` and `scripts/seo/technical_audit.py` (on `origin/main` only) | The local `main` ref is stale. `origin/main` has `37f9cd3` (#80, adds OG to `buildForecastPage`) and `0c46268` (#81, SEO monitor). This branch has neither, so `git diff main...HEAD` does not compare against current main. #81's `config/seo-monitor.json` lists exactly 13 URLs. `technical_audit.py` raises a warning ("設定にないURLがサイトマップに含まれています") for every sitemap URL missing from that config, so the deploy will produce 9 warnings. | WebFetch of GitHub `commits/main` lists 0c46268 and 37f9cd3 after 5fa6bf7. `technical_audit.py`: `for u in locs: if u not in expected: f.warn(...)`. The PR #88 page itself says SEO-monitor config updates are a prerequisite. | Merge `origin/main` into the branch, rebuild, and re-run all smoke tests on the merged tree. Add the 9 `/guides/{slug}/` URLs to `config/seo-monitor.json` (indexable) in the same PR or a linked one. |
| H-3 | MINOR | `scripts/guide_pages.php:57-107` (renders at 134, 260, 266, 283, 298, 310) | `validateGuide` does not check `items[].text`, `cards[].name`, `plans[].steps[].text`, `swell.rows[].condition/note` or the badge type. A typo in the JSON would print a PHP "Undefined array key" warning and empty text instead of failing the build. | Code read: only title/description/lead, map.query, sources, section keys and FAQ q/a are validated. | Validate these fields as non-empty strings and call `guideFail` otherwise. |
| H-4 | MINOR | `scripts/guide_pages.php:180-181, 191, 197, 297`; `prototype/spot-forecast/info-pages.css:39` | External links use `target="_blank"` but give no notice that they open a new tab: the `↗` is `aria-hidden` and there is no text. The same `↗` also appears on internal links (forecast CTA, contact CTA, and the guide index through `.ks-area a:after`), so the icon doesn't reliably mean "external". | Code read. | Add a visually hidden "（新しいタブで開きます）" to external links, or drop `target=_blank`. Use `→` for internal CTAs. |
| H-5 | MINOR | `scripts/guide_pages.php:120` | The link text for each citation is just the digit (`[<a href="#src-1">1</a>]`), which screen readers announce as "link 1". Sources also have no link back to where they were cited. | Code read. | Add `aria-label="出典1"` (or hidden text). Optionally add a back link from each source entry. |
| H-6 | MINOR | `scripts/build_pages_site.php` (header, footer, home unchanged); `docs/site-architecture-v1.md` guide rules | Guides can only be reached from the 9 spot pages, the other guides and the sitemap. There is no link from home, header or footer, and no `/guides/` hub, so `/guides/` returns 404 on Pages. On Apache, `.htaccess` has no `Options -Indexes`, so the server may show a directory listing (this already applies to `/spots/`). | Code read. The design decision is documented. | Accepted as a design choice for now. Consider `Options -Indexes` in `.htaccess` and a later hub or footer link. |
| H-7 | MINOR (pre-existing) | `prototype/spot-forecast/info-pages.css:16` (`.ks-cta`) | White text on `#cf6b53` has about 3.6:1 contrast at 13px bold, below WCAG AA 4.5:1. The guide pages reuse this CTA 2 times per page. | Calculated: relative luminance of #cf6b53 ≈ 0.244, so (1.05/0.294) ≈ 3.57. | Darken the CTA background (e.g. ≈ `#a9503b`) or enlarge the text. Shared with the about page, so fix it site-wide in a separate PR. |
| H-8 | NIT | `content/guides/ichinomiya.json:127` | The URL has a double slash: `https://ichinomiya.org//cycling-and-surf-map`. | WebFetch: page loads, title "上総一ノ宮駅からレンタサイクル＆サーフィン体験！｜千葉県一宮町観光協会". | Change to a single slash. |
| H-9 | NIT | `content/guides/*.json` `badges` (e.g. `kugenuma.json:8-11`) | Emoji at the start of badges are read aloud by screen readers ("beach with umbrella …"). | Code read. h() escapes the whole badge, so it cannot be hidden. | Remove the emoji, or support an aria-hidden icon field. |
| H-10 | NIT | `scripts/guide_pages.php:210-230` | Since 2023 Google shows FAQPage rich results only for authoritative government/health sites, so the markup is harmless but brings little benefit. There is no Article/WebPage `dateModified`. No ratings are fabricated. | Code read. | Optional: add a `WebPage`/`Article` node with `dateModified` = `checked_at`. |
| H-11 | NIT | `scripts/guide_pages.php:41-42` | `buildGuidePages` relies on the caller (`build_pages_site.php:53`) to validate the slug before it builds the file path. | Code read. | Repeat the `^[a-z0-9]+(?:-[a-z0-9]+)*$` check in `buildGuidePages` as defence in depth. |
| H-12 | NIT | `scripts/guide_pages.php:297` | Every card uses the same link text "公式情報を見る", and the label "公式" is also used for 準一次 (tourism association) sources. | Code read. | Use `「{card name}」の情報（{publisher}）` or similar. |
| H-13 | NIT | `scripts/guide_pages.php:343-350` | The spot→guide link uses inline `style` attributes and a `<nav>` landmark for a single link, which adds a landmark to every spot page. | Code read. | Move the styles into `styles.css`. A plain `<p>`/`<div>` is enough. |

## Checks passed (with evidence)

**Security**
- All JSON-derived text goes through `h()` = `htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` (`build_pages_site.php:1067-1070`). Every interpolation in `guide_pages.php` was checked: lead, badges, labels, texts, cards, plans, FAQ, sources, map query/note and swell rows are all wrapped in `h()`. The only unescaped values are constants (`$english` from `guideSectionDefinitions`, `sprintf('%02d')`, integer source numbers).
- URLs: source URLs must match `~^https://[^\s"<>]+$~` (`guide_pages.php:74`), which blocks `javascript:` and http. Card links only use validated source URLs (`:293-297`). The map query is `rawurlencode`d (`:178`).
- JSON-LD uses `JSON_HEX_TAG | JSON_HEX_AMP` (`:240`), so a `</script>` breakout is not possible.
- Path traversal: the site is generated statically and has no runtime slug lookup. Slugs come from `config/representative-spots.json` and are regex-checked (`build_pages_site.php:53`). Unknown section keys, unknown or uncited source ids, and extra JSON files all fail the build (`guide_pages.php:52-53, 82-106`).
- Every `target="_blank"` link has `rel="noopener noreferrer"` (`:181, :197, :297`; the footer YouTube link already did). No new `<script src>` and no new external resources. The guide CSS is inlined from the repo.
- Grep of `content/guides`, `guide_pages.php`, the CSS and the test for `[<>]|javascript:|http inside text` found 0 matches. Grep for `password|api_key|Authorization|token|secret` in the PR's content and code found no secrets. Phone numbers appear only in `docs/guide-research/*.md`, and they are public municipal or facility office numbers, not personal data.

**SEO**
- Canonical is absolute and self-referencing: `https://kanto.rss7.net/guides/{slug}/` (`buildInfoPage` `$canonicalUrl` with slug `guides/{slug}`). It is printed once, and `og:url` is the same value (`guide_pages.php:128, 236`).
- Titles follow `{名}サーフィンガイド｜{keywords}【関東サーファーKS】` and are unique: the 9 `title_keywords` values combined with 9 different spot names. Descriptions are unique and 100–130 characters. The smoke test asserts both.
- `<html lang="ja">`, `robots index,follow`, a single `<h1>` (template), then H2 per section and H3 only inside course plans, so the heading order is valid. hreflang is not applicable (Japanese only).
- OG: type article, site_name, locale, title, description, url, and `twitter:card summary`. There is no `og:image`, which is intended because no image rights have been verified.
- JSON-LD: BreadcrumbList matches the visible breadcrumb (home > spot forecast > guide), and FAQPage is built from the same `faq.items` as the visible `<details>`. No Rating or Review markup.
- Sitemap: the 9 guide URLs are appended after the existing 13, and the existing order is unchanged (`build_pages_site.php` diff). `robots.txt` is unchanged.
- Internal links: guide → spot forecast (breadcrumb and CTA), guide → all 9 guides (`aria-current` on the current one), guide → contact, spot page → its guide (exactly one link, placed after the access map).

**Accessibility**
- Landmarks: header, main, footer and three labelled `<nav>`s (breadcrumb, table of contents, spot-page guide link). Each section uses `aria-labelledby` pointing to its H2.
- The swell table has `<th scope="col">` and `<th scope="row">` cells and scrolls horizontally inside a wrapper.
- `summary:focus-visible` and `.ks-info-page a:focus-visible` both have outlines (`guide-pages.css:49`, `info-pages.css:18`). There are no images, so alt text is not applicable. The breadcrumb's current item has `aria-current="page"`.
- The section ids (`access`, `faq`, `sources`, `guides` …) do not collide with ids in `build_pages_site.php`, `app.js` or the CSS (grep: 0 matches).

**Regression**
- `buildInfoPage` gains `$options` with defaults that reproduce the previous eyebrow, back link and empty extra head, so about/contact/privacy/thanks output should be byte-identical (code read).
- For forecast pages the only change is `buildSpotGuideLink` before `</main>` on the 9 spot pages, not on home (`$homePage ? ''`). The `<head>` of forecast pages is not touched. After merging with `origin/main`, #80's OG lines in `buildForecastPage` sit far from the changed line, so a three-way merge keeps them. Commit `43e7398` correctly drops the old assertion that index.html has no `og:type`, which would fail once #80 is merged, and keeps the guide-markup absence checks. #80's workflow asserts OG and titles on 10 pages (home + 9 spots) but not the sitemap count, so the guides should not break it (WebFetch of `main` deploy-pages.yml: "No assertion specifies a total count of sitemap URLs").
- The post-build renderers `render_research_v2.cjs:172` and `render_model_rankings.cjs:210` insert content before `<section class="forecast-section"` or `</main>` and only touch home and spot pages, so the guide link does not affect them.
- Unknown slugs: no page is generated, so the host serves `404.html` (Apache `ErrorDocument 404 /404.html`, Pages default) with `noindex`.
- The CI file-count checks (`data/*.json` = 11, spot index = 9) are unaffected because guides are written to `guides/`.
- PR #88 (WebFetch): Draft, no conflicts shown, CI build succeeded (run 46420228515), deploy skipped.

## Unverified

- `php -l scripts/guide_pages.php` / `scripts/build_pages_site.php`, `node --check`, a site build, `tests/guide_pages_smoke.cjs`, `sns_links_smoke`, `info_pages_smoke` and `thank_you_smoke`: **not run by H** (PowerShell permission denied). The parent's report of PHP lint + 4 smoke tests passing, Chrome 36/36 and CI success was not independently reproduced. Only the PR page's "CI build succeeded" was seen.
- Local `php -S` server, HTML inspection of rendered pages, Chrome layout at 320/390/768/PC, keyboard focus order, and measured contrast: not run.
- Byte comparison of existing pages before and after the change: not run. Byte-identity of the existing pages is inferred from the code only.
- A build of the branch merged with `origin/main` (#80/#81): not run locally.
- External links: 1 of about 99 source URLs fetched (ichinomiya double-slash URL: loads). The others are UNVERIFIED by H (reviewers B/E/AUDIT/G fetched them during research).
- Live site: `https://kanto.rss7.net/sitemap.xml` currently lists 13 URLs in the order about, contact, privacy, while the current `main` build produces about, privacy, contact. The production host therefore does not appear to serve the current `main` Pages build, which matches the HANDOFF note about a separate Apache. After deployment, live verification of `/guides/*` is required. The deploy run itself does not prove the pages are live.
