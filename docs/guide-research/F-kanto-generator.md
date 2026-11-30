# F: 関東サイト生成パイプライン調査（Issue #87 ガイド9ページ追加用）

調査日: 2026-11-30 / 対象: `feat/guide-87`（= main `abc7dd6`）/ 担当: research agent F（読み取りのみ）

> 行番号はすべて `abc7dd6` 時点。「未確認」と書いた項目は推測で埋めていない。

---

## 1. 生成パイプライン

### 1.1 全体フロー（CI）

`.github/workflows/deploy-pages.yml` の build job が次の順で実行する。

| 順 | step | 根拠 |
|---|---|---|
| 1 | 構文チェック・smoke（php -l / node --check / 各smoke） | deploy-pages.yml:90-114 |
| 2 | Open-Meteo 取得（**ネットワーク**） | deploy-pages.yml:116-117 |
| 3 | 正規化 | deploy-pages.yml:119-120 |
| 4 | 公開 payload 生成 | deploy-pages.yml:122-123 |
| 5 | **静的サイト生成 `build_pages_site.php`** | deploy-pages.yml:125-126 |
| 6 | 調査記事を後挿入 `render_research_v2.cjs` | deploy-pages.yml:128-129 |
| 7 | BEST9・短文記事を後挿入 `render_model_rankings.cjs` | deploy-pages.yml:131-132 |
| 8 | Verify Pages artifact | deploy-pages.yml:134-227 |
| 9 | artifact upload → deploy（PR時は deploy しない） | deploy-pages.yml:229-250、条件 :235 |

### 1.2 `scripts/build_pages_site.php` が出力するルート・ファイル

オプション: `--public-dir`（既定 `data/public`）、`--output-dir`（既定 `build/pages`）、`--config`（既定 `config/representative-spots.json`）（build_pages_site.php:6-9, parseOptions :963-974）。

| 出力 | 生成箇所 | 備考 |
|---|---|---|
| 出力ディレクトリを**丸ごと削除して再作成** | :17, resetDirectory :987-996 | repo root と `/` のみ拒否（:991） |
| `app.js` / `styles.css` コピー | :19-20 | styles.css は後で追記あり（:130-133） |
| `media/kugenuma-hero-muted.mp4` | :21-22 | |
| `.nojekyll` | :23 | |
| `CNAME`（`kanto.rss7.net`） | :24 | |
| `google10b52f5d3ce8d9fd.html`（Search Console 確認） | :25-28 | |
| `robots.txt` | :29-32 | `Sitemap: https://kanto.rss7.net/sitemap.xml` |
| `.htaccess`（https強制・404） | :33-39 | |
| `404.html`（noindex,follow） | :40-43 | |
| `data/{id}.json` ×9 | :46-62（copyRequired :57-58） | 中身は**読まずコピーするだけ** |
| `data/index.json`（あれば） | :64-65 | |
| `/index.html`（ホーム） | :71-75 → buildForecastPage | |
| `/spots/{slug}/index.html` ×9 | :77-85 → buildForecastPage | slug 検証 :51-54 |
| `/about/` `/privacy/` `/contact/` | :87-96 → buildInfoPage | info_pages.php の return 配列順 |
| `/contact/thanks/`（noindex、sitemap 非掲載） | :98-114 → buildInfoPage | |
| `sitemap.xml` | :116-128 | |

**HANDOFF の「13ページ」（HANDOFF.md:251）は検証済み**: `/` 1 + `/spots/{slug}/` 9（config/representative-spots.json:6-113 の9件）+ about/privacy/contact 3 = 13 の index 対象 HTML。これに加え noindex の `/contact/thanks/`、`404.html`、Google 確認ファイルが生成される。CI 側の件数チェックも 9 スポット（deploy-pages.yml:205）、信頼3ページ（:206-208）、data JSON 11件（:190。9 spot + index.json + render_model_rankings が書く model-ranking.json＝render_model_rankings.cjs:218）。

後処理で書き換わるのは **index.html と 9 スポットページのみ**（render_research_v2.cjs:163-164、render_model_rankings.cjs:215-216）。挿入位置はホームが `</main>` 直前、スポットが**最初の `<section class="forecast-section"`** の直前（render_research_v2.cjs:172、render_model_rankings.cjs:209-210）。

### 1.3 共通部品の生成箇所

| 部品 | 関数 / 位置 |
|---|---|
| `<head>`（スポット・ホーム）: robots / description / canonical / title / CSS・JS（?v=ハッシュ） | buildForecastPage :227-239（canonical 算出 :224-225、ハッシュ :222-223） |
| `<head>`（情報ページ） | buildInfoPage :939-952（canonical :925、robots :926） |
| ヘッダー | スポット :241-245 / 情報 :954 |
| SNS アイコン（ヘッダー・フッター） | buildKantoSnsLinks :906-916 |
| ハンバーガーメニュー | buildHeaderMenu :870-883（about/contact/privacy 固定 :879-881） |
| 9スポットリンク（メニュー・フッター共用） | buildSpotNavigationLinks :885-893 |
| フッター | スポット :275 / 情報 :956（両者ほぼ同一文字列の重複） |
| 戻るリンク・eyebrow（情報ページ） | :955 `← ホームへ` / `KANTO SURFER KS / SITE INFO`（固定文字列） |
| sitemap | :116-128 |
| robots.txt | :29-32 |
| 追加 CSS（全ページ共通 styles.css 末尾） | :130-133 |

**存在しないもの（grep で確認、`og:|ld+json|breadcrumb|BreadcrumbList|share|twitter:card` を data/ 以外で検索）**: OGP メタ、JSON-LD、パンくず、シェアボタンは生成コードに**一切ない**。breadcrumb は docs/site-architecture-v1.md:154, :161-167 に方針として書かれているだけで未実装。

### 1.4 ベース URL / 正規ドメイン

定数化されておらず **`https://kanto.rss7.net/` が文字列で直書き**: :24（CNAME）、:31（robots）、:37（.htaccess）、:116-121（sitemap）、:225（スポット canonical）、:925（情報ページ canonical）。docs/site-architecture-v1.md:140 の「host はデプロイ設定から注入しコードに固定しない」とは**乖離している**（現状は直書き）。ガイド追加でも同じ直書きに合わせるのが最小差分（定数化は別 Issue 推奨）。

---

## 2. info_pages.php の組み込み方（ガイドで再利用する型）

### 2.1 登録

`info_pages.php` は HEREDOC 本文を組み立て、slug をキーとする連想配列を `return` する（info_pages.php:176-195）。

```php
return [
    'about' => [
        'title' => 'サイト概要・理念｜関東サーファーKS',
        'description' => '...',
        'heading' => 'サイト概要',
        'body' => $about,
    ],
    'privacy' => [...],
    'contact' => [...],
];
```

本文内リンクは 1 階層下前提の相対パス（例 `../spots/kugenuma/` info_pages.php:42-44、`../contact/` :75）。

### 2.2 ページ生成

```php
$infoPages = require __DIR__ . '/info_pages.php';          // build_pages_site.php:87
foreach ($infoPages as $slug => $page) {                    // :89
    $dir = $outputDir . '/' . $slug;
    ensureDirectory($dir);
    atomicWrite($dir . '/index.html',
        buildInfoPage($spots, $slug, $page['title'], $page['description'], $page['heading'], $page['body']));
}
```

`buildInfoPage(array $spots, string $slug, string $title, string $description, string $heading, string $body, string $relativePrefix = '../', bool $noindex = false)`（:918-921）。

- slug に `/` を含めても canonical は正しく組まれる: `implode('/', array_map('rawurlencode', explode('/', $slug)))`（:925）。実例が `/contact/thanks/`（:104-113、`$relativePrefix='../../'`）。→ **`guides/{slug}` + `'../../'` でそのまま 2 階層ページが作れる**。
- slug が `contact` / `contact/thanks` の時だけ JS を埋め込む（:929-938）。それ以外の slug は影響なし。

### 2.3 sitemap 登録

```php
$sitemapUrls = ['https://kanto.rss7.net/'];                                   // :116
foreach ($spots as $spot) { $sitemapUrls[] = 'https://kanto.rss7.net/spots/' . rawurlencode((string)$spot['slug']) . '/'; }  // :117-119
foreach (array_keys($infoPages) as $slug) { $sitemapUrls[] = 'https://kanto.rss7.net/' . rawurlencode((string)$slug) . '/'; } // :120-122
```

注意: :121 は slug 全体を `rawurlencode` するため、`guides/kugenuma` を `$infoPages` に混ぜると `/` が `%2F` になる。**ガイドは `$infoPages` に混ぜず、別ループで sitemap に追加する**必要がある（:122 の直後が挿入点）。thanks は意図的に sitemap 外（:98 コメント、CI :142）。

### 2.4 CSS

- 情報ページ用 CSS は**ファイルコピーではなく、毎ページ `<style id="ks-info-styles">` にインライン展開**（:927-928, :950）。セレクタは `.ks-info-page` スコープ（info-pages.css:1-2）。
- `styles.css` はコピー（:20）後に `$extraCss` を追記（:130-133）。`?v=` は**ソース** `prototype/spot-forecast/styles.css` のハッシュ（:223, :924）なので、ソースを編集すると全ページの `?v=` が変わる。
- `info-pages.css` を編集すると about/contact/privacy/thanks のインライン CSS が変わる（バイト差分発生）。

→ ガイド専用スタイルは **ガイド本文側の `<style>`（または新規 `guide-pages.css` をガイドだけにインライン）** にすると既存ページのバイト不変を保てる。

---

## 3. 推奨 URL

**推奨: `/guides/{slug}/`（slug はスポットの永久 slug と同一。例 `/guides/kugenuma/`、`/guides/oarai-onuki/`）**

根拠:
- 正本 docs/site-architecture-v1.md:29 に将来候補として `/guides/{slug}/` が明記。:186「この文書はページ構成・URL・SEO・内部リンクの正本」。
- 公開 URL の恒久単位はスポット（:10）、`/spots/{slug}/` は固定（:21、HANDOFF.md:260）。スポット配下に `guide/` を生やす設計は docs にない。
- slug は公開後不変（:46）、URL は小文字 ASCII・ハイフン・末尾スラッシュ（:18）→ 既存 slug（config/representative-spots.json の `slug`）を再利用すれば新規命名不要。
- 実装面でも `/guides/` は render_*.cjs（:163-164 / :215-216）と CI の `spots` 深さチェック（deploy-pages.yml:205, :212-215）に一切触れない。

条件・注意:
- docs:12, :74, :181 は「十分な独自本文がある時のみガイドを追加」「ガイド記事の空ページは作らない」。中身の薄いページは方針違反。
- docs:186 により、実装 PR で site-architecture-v1.md の URL ルール（:20-24）へ `/guides/{slug}/` を「現行」として移す更新を同時に行うのが筋。
- 代替 `/spots/{slug}/guide/` は CI チェック上は壊れない（maxdepth 2 のため）が、docs 根拠がなく推奨しない。

---

## 4. 双方向リンクの最小挿入点

### 4.1 スポットページ → ガイド

前提: 9スポットすべてが「pilot」扱い（buildForecastPage :174-178 で 9 id 全部が kugenuma/yuigahama/ibaraki/chiba のいずれか）→ `beta-intro` は出ず（:248）、ヒーロー（:180-181）・Windy（:271）・スポット情報（:272）・地図（:273）構成。

**推奨挿入点: build_pages_site.php:273 のアクセスマップ連結の直後、`</main>`（:274）の直前**に、`!$homePage` のときだけ小さなブロックを追加。

```php
// 例（概念）: :273 の末尾 `. '` の手前に
. (!$homePage ? '<nav class="spot-guide-link" aria-label="スポットガイド"><a href="' . h($assetPrefix . 'guides/' . rawurlencode((string)$activeSpot['slug']) . '/') . '">' . h($name) . 'のサーフガイド</a></nav>' : '')
```

この位置を選ぶ理由:
- 波・風タイトル（:257）、予報（:255-269）、10日間表（:270, buildDailySection :849-864）、Windy、ライブカメラ（ヒーロー内 :391 / 各 Camera 関数）、地図・座標（:457-486 ほか）、スポット情報本文（:496-506 と str_replace 群）に**触れない**。
- **`<section class="forecast-section"` を使わない**こと。後処理の挿入アンカーは「最初の forecast-section」（render_research_v2.cjs:172, render_model_rankings.cjs:210）。末尾に置けば最初の出現位置は変わらないが、class は `nav`/独自 class にしておくのが安全。
- CI :161 は「kugenuma-access-map が daily-forecast より後かつ `<footer` より前」を検査 → 地図の後ろ・`</main>` 前への追加は条件を維持。
- ホームは :282-291 で forecast-section〜`</main>` を除去するので、`!$homePage` ガードで明示的に除外（除去ロジックの検査 :288 にも影響しない）。
- `$assetPrefix` はスポットで `'../../'`（:83）→ `../../guides/{slug}/` が正しく解決。

非推奨の挿入点:
- buildKugenumaBottom（:496-506）内: 他8地点が str_replace でこの文字列を流用（:578-585, :696-702, :836-842）しており、置換対象を壊すリスク。
- フッター（:275 / :956）・メニュー（buildHeaderMenu :870-883）: 全13ページのバイトが変わる。sns_links_smoke.cjs:24-25 / kanto_ui_menu_smoke.cjs:9-16 は「`footer-spot-grid` / `menu-spot-group` から最初の `</div>` まで」の `<a>` 数＝9 を検査しているため、その div 内に足すと即失敗。

### 4.2 ガイド → スポットページ

ガイド本文（新規 `scripts/guide_pages.php` 等の HEREDOC）内に `../../spots/{slug}/` への通常リンクを置くだけ。加えて buildInfoPage が生成するヘッダーメニュー・フッターに 9 スポットリンクが自動で入る（:923, :954, :956）。

### 4.3 ガイドページ生成の挿入点

build_pages_site.php:114（thanks 生成の後）〜:116（sitemap 構築前）の間に、thanks と同型で:

```php
$guidePages = require __DIR__ . '/guide_pages.php';   // slug => [title, description, heading, body]
foreach ($guidePages as $slug => $page) {
    $dir = $outputDir . '/guides/' . $slug; ensureDirectory($dir);
    atomicWrite($dir . '/index.html', buildInfoPage($spots, 'guides/' . $slug, $page['title'], $page['description'], $page['heading'], $page['body'], '../../'));
}
```

と、:122 直後に `https://kanto.rss7.net/guides/{slug}/` を sitemap 追加。slug は `$seenSlugs`（:45-55）と照合して config の 9 slug と一致することを検証すると安全。

既知の制約: buildInfoPage の eyebrow `KANTO SURFER KS / SITE INFO` と `← ホームへ` は固定（:955）。変えたい場合は**既定値付きの省略可能引数**を追加すれば既存4ページの出力は不変。

また、新規 PHP ファイルを足す場合は deploy-pages.yml の `paths`（:7-34, :37-64）と構文チェック（:97-99）に追加しないと、そのファイルだけの変更で CI/デプロイが走らない（ワークフロー変更になるので要承認判断）。`build_pages_site.php` 自体は paths に含まれる（:27, :57）。

---

## 5. ローカルビルド

### 5.1 実行結果

**本調査では実行できなかった**。このセッションでは PowerShell ツールの使用が権限で拒否されたため、`php -v` も build も未実行（PHP の有無は未確認）。迂回はしていない。

### 5.2 ネットワークなしで実行できるかの判断（コード根拠）

- `build_pages_site.php` 自体は**ネットワーク通信を一切しない**（ファイルコピー・文字列生成のみ。curl/HTTP 呼び出しなし、:1-1039）。
- ただし `data/{id}.json` 9件が必須（copyRequired :57-58, :1011-1015）。リポジトリの `data/public/` は `.gitkeep` のみ（.gitignore:19-20 で JSON は追跡外）→ **そのままでは "Required file missing" で exit 1**。
- JSON の中身は build_pages_site では解析されない（コピーのみ）ので、**ダミー JSON（`{}`）9件**を一時 public ディレクトリに置けば HTML 生成までは通る。HTML の差分比較（before/after）にはこれで十分。
- `media/kugenuma-hero-muted.mp4` は存在（追跡済み）。`content/approved/kugenuma.json` は build では読まれない（buildApprovedKugenumaArticle :300 は定義のみで呼び出しなし）。
- `--output-dir` は**実行のたびに削除・再作成**（:17, :994）→ repo 外の専用一時ディレクトリを指定すること。

手順案（PHP 8.x 前提、CI は 8.4 :86。`str_contains` 使用 :288 のため PHP 8 必須）:

```powershell
$t = Join-Path $env:TEMP 'ks87-build'; New-Item -ItemType Directory -Force "$t\public" | Out-Null
'kugenuma','yuigahama','oarai_onuki','kashima_hirai','katakai','ichinomiya','taito','onjuku','kamogawa_maruki' | % { Set-Content "$t\public\$_.json" '{}' -Encoding utf8 }
php scripts/build_pages_site.php --public-dir="$t\public" --output-dir="$t\site-before"
# 変更後に --output-dir="$t\site-after" で再実行し、git diff --no-index で比較
```

- `render_research_v2.cjs` は `content/research` を読むだけでローカル実行可能と思われるが未検証。`render_model_rankings.cjs` は data JSON の実予報値を使うためダミーでは失敗する見込み（未検証）。これらはガイドページに触れない（§1.2）ので、before/after 比較は build_pages_site 単体で十分。
- `fetch_open_meteo.php` は実行しないこと（ネットワーク）。

---

## 6. 既存テスト / CI

| チェック | 内容 | ローカル実行 |
|---|---|---|
| Syntax checks | deploy-pages.yml:90-114（php -l、node --check、tide/contact/research/model smoke） | 同コマンドをそのまま実行 |
| Verify Pages artifact | :134-227（シェル + jq + node） | bash/jq 前提。Windows では Git Bash 等が必要。jq の data チェック（:147-155, :187, :191, :198）は実データ必須 |
| `tests/sns_links_smoke.cjs SITE` | 13ページのヘッダー/フッター SNS・9スポット（:4-5 固定リスト） | `node tests/sns_links_smoke.cjs <site>`（styles.css の追記 CSS も検査 :28-29） |
| `tests/info_pages_smoke.cjs SITE` | about/contact/privacy のみ（:8） | `node tests/info_pages_smoke.cjs <site>` |
| `tests/thank_you_smoke.cjs SITE` | thanks・sitemap 非掲載 | `node tests/thank_you_smoke.cjs <site>` |
| `tests/kanto_ui_menu_smoke.cjs` | 13ページのメニュー（**CI では未実行**）。:31 は kugenuma 以外に `compact-tide-rain-header` が無いことを要求するが、現行は全 pilot 地点に同 class が出る（build_pages_site.php:187-220 は title id 等を置換するだけで class は残る）ため**現状すでに失敗する可能性が高い**（未実行・未確認） | 参考扱い |
| `validate-surf-data-contract.yml` | schema/fixture 変更時のみ（:4-22）。ガイドとは無関係 | `python scripts/test_surf_contract.py`（jsonschema 必要） |

ガイド追加時に CI へ足すべき候補: `/guides/{slug}/index.html` 9件存在、index,follow、self canonical、sitemap 掲載、スポット⇄ガイド相互リンク。新規 smoke（例 `tests/guide_pages_smoke.cjs`）を作る場合も workflow 変更になる。

CI で特に影響を受けうる既存検査:
- :190 data JSON はちょうど 11 件 → ガイドで `data/` に JSON を足さない。
- :226 `noindex,nofollow` 禁止、:227 `password|api[_-]?key|Authorization: Bearer` を HTML に含めない（ガイド本文の語彙にも注意）。
- :205 / :212-215 はスポット深さ 2 のみ → `/guides/` は無影響。

---

## 7. リグレッションリスク一覧

### 7.1 バイト不変であるべき出力（ガイド追加 PR で）

ダミーデータで before/after をビルドし `diff` で確認する対象:
- `/index.html`（ホーム）— 変更ゼロであるべき。
- `/about/` `/contact/` `/privacy/` `/contact/thanks/` `/404.html` — ゼロ（info-pages.css・buildInfoPage 既定動作を変えない）。
- `robots.txt` `CNAME` `.htaccess` `google10b52f5d3ce8d9fd.html` `.nojekyll` — ゼロ。
- `styles.css` / `app.js` — ゼロ推奨（ソース変更は全ページの `?v=` を変える :222-223, :924, :951）。
- `/spots/{slug}/index.html` ×9 — **差分は §4.1 の追加ブロックのみ**。タイトル（:156）、H、予報・波タイトル、ランキング・記事の挿入アンカー、グラフ、ライブカメラ、座標、Windy、地図は不変。
- `sitemap.xml` — 既存 13 行は順序含め不変で、ガイド 9 行が末尾に追加されるだけ。
- `data/*.json` — 不変。

### 7.2 変えてはいけないスケジュール・自動化

- `deploy-pages.yml` cron `'17 * * * *'`（:66）、トリガー paths（:4-64）、concurrency（:72-74）、deploy 条件（:235）。
- 後処理 2 スクリプトの対象ページとアンカー（render_research_v2.cjs:163-176、render_model_rankings.cjs:201-217）。
- 朝/夕の research 保存運用（コミット履歴 `Save ... research`）に関わる `content/research/**`。

### 7.3 デプロイ挙動（変更しない）

- main への push で `scripts/build_pages_site.php` 等が変わると即ビルド・デプロイ（:4-34, :27-29）。PR では build+verify のみで deploy なし（:235）。マージ＝本番反映トリガーになる点に注意。
- 新規ファイル（例 `scripts/guide_pages.php`）は paths に無いため、そのファイル単独変更ではデプロイされない（次の cron で反映）。paths への追加はワークフロー変更＝承認事項（AGENTS.md:7 の趣旨）。
- HANDOFF.md:464: `kanto.rss7.net` は GitHub Pages ではなく別 Apache（157.7.107.44）で配信され、Pages デプロイが本番ドメインに反映されていない旨の記録あり（2026-11-22時点）。生成物の `.htaccess`（:33-39）はその Apache 用。**「デプロイ成功＝本番反映」とは言えない**ため、完了判定には live verification が必要（現状は未確認）。
- HANDOFF.md:465: 実際の schedule 実行間隔は 5〜9 時間（cron 通りではない）。

### 7.4 その他の注意

- docs/site-architecture-v1.md の SEO 節（:110-114, :52-57）は noindex 前提の古い記述で、HANDOFF.md:422-423 により現在は index・sitemap・canonical 生成済み。ガイドも `index,follow`（buildInfoPage 既定 :926）で CI :226 に適合。
- docs:159「おすすめ」「BEST」等の品質優劣を暗示する内部リンク文言を使わない → スポット→ガイドのリンク文言も中立に。
- 生成 HTML は相対パス前提（スポット `../../`、情報 `../`）。ガイドは 2 階層なので本文リンクは `../../` か thanks 同様のルート絶対パス（thanks_page.php:26-27）で統一する。
