<?php

declare(strict_types=1);

require_once __DIR__ . '/guide_pages.php';
require_once __DIR__ . '/kanto_web_app.php';
require_once __DIR__ . '/taito_guide_overlay.php';
require_once __DIR__ . '/local_blog.php';
require_once __DIR__ . '/surf_map.php';

$root = dirname(__DIR__);
$options = parseOptions($argv);
$publicDir = $options['public-dir'] ?? ($root . '/data/public');
$outputDir = $options['output-dir'] ?? ($root . '/build/pages');
$configPath = $options['config'] ?? ($root . '/config/representative-spots.json');

$config = readJson($configPath);
$spots = $config['spots'] ?? null;
if (!is_array($spots) || $spots === []) {
    fail('No representative spots found.');
}

resetDirectory($outputDir, $root);
ensureDirectory($outputDir . '/data');
copyRequired($root . '/prototype/spot-forecast/app.js', $outputDir . '/app.js');
copyRequired($root . '/prototype/spot-forecast/styles.css', $outputDir . '/styles.css');
copyRequired($root . '/prototype/spot-forecast/ks-graphs.css', $outputDir . '/ks-graphs.css');
copyRequired($root . '/prototype/spot-forecast/ks-graphs.js', $outputDir . '/ks-graphs.js');
foreach (['scroll-effects.css', 'scroll-effects.js', 'favicon.svg', 'page-share.css', 'page-share.js'] as $asset) {
    copyRequired($root . '/prototype/spot-forecast/' . $asset, $outputDir . '/' . $asset);
}
ensureDirectory($outputDir . '/media');
// Preserve the existing production homepage overlay in the canonical Pages build.
foreach (['ko-home-01.mp4', 'ko-home-02.mp4', 'ko-home-03.mp4', 'ko-home-overlay-v1.css', 'ko-home-overlay-v1.js'] as $asset) {
    copyRequired($root . '/media/' . $asset, $outputDir . '/media/' . $asset);
}
copyRequired($root . '/media/kugenuma-hero-muted.mp4', $outputDir . '/media/kugenuma-hero-muted.mp4');
copyRequired($root . '/media/kugenuma-hero-poster.jpg', $outputDir . '/media/kugenuma-hero-poster.jpg');
// Tai-to artwork belongs only to this site; keep the existing gradient until both assets are present.
foreach (['taito', 'katakai', 'yuigahama', 'onjuku', 'ichinomiya', 'oarai_onuki', 'kamogawa_maruki'] as $heroSpot) {
    if (!hasFullOverlayMedia($heroSpot)) continue;
    foreach ([$heroSpot . '-hero-muted.mp4', $heroSpot . '-hero-poster.jpg'] as $asset) {
        copyRequired($root . '/media/' . $asset, $outputDir . '/media/' . $asset);
    }
}
if (hasFullOverlayMedia('kamogawa_maruki')) {
    copyRequired($root . '/media/kamogawa_maruki-hero-02.mp4', $outputDir . '/media/kamogawa_maruki-hero-02.mp4');
}
if (hasYuigahamaForecastMedia()) {
    foreach (['yuigahama-forecast-hero.mp4', 'yuigahama-forecast-poster.jpg'] as $asset) {
        copyRequired($root . '/media/' . $asset, $outputDir . '/media/' . $asset);
    }
}
if (hasMarukiGuideMedia()) {
    foreach (['kamogawa_maruki-guide-hero-muted.mp4', 'kamogawa_maruki-guide-hero-02.mp4', 'kamogawa_maruki-guide-poster.jpg'] as $asset) {
        copyRequired($root . '/media/' . $asset, $outputDir . '/media/' . $asset);
    }
}
if (hasOnjukuGuideMedia()) {
    foreach (['onjuku-guide-hero.mp4', 'onjuku-guide-poster.jpg'] as $asset) {
        copyRequired($root . '/media/' . $asset, $outputDir . '/media/' . $asset);
    }
}
atomicWrite($outputDir . '/.nojekyll', '');
atomicWrite($outputDir . '/CNAME', "kanto.rss7.net\n");
atomicWrite(
    $outputDir . '/google10b52f5d3ce8d9fd.html',
    "google-site-verification: google10b52f5d3ce8d9fd.html\n"
);
atomicWrite(
    $outputDir . '/robots.txt',
    "User-agent: *\nAllow: /\nSitemap: https://kanto.rss7.net/sitemap.xml\n"
);
atomicWrite(
    $outputDir . '/.htaccess',
    "RewriteEngine On\n"
    . "RewriteCond %{HTTPS} !=on\n"
    . "RewriteRule ^ https://kanto.rss7.net%{REQUEST_URI} [R=301,L]\n"
    . "ErrorDocument 404 /404.html\n"
);
atomicWrite(
    $outputDir . '/404.html',
    '<!doctype html><html lang="ja"><head><meta charset="utf-8"><link rel="icon" type="image/svg+xml" sizes="any" href="/favicon.svg"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,follow"><title>ページが見つかりません｜関東サーファーKS</title><link rel="stylesheet" href="/styles.css"></head><body><main class="info-page"><p class="beta-label">KANTO SURFER KS</p><h1>ページが見つかりません</h1><p>指定されたページは見つかりませんでした。</p><p><a class="back-home" href="/">ホームへ戻る</a></p></main></body></html>'
);

$seenSlugs = [];
foreach ($spots as $index => $spot) {
    $id = (string)($spot['id'] ?? '');
    $slug = (string)($spot['slug'] ?? '');
    $name = (string)($spot['display_name'] ?? $id);
    if ($id === '') fail('Representative spot id is empty.');
    if ($slug === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
        fail('Invalid public slug for spot ' . $id . ': ' . $slug);
    }
    if (isset($seenSlugs[$slug])) fail('Duplicate public slug: ' . $slug);
    $seenSlugs[$slug] = true;

    $source = rtrim($publicDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $id . '.json';
    copyRequired($source, $outputDir . '/data/' . $id . '.json');
    $spots[$index]['id'] = $id;
    $spots[$index]['slug'] = $slug;
    $spots[$index]['display_name'] = $name;
}

$publicIndex = rtrim($publicDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'index.json';
if (is_file($publicIndex)) copyRequired($publicIndex, $outputDir . '/data/index.json');

// 10日間の波・風予報を表示するスポット。null は全スポット。
$dailySpotIds = null;
$showDailyFor = static fn(string $spotId): bool => $dailySpotIds === null || in_array($spotId, $dailySpotIds, true);

$defaultSpot = $spots[0];
atomicWrite(
    $outputDir . '/index.html',
    buildForecastPage($spots, $defaultSpot, '', 'data/', './', true, $dailySpotIds === null)
);

ensureDirectory($outputDir . '/spots');
foreach ($spots as $spot) {
    $spotDir = $outputDir . '/spots/' . $spot['slug'];
    ensureDirectory($spotDir);
    atomicWrite(
        $spotDir . '/index.html',
        buildForecastPage($spots, $spot, '../../', '../../data/', '../../', false, $showDailyFor((string)$spot['id']))
    );
}

require_once __DIR__ . '/line_page.php';
copyRequired($root . '/media/line-community.jpg', $outputDir . '/media/line-community.jpg');
$infoPages = require __DIR__ . '/info_pages.php';
$infoPages['line'] = lineCommunityPage($spots);
$infoPages['model'] = require __DIR__ . '/model_page.php';
foreach (modelMediaAssets() as $name => $sha) {
    $source = $root . '/media/' . $name;
    if (!is_file($source) || hash_file('sha256', $source) !== $sha) fail('Missing or incorrect model media: ' . $name);
    copyRequired($source, $outputDir . '/media/' . $name);
}

foreach ($infoPages as $slug => $page) {
    $dir = $outputDir . '/' . $slug;
    ensureDirectory($dir);
    atomicWrite(
        $dir . '/index.html',
        buildInfoPage($spots, $slug, $page['title'], $page['description'], $page['heading'], $page['body'], '../', false, $page['options'] ?? [])
    );
}

// A standalone acknowledgement is intentionally not in the public sitemap.
$thanksDir = $outputDir . '/contact/thanks';
ensureDirectory($thanksDir);
$thanksBody = require __DIR__ . '/thanks_page.php';
atomicWrite(
    $thanksDir . '/index.html',
    buildInfoPage(
        $spots,
        'contact/thanks',
        'お問い合わせありがとうございました。｜関東サーファーKS',
        '関東サーファーKSのお問い合わせ完了案内。',
        'THANK YOU',
        $thanksBody,
        '../../',
        true
    )
);

$taitoGuideMedia = taitoGuideOverlayMedia($root);
foreach ($taitoGuideMedia as $asset) copyRequired($root . '/media/' . $asset, $outputDir . '/media/' . $asset);

// Surf guides /guides/{slug}/ — one per representative spot, content in content/guides/{slug}.json.
$guidePages = buildGuidePages($spots, $root . '/content/guides');
ensureDirectory($outputDir . '/guides');
foreach ($guidePages as $slug => $page) {
    $dir = $outputDir . '/guides/' . $slug;
    ensureDirectory($dir);
    atomicWrite(
        $dir . '/index.html',
        ($slug === 'taito' && $taitoGuideMedia !== [] ? 'applyTaitoGuideOverlay' : static fn(string $html): string => $html)(
            buildInfoPage(
            $spots,
            'guides/' . $slug,
            $page['title'],
            $page['description'],
            $page['heading'],
            $page['body'],
            '../../',
            false,
            ['eyebrow' => 'KANTO SURFER KS / SURF GUIDE', 'lead_nav' => $page['lead_nav'], 'extra_head' => $page['extra_head']]
        )
        )
    );
}

// Local blog /blog/ — daily regional topics (docs/local-blog/README.md). Posts come from main
// and from the content branch checkout; a bad post is skipped and never stops the forecast deploy.
$localBlogConfig = localBlogConfig($root);
$localBlogDirs = array_values(array_filter(array_map('trim', explode(',', $options['local-blog-dirs'] ?? ($root . '/content/local-blog/posts')))));
$localBlogWarnings = [];
$localBlogPosts = localBlogLoad($localBlogDirs, $localBlogConfig, $options['local-blog-today'] ?? localBlogToday(), $localBlogWarnings);
foreach ($localBlogWarnings as $warning) fwrite(STDERR, '::warning title=local blog::' . str_replace(["\r", "\n"], ' ', $warning) . PHP_EOL);
// A post with a generated image shows it on its article, on every card and in the region blocks.
foreach ($localBlogPosts as $key => $post) {
    $heroImage = localBlogHeroImage($localBlogDirs, $post);
    if ($heroImage !== null) $localBlogPosts[$key]['_hero'] = $heroImage;
}
ensureDirectory($outputDir . '/blog');
$blogIndex = localBlogIndex($localBlogPosts, $localBlogConfig);
atomicWrite($outputDir . '/blog/index.html', buildInfoPage(
    $spots, 'blog', $blogIndex['title'], $blogIndex['description'], $blogIndex['heading'], $blogIndex['body'], '../', false,
    ['eyebrow' => 'KANTO SURFER KS / LOCAL BLOG', 'lead_nav' => $blogIndex['lead_nav'], 'extra_head' => $blogIndex['extra_head']]
));
foreach ($localBlogPosts as $post) {
    $heroImage = $post['_hero'] ?? null;
    $article = localBlogArticle($post, $localBlogPosts, $localBlogConfig, $heroImage);
    $dir = $outputDir . '/' . rtrim(localBlogUrlPath($post), '/');
    ensureDirectory($dir);
    if ($heroImage !== null && !copy($heroImage['file'], $dir . '/hero.webp')) fail('Unable to copy hero image for ' . $post['slug']);
    atomicWrite($dir . '/index.html', buildInfoPage(
        $spots, rtrim(localBlogUrlPath($post), '/'), $article['title'], $article['description'], $article['heading'], $article['body'], '../../', false,
        ['eyebrow' => 'KANTO SURFER KS / LOCAL BLOG', 'lead_nav' => $article['lead_nav'], 'extra_head' => $article['extra_head']]
    ));
}

// Region blog cards just before the footer of each spot (波情報) and guide page.
foreach ($spots as $spot) {
    $block = localBlogRegionBlock($localBlogPosts, $localBlogConfig, (string)$spot['slug']);
    foreach (['spots', 'guides'] as $section) {
        $file = $outputDir . '/' . $section . '/' . $spot['slug'] . '/index.html';
        if (!is_file($file)) continue;
        $html = file_get_contents($file);
        if ($html === false) fail('Unable to read ' . $file);
        // Raw write: the page already went through atomicWrite's head/footer additions once.
        $tmp = $file . '.tmp.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, localBlogInsertRegionBlock($html, $block), LOCK_EX) === false || !rename($tmp, $file)) fail('Unable to write ' . $file);
    }
}

if (!isset($options['without-web-app'])) {
    $appSource = $root . '/prototype/spot-forecast';
    copyRequired($appSource . '/kanto.webmanifest', $outputDir . '/kanto.webmanifest');
    ensureDirectory($outputDir . '/app-icons');
    foreach ([180, 192, 512] as $size) {
        $icon = '/app-icons/icon-' . $size . '.png';
        copyRequired($appSource . $icon, $outputDir . $icon);
    }
    ensureDirectory($outputDir . '/app');
    atomicWrite($outputDir . '/app/index.html', buildInfoPage(
        $spots, 'app', 'アプリとして追加｜関東サーファーKS',
        '関東サーファーKSをスマートフォンのホーム画面に追加する方法をご案内します。',
        'アプリとして追加', buildKantoAppHelp(), '../', true
    ));
}

$sitemapUrls = ['https://kanto.rss7.net/'];
foreach ($spots as $spot) {
    $sitemapUrls[] = 'https://kanto.rss7.net/spots/' . rawurlencode((string)$spot['slug']) . '/';
}
foreach (array_keys($infoPages) as $slug) {
    if ($slug === 'model') continue; // appended after the guides so existing URL order is unchanged
    $sitemapUrls[] = 'https://kanto.rss7.net/' . rawurlencode((string)$slug) . '/';
}
foreach (array_keys($guidePages) as $slug) {
    $sitemapUrls[] = 'https://kanto.rss7.net/guides/' . rawurlencode((string)$slug) . '/';
}
$sitemapUrls[] = 'https://kanto.rss7.net/model/';
$sitemapUrls[] = 'https://kanto.rss7.net/blog/';
foreach ($localBlogPosts as $post) $sitemapUrls[] = 'https://kanto.rss7.net/' . localBlogUrlPath($post);
$sitemap = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
foreach ($sitemapUrls as $url) {
    $sitemap .= '  <url><loc>' . htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc></url>\n";
}
$sitemap .= "</urlset>\n";
atomicWrite($outputDir . '/sitemap.xml', $sitemap);

$extraCss = "\nhtml,body{max-width:100%;overflow-x:hidden}.beta-intro{width:min(calc(100% - 36px),var(--max));margin:auto;padding:48px 0 10px}.beta-label,.current-spot{color:var(--wave);font:700 11px/1.5 \"Yu Gothic\",sans-serif;letter-spacing:.12em}.beta-intro h1{margin:8px 0 12px;font-size:clamp(34px,8vw,58px);font-weight:500}.beta-intro>p:not(.beta-label){margin:0;max-width:46rem;color:var(--muted);font:13px/1.9 \"Yu Gothic\",sans-serif}.spot-picker{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:24px}.spot-link{min-width:0;padding:12px 10px;border:1px solid var(--line);color:var(--text);text-decoration:none;background:rgba(5,29,40,.18)}.spot-link small,.spot-link strong{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.spot-link small{color:var(--muted);font:9px/1.5 \"Yu Gothic\",sans-serif}.spot-link strong{margin-top:3px;font-size:14px}.spot-link[aria-current]{border-color:var(--wave);background:var(--soft)}.current-spot{margin:0 0 12px}.current-spot strong{color:var(--text);font-size:15px;margin-left:8px}.permanent-pages{width:min(calc(100% - 36px),var(--max));margin:24px auto 0;padding:18px;border:1px solid var(--line);background:rgba(5,29,40,.18)}.permanent-pages h2{margin:0 0 10px;font-size:15px}.permanent-links{display:flex;flex-wrap:wrap;gap:8px}.permanent-links a,.trust-links a{color:var(--text);text-decoration:none;border-bottom:1px solid var(--line);padding:5px 0}.spot-context{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:18px}.spot-context div{padding:12px;border:1px solid var(--line)}.spot-context dt{color:var(--muted);font:10px/1.5 \"Yu Gothic\",sans-serif}.spot-context dd{margin:5px 0 0;font:13px/1.6 \"Yu Gothic\",sans-serif}.trust-links{display:flex;gap:16px;flex-wrap:wrap;margin-top:12px}.info-page{width:min(calc(100% - 36px),760px);margin:0 auto;padding:64px 0 72px}.info-page h1{margin:0 0 28px;font-size:clamp(32px,7vw,52px);font-weight:500}.info-page h2{margin:34px 0 10px;font-size:20px}.info-page p{color:var(--muted);font:14px/2 \"Yu Gothic\",sans-serif}.info-page .back-home{display:inline-block;margin-bottom:28px;color:var(--text);text-decoration:none;border-bottom:1px solid var(--line)}.youtube-link{display:inline-flex;align-items:center;gap:6px;color:var(--text);text-decoration:none;font:12px/1.4 \"Yu Gothic\",sans-serif}.youtube-link svg{width:22px;height:auto;fill:#ff0033;flex:none}.youtube-link .youtube-play{fill:#fff}.youtube-link:hover{opacity:.82}@media(max-width:720px){.spot-context{grid-template-columns:1fr}.spot-picker{grid-template-columns:1fr}.beta-intro,.permanent-pages,.forecast-section,.info-page{width:calc(100% - 16px);max-width:100%;min-width:0}.beta-intro{padding-top:34px}.beta-intro h1{font-size:clamp(30px,9vw,42px);line-height:1.22;overflow-wrap:anywhere}.beta-intro>p:not(.beta-label){font-size:12px;line-height:1.8;overflow-wrap:anywhere}.spot-link{width:100%;min-width:0}.youtube-link{font-size:11px}.youtube-link svg{width:20px}}\n";
if (file_put_contents($outputDir . '/styles.css', $extraCss, FILE_APPEND | LOCK_EX) === false) {
    fail('Unable to append Pages styles.');
}

fwrite(STDOUT, sprintf(
    "Built Pages beta: root + %d spot pages + %d trust pages + %d guide pages + %d blog posts in %s\n",
    count($spots), count($infoPages), count($guidePages), count($localBlogPosts), $outputDir
));

function buildForecastPage(
    array $spots,
    array $activeSpot,
    string $assetPrefix,
    string $dataBase,
    string $homeHref,
    bool $homePage,
    bool $showDaily = true
): string {
    $id = (string)$activeSpot['id'];
    $name = (string)$activeSpot['display_name'];
    $region = (string)($activeSpot['region'] ?? '');
    $spotNavLinks = buildSpotNavigationLinks($spots, $assetPrefix, $homePage ? null : $id);

    $title = $homePage
        ? '関東の波情報・波予報｜茨城・千葉・湘南｜関東サーファーKS'
        : $name . ' 波情報.予報.ライブカメラ.関東サーファーKS';
    $description = $homePage
        ? '茨城・千葉・湘南の主要サーフポイント9地点の波情報を毎日更新。今日・明日のモデル波予想ランキング、波高・周期・風向風速・参考潮位・10日間予報と外部ライブカメラ案内（周辺・会員制を含む）。'
        : $name . '（' . $region . '）の今日・明日の波情報、時間別・10日間の波予報。Open-Meteoのモデル波高・風向風速、参考潮位、外部ライブカメラ案内（周辺・会員制を含む）を掲載。';
    $heading = $homePage ? '茨城・千葉・湘南のサーフィン波情報・波予報' : $name . ($id === 'kugenuma' ? 'の波情報' : 'の波予報');
    $intro = $homePage
        ? '関東9地点の波サイズ参考予想と100字記事を掲載。波・風グラフと10日間予報は各スポットページからご覧ください。'
        : $name . '（' . $region . '）のモデル予報です。モデル波高は実際のブレイクサイズを直接示す値ではありません。';

    $context = '';
    if (!$homePage) {
        $context = '<dl class="spot-context">'
            . contextItem('海岸向き（基準）', (string)($activeSpot['coast_facing'] ?? '確認中'))
            . contextItem('反応しやすいうねり（基準）', (string)($activeSpot['effective_swell'] ?? '確認中'))
            . contextItem('オフショア目安', (string)($activeSpot['offshore'] ?? '確認中'))
            . '</dl>';
    }

    $kugenumaPilot = !$homePage && $id === 'kugenuma';
    $yuigahamaPilot = !$homePage && $id === 'yuigahama';
    $ibarakiPilot = !$homePage && in_array($id, ['oarai_onuki', 'kashima_hirai'], true);
    $chibaPilot = !$homePage && in_array($id, ['katakai', 'ichinomiya', 'taito', 'onjuku', 'kamogawa_maruki'], true);
    $spotPilot = $kugenumaPilot || $yuigahamaPilot || $ibarakiPilot || $chibaPilot;
    $pilotTop = ''; // Daily research v2 replaces the old fixed-date preview.
    $hero = $kugenumaPilot ? enhanceKugenumaVideoHero(buildKugenumaVideoHero()) :
        ($yuigahamaPilot ? buildYuigahamaHero() : ($ibarakiPilot ? buildIbarakiHero($activeSpot) : ($chibaPilot ? buildChibaHero($activeSpot) : '')));
    $pilotBottom = $kugenumaPilot ? buildKugenumaBottom($context) :
        ($yuigahamaPilot ? buildYuigahamaBottom($context) : ($ibarakiPilot ? buildIbarakiBottom($activeSpot, $context) : ($chibaPilot ? buildChibaBottom($activeSpot, $context) : '')));
    if ($spotPilot) $context = '';
    $compactAttrs = $spotPilot ? ' data-compact-test="1"' : '';
    // All nine spot pages use the shared graph after the Kugenuma pilot.
    $unifiedGraphs = $spotPilot;
    $unifiedMarkup = $unifiedGraphs ? file_get_contents(dirname(__DIR__) . '/prototype/spot-forecast/ks-graphs.html') : '';
    $unifiedAssets = $unifiedGraphs ? '<link rel="stylesheet" href="' . h($assetPrefix) . 'ks-graphs.css?v=' . substr(hash_file('sha256', dirname(__DIR__) . '/prototype/spot-forecast/ks-graphs.css'), 0, 12) . '"><script defer src="' . h($assetPrefix) . 'ks-graphs.js?v=' . substr(hash_file('sha256', dirname(__DIR__) . '/prototype/spot-forecast/ks-graphs.js'), 0, 12) . '"></script>' : '';
    $compactDays = $spotPilot ? '<nav class="compact-days" aria-label="日付切替"><button type="button" data-compact-day="0" class="is-active" aria-pressed="true">今日</button><button type="button" data-compact-day="1" aria-pressed="false">明日</button><button type="button" data-compact-day="2" aria-pressed="false">明後日</button></nav>' : '';
    $compactExtras = $spotPilot ? '<div class="compact-extras" data-compact-extras>
  <section class="compact-extra-panel compact-tide-rain-panel" aria-labelledby="kugenuma-tide-rain-title">
    <div class="compact-tide-rain-header">
      <h3 id="kugenuma-tide-rain-title" class="compact-tide-rain-title"><span>潮位</span><i class="tide-line-chip" aria-hidden="true"></i><span class="compact-title-divider">−</span><span>降水量</span><i class="rain-bar-chip" aria-hidden="true"></i></h3>
      <p class="compact-extra-meta" data-rain-info aria-live="polite">予報データ読み込み中</p>
    </div>
    <div class="compact-rain-scroll" data-rain-scroll tabindex="0" aria-label="潮位・降水量・降水確率の時間別グラフと表。左右にスクロールできます">
      <div data-rain-inner>
        <svg data-rain-chart role="img" aria-label="湘南港の潮位は水色の曲線、降水量は青色の棒。時間別天気をグラフ下の時刻の下に表示"></svg>
        <div class="compact-tide-rain-grid" data-tide-rain-grid></div>
      </div>
    </div>
    <p class="compact-tide-phase" data-tide-phase aria-live="polite">潮回り： —</p>
    <p class="compact-extrema" data-tide-info aria-live="polite">満潮・干潮データ読み込み中</p>
    <p class="compact-tide-note">潮位は<a href="https://www.data.jma.go.jp/kaiyou/db/tide/suisan/suisan.php?stn=D8" target="_blank" rel="noopener noreferrer">気象庁・湘南港の天文潮位</a>（潮位表基準面上）。鵠沼の実測値ではありません。降水量・確率はOpen-Meteoのモデル予報。二つの量は別の目盛りです。過去の潮位線も推算値です。潮回りは旧暦換算による目安で、気象庁の公表値ではありません。</p>
  </section>
</div>' : '';
    if ($yuigahamaPilot) {
        $compactExtras = str_replace(
            ['kugenuma-tide-rain-title', '鵠沼の実測値ではありません'],
            ['yuigahama-tide-rain-title', '由比ヶ浜の実測値ではありません'],
            $compactExtras
        );
    }
    if ($ibarakiPilot || $chibaPilot) {
        $station = $ibarakiPilot
            ? ($id === 'oarai_onuki' ? ['D3', '大洗'] : ['D2', '鹿島'])
            : ($id === 'katakai' ? ['CS', '銚子漁港'] : ['ZF', '勝浦']);
        $compactExtras = str_replace(
            ['kugenuma-tide-rain-title', 'stn=D8', '湘南港', '鵠沼の実測値ではありません'],
            [$id . '-tide-rain-title', 'stn=' . $station[0], $station[1], $name . 'の実測値ではありません'],
            $compactExtras
        );
    }
    $trustPrefix = $assetPrefix;
    $appVersion = substr(hash_file('sha256', dirname(__DIR__) . '/prototype/spot-forecast/app.js'), 0, 12);
    $styleVersion = substr(hash_file('sha256', dirname(__DIR__) . '/prototype/spot-forecast/styles.css'), 0, 12);
    $canonicalPath = $homePage ? '' : 'spots/' . rawurlencode((string)$activeSpot['slug']) . '/';
    $canonicalUrl = 'https://kanto.rss7.net/' . $canonicalPath;

    $pageHtml = '<!doctype html>
<html lang="ja">
<head>
  <meta charset="utf-8"><link rel="icon" type="image/svg+xml" sizes="any" href="/favicon.svg">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="theme-color" content="#082331">
  <meta name="robots" content="index,follow">
  <meta name="description" content="' . h($description) . '">
  <link rel="canonical" href="' . h($canonicalUrl) . '">
  <title>' . h($title) . '</title>
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="関東サーファーKS">
  <meta property="og:title" content="' . h($title) . '">
  <meta property="og:description" content="' . h($description) . '">
  <meta property="og:url" content="' . h($canonicalUrl) . '">
  <meta property="og:locale" content="ja_JP">
  <link rel="stylesheet" href="' . h($assetPrefix) . 'styles.css?v=' . h($styleVersion) . '">
  ' . $unifiedAssets . '
  <script defer src="' . h($assetPrefix) . 'app.js?v=' . h($appVersion) . '"></script>
  ' . menuGuideBadgeStyles() . '
  ' . ($homePage ? '' : '<style id="ks-guide-entry-neon">' . file_get_contents(dirname(__DIR__) . '/prototype/spot-forecast/guide-entry.css') . '</style>') . '
  ' . ($homePage ? '' : spotLineFloatStyles()) . '
</head>
<body' . ($spotPilot ? ' class="kugenuma-landing' . ($yuigahamaPilot ? ' yuigahama-landing' : ($ibarakiPilot ? ' ibaraki-landing' : ($chibaPilot ? ' chiba-landing' : ''))) . '"' : '') . '>
  <header class="site-header">
    <a class="brand" href="' . h($homeHref) . '" aria-label="関東サーファーKS ホーム"><span class="brand-mark">KS</span><span class="brand-copy">Kanto Surf</span></a>
    ' . buildKantoSnsLinks() . '
    ' . buildHeaderMenu(buildSpotNavigationLinks($spots, $assetPrefix, $homePage ? null : $id, true), $assetPrefix) . '
  </header>
  <main>
    ' . $hero . '
    ' . ($spotPilot ? '' : '<section class="beta-intro" id="spots">
      <p class="beta-label">KANTO SURFER KS / SURF FORECAST</p>
      <h1>' . h($heading) . '</h1>
      <p>' . h($intro) . '</p>
      ' . $context . '
    </section>') . '
    ' . $pilotTop . '
    ' . ($homePage ? '' : buildRegionalLineOpenchat($id, $region)) . '
    <section class="forecast-section" aria-labelledby="forecast-title">
      <p class="current-spot">SPOT <strong data-spot-name>' . h($name) . '</strong></p>
      <div class="section-title"><span class="section-number">' . ($spotPilot ? '03' : '04') . '</span><span class="section-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 18 18" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" data-ks-heading-icon="forecast"><path d="M2 7c2.3 0 2.3-2 4.7-2s2.3 2 4.6 2 2.4-2 4.7-2M2 12c2.3 0 2.3-2 4.7-2s2.3 2 4.6 2 2.4-2 4.7-2"/></svg></span><h2 id="forecast-title">波・風</h2></div>
      <div class="forecast-shell" data-forecast' . $compactAttrs . ' data-data-base="' . h($dataBase) . '" data-default-spot="' . h($id) . '">
        <div class="forecast-panel" id="panel-forecast" aria-labelledby="forecast-title">' . $unifiedMarkup . ($unifiedGraphs ? '<div class="ksg-legacy" hidden>' : '') . $compactDays . '
          <div class="forecast-legend" aria-label="グラフ凡例"><span><i class="legend-wave"></i><span data-wave-label>モデル波高(m)</span></span><span><i class="legend-wind"></i>風(m/s)</span><span class="data-state" data-state>読み込み中</span></div>
          <div class="chart-wrap" aria-label="モデル波高と風速の推移"><div class="chart-scroll" data-chart-scroll><div class="chart-inner" data-chart-inner><svg class="forecast-chart" viewBox="0 0 800 240" preserveAspectRatio="none" data-chart aria-hidden="true"></svg></div></div><p class="chart-empty" data-chart-empty>予報データ未接続</p></div>
          <div class="scroll-hint" aria-hidden="true">← 横にスワイプ →</div>
          <div class="forecast-scroll" tabindex="0" aria-label="予報表。左右にスクロールできます" data-scroll><div class="forecast-grid" data-grid></div></div>
          ' . $compactExtras . ($unifiedGraphs ? '</div>' : '') . '
          <aside class="verified-observation" data-observation hidden aria-live="polite"></aside>
        </div>
      </div>
      <p class="forecast-note" id="forecast-note" data-forecast-note' . ($unifiedGraphs ? ' hidden' : '') . '>Open-Meteoの海洋モデル波高です。実際のブレイクサイズを直接示す値ではありません。</p>
    </section>
    ' . ($showDaily ? buildDailySection($name, $spotPilot ? '04' : '05') : '')
      . ($kugenumaPilot ? buildKugenumaWindy() : ($yuigahamaPilot ? buildYuigahamaWindy() : ($ibarakiPilot ? buildIbarakiWindy($activeSpot) : ($chibaPilot ? buildChibaWindy($activeSpot) : ''))))
      . ($kugenumaPilot ? buildKugenumaAccessMap() : ($yuigahamaPilot ? buildYuigahamaAccessMap() : ($ibarakiPilot ? buildIbarakiAccessMap($activeSpot) : ($chibaPilot ? buildChibaAccessMap($activeSpot) : ''))))
      . $pilotBottom
      . ($homePage ? '' : buildSpotGuideLink($activeSpot, $assetPrefix)) . '
  </main>
  <footer class="site-footer"><span>KS / KANTO SURFER</span><span>MODEL FORECAST</span><a class="youtube-link" href="https://www.youtube.com/channel/UCsGqnLPpcWnAB740uqkglzg" target="_blank" rel="noopener noreferrer" aria-label="関東サーファー YouTube"><svg viewBox="0 0 28 20" aria-hidden="true"><path d="M27.4 3.1A3.5 3.5 0 0 0 25 0.6C22.8 0 14 0 14 0S5.2 0 3 0.6A3.5 3.5 0 0 0 0.6 3.1C0 5.3 0 10 0 10s0 4.7 0.6 6.9A3.5 3.5 0 0 0 3 19.4c2.2 0.6 11 0.6 11 0.6s8.8 0 11-0.6a3.5 3.5 0 0 0 2.4-2.5C28 14.7 28 10 28 10s0-4.7-0.6-6.9Z"/><path class="youtube-play" d="m11.2 14.3 7.3-4.3-7.3-4.3v8.6Z"/></svg><span>YouTube</span></a>' . buildKantoSnsLinks(true) . '<nav class="footer-spot-nav" aria-label="サーフスポット個別ページ"><strong>サーフスポット</strong><div class="footer-spot-grid">' . $spotNavLinks . '</div></nav>' . buildSurfFooterLinks() . buildTrustFooterLinks($trustPrefix) . '</footer>
  ' . ($homePage ? '' : buildSpotLineFloat()) . '
</body>
</html>
';
    if ($homePage) {
        // The home page is for nine-spot rankings, never the default Kugenuma graph or daily table.
        // The nine individual spot pages retain their full forecast charts and ten-day tables.
        $begin = strpos($pageHtml, '<section class="forecast-section" aria-labelledby="forecast-title">');
        $end = $begin === false ? false : strpos($pageHtml, '</main>', $begin);
        if ($begin === false || $end === false) {
            throw new RuntimeException('Home forecast removal anchor not found');
        }
        $legacy = substr($pageHtml, $begin, $end - $begin);
        if (!str_contains($legacy, 'id="daily-forecast"') || !str_contains($legacy, 'data-forecast')) {
            throw new RuntimeException('Unexpected home forecast layout; refusing unsafe removal');
        }
        $pageHtml = substr($pageHtml, 0, $begin) . buildHomeRegionalArticle() . substr($pageHtml, $end);
        $pageHtml = restoreHomeOverlay($pageHtml);
        // Spot map directly under the hero; the rankings are inserted later, before KS-HOME-REGION.
        $region = '<!-- KS-HOME-REGION:START -->';
        if (substr_count($pageHtml, $region) !== 1) throw new RuntimeException('Home surf map anchor not found');
        $pageHtml = str_replace($region, buildSurfMap($spots) . $region, $pageHtml);
    }
    return $pageHtml;
}

// Spot forecast pages only. Keep the shared recruitment page as the sole destination.
function spotLineFloatStyles(): string
{
    return <<<'HTML'
<style id="ks-line-float-style">
.ks-line-float{position:fixed;right:calc(12px + env(safe-area-inset-right,0px));bottom:calc(12px + env(safe-area-inset-bottom,0px));z-index:20;width:56px;height:56px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;border:1px solid #69af23;border-radius:12px;background:#8bdd43;color:#15340a;text-decoration:none;box-shadow:0 4px 14px rgba(0,0,0,.35);font:700 10px/1.1 "Yu Gothic",sans-serif}
.ks-line-float svg{display:block;width:30px;height:30px;flex:none;background:#166534;border-radius:8px}
.ks-line-float:hover,.ks-line-float:focus-visible{background:#9be956;color:#15340a}
.ks-line-float:focus-visible{outline:2px solid #fff;outline-offset:3px}
body:has(.menu-button[aria-expanded="true"],.ks-share-toggle[aria-expanded="true"])>.ks-line-float{display:none}
body:has(>.ks-line-float)>.site-footer{padding-bottom:calc(88px + env(safe-area-inset-bottom,0px))}
@media print{.ks-line-float{display:none}}
</style>
HTML;
}

function buildSpotLineFloat(): string
{
    return <<<'HTML'
<a class="ks-line-float" href="/line/" aria-label="関東のサーフィン仲間募集（LINE）">
  <svg viewBox="0 0 32 32" aria-hidden="true" focusable="false"><path fill="#fff" d="M16 4C8.8 4 3 8.7 3 14.5c0 5.2 4.5 9.5 10.6 10.4.8.2 1.2.6 1 1.2l-.4 2c-.2.7.2 1.1 1 .7 1.2-.5 8.2-4.5 11.3-8.1 1.7-1.8 2.5-4 2.5-6.2C29 8.7 23.2 4 16 4Z"/><text x="16" y="17.7" fill="#087b39" font-family="Arial,sans-serif" font-size="7.8" font-weight="900" text-anchor="middle">LINE</text></svg>
  <span>仲間募集</span>
</a>
HTML;
}


// Reconcile the previously published homepage Hero without replacing the ranking, menu or footer.
function restoreHomeOverlay(string $html): string
{
    $pattern = '~<section class="beta-intro" id="spots">.*?</section>~s';
    if (preg_match_all($pattern, $html) !== 1 || substr_count($html, '<body>') !== 1 || substr_count($html, '</head>') !== 1) {
        throw new RuntimeException('Unexpected homepage overlay integration anchors');
    }
    $hero = <<<'HTML'
<section class="beta-intro ko-full-hero" id="spots" data-media="./media/ko-home-02.mp4 ./media/ko-home-03.mp4 ./media/ko-home-01.mp4">
      <div class="ko-hero-videos" aria-hidden="true"><video muted playsinline preload="none" tabindex="-1" disablepictureinpicture></video><video muted playsinline preload="none" tabindex="-1" disablepictureinpicture></video></div>
      <div class="ko-hero-content">
      <p class="beta-label">KANTO SURFER KS / SURF FORECAST</p>
      <h1>茨城・千葉・湘南のサーフィン波情報・波予報</h1>
      <p>Open-Meteoの海洋モデルを使った波予報です。各スポットの個別予報はページ下部のリンクからご覧ください。</p>

          <a class="ko-hero-cta" href="#ks-model-ranking">今日の波予報を見る ↓</a>
      </div>
      <div class="ko-hero-controls"><small>イメージ映像（ライブではありません）</small><button class="ko-hero-toggle" type="button" hidden>背景動画を停止</button></div>
    </section>
HTML;
    $html = preg_replace_callback($pattern, static fn() => $hero, $html, 1);
    $html = str_replace('<body>', '<body class="ko-overlay-home">', $html);
    return str_replace('</head>', '<link rel="stylesheet" href="/media/ko-home-overlay-v1.css"><script defer src="/media/ko-home-overlay-v1.js"></script>' . "\n</head>", $html);
}

function regionalLineUrl(string $region): string
{
    $invite = match ($region) {
        '千葉北' => 'CRtRYl1MCwODuL0EvCGmwo2QOQoOl_JesSfZLQ',
        '千葉南' => 'opn-JZttmCrSU_MvBRZiG4Ufdk7XJs4hzWmyKw',
        '湘南' => 'bVzRGR_zTjeAWidcpzeBUeCsmJ-I2MGb1SrQ_Q',
        '茨城' => 'hptwSJx9a7hOVYlrPAUbRyRtBuweUiETloEUtg',
    };
    return 'https://line.me/ti/g2/' . $invite . '?utm_source=invitation&utm_medium=link_copy&utm_campaign=default';
}

function buildRegionalLineOpenchat(string $id, string $region): string
{
    $areas = [
        '千葉北' => ['chiba-north', ['katakai', 'ichinomiya', 'taito']],
        '千葉南' => ['chiba-south', ['onjuku', 'kamogawa_maruki']],
        '湘南' => ['shonan', ['kugenuma', 'yuigahama']],
    ];
    if (!isset($areas[$region]) || !in_array($id, $areas[$region][1], true)) return '';
    $area = $areas[$region][0];
    $url = h(regionalLineUrl($region));
    return <<<HTML
    <div class="ks-{$area}-line-wrap">
      <style>
        .ks-{$area}-line-wrap{box-sizing:border-box;width:min(calc(100% - 36px),var(--max,1120px));margin:12px auto;display:flex;justify-content:center}
        .ks-{$area}-line-wrap .ks-{$area}-line{box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;gap:9px;max-width:100%;min-height:44px;padding:7px 13px;border:1px solid #32c76a;border-radius:8px;background:#087b39;color:#fff;text-decoration:none;font:700 13px/1.45 "Yu Gothic",sans-serif}
        .ks-{$area}-line svg{width:27px;height:27px;flex:none}
        .ks-{$area}-line:hover,.ks-{$area}-line:focus-visible{background:#09672f;color:#fff}
        .ks-{$area}-line:focus-visible{outline:2px solid #fff;outline-offset:3px}
      </style>
      <a class="ks-{$area}-line" href="{$url}" target="_blank" rel="noopener noreferrer" aria-label="{$region}エリア LINEオープンチャットに参加（外部リンク）">
        <svg viewBox="0 0 32 32" aria-hidden="true" focusable="false"><path fill="#fff" d="M16 4C8.8 4 3 8.7 3 14.5c0 5.2 4.5 9.5 10.6 10.4.8.2 1.2.6 1 1.2l-.4 2c-.2.7.2 1.1 1 .7 1.2-.5 8.2-4.5 11.3-8.1 1.7-1.8 2.5-4 2.5-6.2C29 8.7 23.2 4 16 4Z"/><text x="16" y="17.7" fill="#087b39" font-family="Arial,sans-serif" font-size="7.8" font-weight="900" text-anchor="middle">LINE</text></svg>
        <span>{$region}エリア LINEオープンチャット</span><span aria-hidden="true">→</span>
      </a>
    </div>
HTML;
}

/**
 * Only explicitly approved, source-backed articles are displayed.
 * Scheduled drafts under test-only/ are deliberately excluded.
 */
function buildHomeRegionalArticle(): string
{
    return <<<'HTML'
<!-- KS-HOME-REGION:START --><section class="beta-intro" id="ks-home-region" aria-labelledby="ks-home-region-title">
<h2 id="ks-home-region-title">関東サーファーのための無料波情報ポータル</h2>
<p>関東サーファーKSは、茨城・千葉北・千葉南・神奈川（湘南）の主要サーフポイント9地点をカバーする無料波情報サイトです。今日・明日の波予想ランキング、波高・周期・風向・風速・参考潮位・10日間予報を掲載。サーフィンのポイント選びや週末のサーフトリップに活用できます。</p>
<h3>主要カバーポイント</h3>
<p><strong>茨城：</strong><a href="/spots/oarai-onuki/">大洗・大貫</a>、<a href="/spots/kashima-hirai/">鹿嶋・平井</a>。東寄りのうねりと風向を比較したいエリアです。</p>
<p><strong>千葉北：</strong><a href="/spots/katakai/">片貝</a>、<a href="/spots/ichinomiya/">一宮</a>、<a href="/spots/taito/">太東</a>。九十九里周辺の波と風の条件を比較できます。</p>
<p><strong>千葉南：</strong><a href="/spots/onjuku/">御宿</a>、<a href="/spots/kamogawa-maruki/">鴨川・マルキ</a>。海岸の向きやうねりの違いを確認できます。</p>
<p><strong>神奈川・湘南：</strong><a href="/spots/kugenuma/">鵠沼</a>、<a href="/spots/yuigahama/">由比ヶ浜</a>。南寄りのうねりや風向を比較できます。</p>
<p>予報は海洋・気象モデルに基づく参考情報です。実際の波のサイズや流れは現地で確認し、警報・注意報にもご注意ください。</p>
</section><!-- KS-HOME-REGION:END -->
HTML;
}

function buildApprovedKugenumaArticle(string $root): string
{
    $path = $root . '/content/approved/kugenuma.json';
    if (!is_file($path)) return '';
    $article = readJson($path);
    if (!in_array(($article['status'] ?? ''), ['approved', 'preview'], true)) return '';
    $date = (string)($article['date'] ?? '');
    $title = trim((string)($article['title'] ?? ''));
    $paragraphs = $article['paragraphs'] ?? [];
    $sources = $article['sources'] ?? [];
    if (!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/', $date)
        || !is_array($paragraphs) || count($paragraphs) < 2 || count($paragraphs) > 6
        || !is_array($sources) || count($sources) < 2 || strlen($title) < 12) {
        fail('Invalid approved Kugenuma article');
    }
    $body = '';
    foreach ($paragraphs as $paragraph) {
        if (!is_string($paragraph) || strlen(trim($paragraph)) < 20 || strlen($paragraph) > 1500) fail('Invalid article paragraph');
        $body .= '<p>' . h($paragraph) . '</p>';
    }
    $links = '';
    foreach ($sources as $source) {
        if (!is_array($source) || !isset($source['name'], $source['url'])
            || !is_string($source['name']) || !is_string($source['url'])
            || !preg_match('~^https://[^\\s]+$~', $source['url'])) fail('Invalid article source');
        $links .= '<li><a href="' . h($source['url']) . '" target="_blank" rel="noopener noreferrer">' . h($source['name']) . '</a></li>';
    }
    return '<section class="forecast-section" aria-labelledby="ks-article-title">'
        . '<div class="section-title"><h2 id="ks-article-title">KS 波情報レポート</h2></div>'
        . '<article class="forecast-panel ks-gpt-article" style="padding:1rem">'
        . '<p class="forecast-note">対象日：' . h($date) . (($article['status'] ?? '') === 'preview' ? '｜【試験公開・未検証】予報内容の確認用です。波サイズ・現地状況は未確認。' : '｜公開前確認済み') . '</p>'
        . '<h3>' . h($title) . '</h3>' . $body
        . '<details><summary>情報源</summary><ul>' . $links . '</ul></details>'
        . '<p class="forecast-note">現地の波・流れ・注意報を確認してから入水してください。</p>'
        . '</article></section>';
}

/** 鵠沼限定の無音背景動画。グラフ・10日予報・他地点には影響させない。 */
function buildKugenumaVideoHero(): string
{
    return '<section class="kugenuma-video-hero" id="spots" aria-label="鵠沼の波情報">
      <style>
        /* Kugenuma only: transparent navigation layered above the first-screen video. */
        .kugenuma-landing .site-header{position:fixed;inset:0 0 auto;z-index:80;width:100%;height:88px;padding:0 22px;background:transparent;border:0;box-shadow:none;transition:background-color .22s ease,box-shadow .22s ease,border-color .22s ease}
        .kugenuma-landing.is-scrolled .site-header{background:rgba(6,30,42,.96);border-bottom:1px solid rgba(172,207,222,.22);box-shadow:0 5px 22px rgba(0,0,0,.22);-webkit-backdrop-filter:blur(12px);backdrop-filter:blur(12px)}
        .kugenuma-landing.is-scrolled .site-header .menu-button{background:rgba(5,29,40,.68)}
        .kugenuma-landing .site-header .brand{color:#fff;text-shadow:0 2px 18px rgba(0,0,0,.72)}
        .kugenuma-landing .site-header .menu-button{color:#fff;background:rgba(4,20,29,.10);border:1px solid rgba(255,255,255,.52);box-shadow:0 1px 15px rgba(0,0,0,.12)}
        .kugenuma-landing .site-header .menu-button[aria-expanded="true"]{background:rgba(4,20,29,.65)}
        .kugenuma-landing .site-header .site-menu{background:#082331}
        .kugenuma-video-hero{position:relative;isolation:isolate;display:flex;align-items:flex-start;justify-content:center;box-sizing:border-box;width:100%;min-height:100svh;padding:clamp(118px,17svh,170px) 20px 32px;overflow:hidden;background:linear-gradient(145deg,#061a29,#176075 60%,#082331);color:#fff}
        .kugenuma-video-hero video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center;z-index:-2}
        .kugenuma-video-hero:before{content:"";position:absolute;inset:0;background:linear-gradient(180deg,rgba(2,14,23,.64),rgba(2,14,23,.38) 50%,rgba(2,14,23,.65));z-index:-1}
        .kugenuma-video-hero__content{width:min(100%,760px);text-align:left;text-shadow:0 2px 20px rgba(0,0,0,.72)}
        .kugenuma-video-hero__title{margin:0 0 clamp(30px,7svh,76px);color:#fff;text-align:center;font-size:clamp(32px,6.5vw,64px);font-weight:600;line-height:1.3;letter-spacing:.07em}
        .kugenuma-video-hero__eyebrow{margin:0 0 12px;color:#ff8b7e;font:700 clamp(11px,2.3vw,14px)/1.5 "Yu Gothic",sans-serif;letter-spacing:.11em}
        .kugenuma-video-hero__lead{margin:0;color:rgba(255,255,255,.93);font:400 clamp(13px,2.5vw,17px)/1.85 "Yu Gothic",sans-serif}
        .kugenuma-video-hero__advice{display:flex;align-items:baseline;gap:10px;margin:clamp(22px,5svh,45px) 0 0}
        .kugenuma-video-hero__advice .section-number{color:#ff8b7e;font-size:clamp(24px,5vw,36px)}
        .kugenuma-video-hero__advice h2{margin:0;color:#fff;font-size:clamp(25px,5.8vw,42px);font-weight:600;line-height:1.35}
        .kugenuma-video-hero__advice-details{margin-top:12px;max-width:650px}
        .kugenuma-video-hero__advice-details h3{margin:0 0 8px;color:#fff;font-size:clamp(19px,4vw,26px);font-weight:600;line-height:1.35}
        .kugenuma-video-hero__advice-details p{margin:0;color:rgba(255,255,255,.95);font:400 clamp(12px,2.7vw,15px)/1.65 "Yu Gothic",sans-serif}
        .kugenuma-video-hero__advice-details .forecast-note{margin-top:10px;color:rgba(225,240,245,.8);font-size:11px;line-height:1.65}
        .kugenuma-video-hero .forecast-section{width:100%;min-width:0;margin:clamp(26px,5svh,52px) 0 0;padding:0}
        .kugenuma-video-hero .section-title{gap:10px;padding:0 0 6px;border:0}
        .kugenuma-video-hero .section-title .section-number{color:#ff8b7e;font-size:clamp(24px,5vw,36px)}
        .kugenuma-video-hero .section-title h2{margin:0;color:#fff;font-size:clamp(25px,5.8vw,42px);font-weight:600;line-height:1.35}
        .kugenuma-video-hero .forecast-panel{padding:0!important;border:0;background:none}
        .kugenuma-video-hero .forecast-panel p{margin:6px 0;color:#fff;font:400 clamp(12px,2.7vw,15px)/1.55 "Yu Gothic",sans-serif}
        .kugenuma-video-hero .forecast-panel a{color:#fff;text-decoration:underline;text-underline-offset:3px}
        .kugenuma-video-hero .forecast-panel a:focus-visible{outline:2px solid #fff;outline-offset:3px}
        .kugenuma-video-hero .forecast-panel .forecast-note{margin:2px 0 8px;color:rgba(225,240,245,.82);font-size:11px;line-height:1.45}
        @media(max-width:520px){
          .kugenuma-landing .site-header{height:76px;padding:0 16px}
          .kugenuma-video-hero{padding:110px 16px 24px}
          .kugenuma-video-hero__advice{margin-top:18px}
          .kugenuma-video-hero__advice-details{margin-top:8px}
          .kugenuma-video-hero__title{font-size:clamp(32px,8vw,46px);margin-bottom:clamp(24px,5svh,48px)}
        }
        @media(prefers-reduced-motion:reduce){.kugenuma-video-hero video{display:none}}
      </style>
      <video autoplay muted loop playsinline preload="metadata" aria-hidden="true" disablepictureinpicture>
        <source src="../../media/kugenuma-hero-muted.mp4" type="video/mp4">
      </video>
      <div class="kugenuma-video-hero__content">
        <h1 class="kugenuma-video-hero__title">鵠沼の波情報</h1>
        <p class="kugenuma-video-hero__eyebrow">KANTO SURFER KS / SURF FORECAST</p>
        <p class="kugenuma-video-hero__lead">鵠沼（湘南）のモデル予報です。モデル波高は実際のブレイクサイズを直接示す値ではありません。</p>
        <div class="kugenuma-video-hero__advice"><span class="section-number" aria-hidden="true">01</span><h2 id="advice-title">今日のアドバイス</h2></div>
        <div class="kugenuma-video-hero__advice-details" aria-labelledby="advice-title"><h3>今日の狙い方</h3><p data-kugenuma-advice aria-live="polite">最新の予報データを確認中です。</p><p class="forecast-note">モデル予報による目安です。入水の可否は現地の波・流れ・注意報等を確認して判断してください。</p></div>
        ' . buildKugenumaTop() . '
      </div>
    </section>
    <script>
      (function(){
        var updateHeader = function(){document.body.classList.toggle("is-scrolled", window.scrollY > 36);};
        window.addEventListener("scroll", updateHeader, {passive:true});
        window.addEventListener("pageshow", updateHeader);
        updateHeader();
      })();
    </script>';
}
/** 鵠沼限定の個別ページ試作。既存グラフとデータ処理は変更しない。 */
/** 鵠沼のみ：APIキー不要のGoogleマップ表示。外部配信が失敗する場合は経路案内リンクへ誘導。 */
/** 鵠沼のみ：04の下にWindy公式マップ（初期表示は風、波に切替可）を追加。 */
/** Kugenuma-only playback enhancement; other spots reuse the unmodified template. */
function enhanceKugenumaVideoHero(string $html): string
{
    $html = str_replace(
        ['<video autoplay muted loop playsinline preload="metadata"', '<source src="../../media/kugenuma-hero-muted.mp4"', '</style>', '<div class="kugenuma-video-hero__advice">'],
        ['<video poster="../../media/kugenuma-hero-poster.jpg" muted loop playsinline preload="none"', '<source data-src="../../media/kugenuma-hero-muted.mp4"', '
        .kugenuma-video-hero{background:#082331 url("../../media/kugenuma-hero-poster.jpg") center/cover no-repeat}
        .ks-kugenuma-motion{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin:10px 0 0;color:#fff;font-size:12px}
        .ks-kugenuma-motion button{min-height:44px;padding:6px 12px;border:1px solid #fff;border-radius:4px;background:#102d3a;color:#fff;font:inherit;cursor:pointer}
        .ks-kugenuma-motion button:focus-visible{outline:2px solid #fff;outline-offset:3px}
        </style>', '<div class="ks-kugenuma-motion"><span>背景はイメージ映像（ライブではありません）</span><button type="button" hidden>背景動画を再生</button></div><div class="kugenuma-video-hero__advice">'],
        $html
    );
    return $html . <<<'HTML'
<script>(function(){
  const hero=document.querySelector(".kugenuma-video-hero"), video=hero&&hero.querySelector("video"), button=hero&&hero.querySelector(".ks-kugenuma-motion button");
  if(!video||!button)return;
  const source=video.querySelector("source[data-src]"), reduced=matchMedia("(prefers-reduced-motion: reduce)");
  let manual=false;
  function sync(){button.textContent=video.paused?"背景動画を再生":"背景動画を停止";}
  function play(){
    if(reduced.matches)return;
    if(source&&source.dataset.src){source.src=source.dataset.src;delete source.dataset.src;video.load();}
    video.defaultPlaybackRate=0.5;video.playbackRate=0.5;
    video.play().catch(sync);
  }
  function preference(){button.hidden=reduced.matches;if(reduced.matches)video.pause();sync();}
  button.addEventListener("click",()=>{manual=true;if(video.paused)play();else video.pause();});
  video.addEventListener("play",sync);video.addEventListener("pause",sync);
  video.addEventListener("error",sync);reduced.addEventListener("change",preference);
  preference();
  function schedule(){const start=()=>{if(!manual&&!reduced.matches&&!(navigator.connection&&navigator.connection.saveData))play();};if("requestIdleCallback" in window)requestIdleCallback(start,{timeout:1500});else setTimeout(start,300);}
  if(document.readyState==="complete")schedule();else window.addEventListener("load",schedule,{once:true});
})();</script>
HTML;
}

function buildKugenumaWindy(): string
{
    return '<!-- KUGENUMA_WINDY_START -->
    <section class="forecast-section kugenuma-windy" id="kugenuma-windy" aria-labelledby="kugenuma-windy-title" data-windy-active="wind">
      <style>
        .kugenuma-windy{scroll-margin-top:92px}
        .kugenuma-windy__switch{display:flex;gap:8px;margin:12px 0 14px}
        .kugenuma-windy__switch button{flex:1;min-height:42px;border:1px solid rgba(162,205,225,.6);border-radius:8px;background:#0c3043;color:#f3f8fc;font-size:15px;font-weight:700;cursor:pointer}
        .kugenuma-windy__switch button[aria-pressed="true"]{background:#21677d;border-color:#a8ddeb;color:#fff}
        .kugenuma-windy__switch button:focus-visible{outline:2px solid #fff;outline-offset:2px}
        .kugenuma-windy__frame{overflow:hidden;border:1px solid rgba(156,206,226,.28);border-radius:10px;background:#1a3546}
        .kugenuma-windy__frame iframe{display:block;width:100%;height:clamp(340px,102vw,480px);border:0}
        .kugenuma-windy__note{margin:10px 0 0;font-size:12px;line-height:1.7;color:#b7ceda}
      </style>
      <div class="section-title"><h2 id="kugenuma-windy-title">Windy｜波・風マップ</h2></div>
      <p class="forecast-note">鵠沼周辺の波とうねり・風向風速を地図で確認できます。</p>
      <div class="kugenuma-windy__switch" role="group" aria-label="Windyマップの表示切替">
        <button type="button" data-windy-layer="waves" aria-pressed="false">波</button>
        <button type="button" data-windy-layer="wind" aria-pressed="true">風</button>
      </div>
      <div class="kugenuma-windy__frame">
        <iframe data-windy-frame title="Windy 鵠沼周辺の風予報" src="https://embed.windy.com/embed2.html?lat=35.3148611&amp;lon=139.4708889&amp;detailLat=35.3148611&amp;detailLon=139.4708889&amp;zoom=9&amp;level=surface&amp;overlay=wind&amp;product=ecmwf&amp;menu=true&amp;message=false&amp;marker=true&amp;calendar=now&amp;pressure=false&amp;type=map&amp;location=coordinates&amp;detail=false&amp;metricWind=m%2Fs&amp;metricTemp=%C2%B0C&amp;radarRange=-1" width="650" height="450" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
      </div>
      <p class="kugenuma-windy__note">Windy提供の予報です。上のOpen-Meteoグラフとはモデル・更新時刻が異なる場合があります。表示されない場合は <a href="https://www.windy.com/?wind,35.315,139.471,9" target="_blank" rel="noopener noreferrer">Windy公式サイトで見る</a>。</p>
    </section>
    <script>
      (function(){
        var root=document.getElementById("kugenuma-windy");
        if(!root)return;
        var frame=root.querySelector("[data-windy-frame]");
        var buttons=root.querySelectorAll("[data-windy-layer]");
        for(var i=0;i<buttons.length;i++){
          buttons[i].addEventListener("click",function(){
            var layer=this.getAttribute("data-windy-layer");
            if(root.getAttribute("data-windy-active")===layer)return;
            var url=new URL(frame.src);
            url.searchParams.set("overlay",layer);
            url.searchParams.set("product",layer==="waves"?"ecmwfWaves":"ecmwf");
            frame.src=url.toString();
            frame.title="Windy 鵠沼周辺の"+(layer==="waves"?"波":"風")+"予報";
            root.setAttribute("data-windy-active",layer);
            for(var j=0;j<buttons.length;j++){
              buttons[j].setAttribute("aria-pressed",buttons[j].getAttribute("data-windy-layer")===layer?"true":"false");
            }
          });
        }
      })();
    </script>
    <!-- KUGENUMA_WINDY_END -->';
}

function buildKugenumaAccessMap(): string
{
    return '<!-- KUGENUMA_GOOGLE_MAP_START -->
    <section class="forecast-section kugenuma-access-map" id="kugenuma-access-map" aria-labelledby="kugenuma-access-map-title" style="margin-top:0;padding-top:24px;scroll-margin-top:92px">
      <style>
        .kugenuma-access-map__card{margin-top:16px;overflow:hidden;border:1px solid rgba(162,205,225,.36);border-radius:14px;background:#0b2a3b}
        .kugenuma-access-map__details{padding:16px}
        .kugenuma-access-map__destination{margin:0 0 4px;color:#fff;font:700 16px/1.5 "Yu Gothic",sans-serif}
        .kugenuma-access-map__note{margin:6px 0 0;color:#b7ceda;font:400 12px/1.55 "Yu Gothic",sans-serif}
        .kugenuma-access-map__link{display:flex;align-items:center;justify-content:center;box-sizing:border-box;width:100%;min-height:52px;margin:14px 0 0;padding:12px 16px;border:1px solid rgba(255,255,255,.8);border-radius:8px;background:rgba(4,24,36,.92);color:#fff;font:700 clamp(14px,3vw,17px)/1.4 "Yu Gothic",sans-serif;text-decoration:none;text-align:center}
        .kugenuma-access-map__link:hover,.kugenuma-access-map__link:focus-visible{background:rgba(9,48,67,.96);outline:2px solid #fff;outline-offset:2px}
        .kugenuma-access-map__map{width:100%;overflow:hidden;background:#dbe4e8}
        .kugenuma-access-map__map iframe{display:block;width:100%;height:clamp(320px,85vw,440px);border:0}
        @media(max-width:520px){.kugenuma-access-map__details{padding:14px}.kugenuma-access-map__destination{font-size:15px}}
      </style>
      <div class="section-title"><h2 id="kugenuma-access-map-title">鵠沼海岸 Googleマップ</h2></div>
      <div class="kugenuma-access-map__card">
        <div class="kugenuma-access-map__details">
          <p class="kugenuma-access-map__destination">📍 湘南海岸公園サーフビレッジ（海岸側）</p>
          <p class="kugenuma-access-map__note">鵠沼海岸へのアクセス・周辺地図</p>
          <a class="kugenuma-access-map__link" href="https://www.google.com/maps/dir/?api=1&amp;destination=%E7%9C%8C%E7%AB%8B%E6%B9%98%E5%8D%97%E6%B5%B7%E5%B2%B8%E5%85%AC%E5%9C%92%20%E3%82%B5%E3%83%BC%E3%83%95%E3%83%93%E3%83%AC%E3%83%83%E3%82%B8%20%E7%A5%9E%E5%A5%88%E5%B7%9D%E7%9C%8C%E8%97%A4%E6%B2%A2%E5%B8%82%E9%B5%A0%E6%B2%BC%E6%B5%B7%E5%B2%B81-17-3" target="_blank" rel="noopener noreferrer" aria-label="Googleマップで鵠沼海岸への経路案内を開く">鵠沼海岸へ行く（Googleマップ）</a>
        </div>
        <div class="kugenuma-access-map__map">
          <iframe title="鵠沼海岸・県立湘南海岸公園サーフビレッジのGoogleマップ" src="https://www.google.com/maps?q=%E7%9C%8C%E7%AB%8B%E6%B9%98%E5%8D%97%E6%B5%B7%E5%B2%B8%E5%85%AC%E5%9C%92%20%E3%82%B5%E3%83%BC%E3%83%95%E3%83%93%E3%83%AC%E3%83%83%E3%82%B8%20%E7%A5%9E%E5%A5%88%E5%B7%9D%E7%9C%8C%E8%97%A4%E6%B2%A2%E5%B8%82%E9%B5%A0%E6%B2%BC%E6%B5%B7%E5%B2%B81-17-3&amp;z=15&amp;output=embed" width="600" height="400" loading="eager" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
        </div>
      </div>
      <p class="kugenuma-access-map__note">地図は外部配信のため、表示まで数秒かかる場合があります。表示されないときは上の経路案内ボタンをご利用ください。</p>
    </section>
    <!-- KUGENUMA_GOOGLE_MAP_END -->';
}

function buildKugenumaTop(): string
{
    return '<section class="forecast-section" aria-labelledby="camera-title">
      <div class="section-title"><span class="section-number">02</span><h2 id="camera-title">ライブカメラ</h2></div>
      <div class="forecast-panel" style="padding:1rem"><p><a href="https://www.pref.kanagawa.jp/docs/f4i/tsunami/p613103.html" target="_blank" rel="noopener noreferrer">神奈川県公式・藤沢海岸カメラ →</a></p><p class="forecast-note">一覧から藤沢海岸を選択してください。</p><p><a href="https://livecombs.com/kanagawaken/fujisawa-shi/kugenuma-beach/" target="_blank" rel="noopener noreferrer">なみある？・鵠沼ライブ映像（外部ページ）→</a></p><p class="forecast-note">外部配信です。配信休止や映像の遅延がある場合があります。</p></div>
    </section>';
}

function buildKugenumaBottom(string $context): string
{
    return '<section class="forecast-section" aria-labelledby="spot-info-title">
      <div class="section-title"><span class="section-number">05</span><h2 id="spot-info-title">スポット情報</h2></div>
      <div class="forecast-panel" style="padding:1rem"><p>神奈川県藤沢市・湘南の砂地のビーチブレイク。引地川河口周辺などでサーフィンが行われます。</p>' . $context . '<p>比較的穏やかな日には初心者にも親しまれますが、混雑、離岸流、海水浴期間の規制には注意してください。</p></div>
    </section>
    <section class="forecast-section" aria-labelledby="wide-wave-title">
      <div class="section-title"><span class="section-number">06</span><h2 id="wide-wave-title">広域波高マップ</h2></div>
      <div class="forecast-panel" style="padding:1rem"><p>日本周辺の波高分布を確認できます。</p><a href="https://www.imocwx.com/cwm/cwm_jp.gif" target="_blank" rel="noopener noreferrer" aria-label="広域波高マップを拡大"><img src="https://www.imocwx.com/cwm/cwm_jp.gif" alt="日本周辺の広域波高マップ" loading="lazy" style="width:100%;height:auto;display:block"></a><p class="forecast-note">画像をタップして拡大できます。表示できない場合は<a href="https://www.imocwx.com/cwm.php?Area=0" target="_blank" rel="noopener noreferrer">配信元の波高マップを開く →</a></p><p class="forecast-note">出典：国際気象海洋株式会社。<a href="https://www.data.jma.go.jp/waveinf/tile/jp/index.html" target="_blank" rel="noopener noreferrer">気象庁の波浪実況・予想図も確認する →</a></p></div>
    </section>';
}


/** Stage-one rollout: reuse the proven Kugenuma structure without copying its spot-specific sources. */
function buildYuigahamaHero(): string
{
    $markup = buildKugenumaVideoHero();
    $camera = buildKugenumaTop();
    if (substr_count($markup, $camera) !== 1) fail('Yuigahama camera template mismatch');
    $markup = str_replace($camera, buildYuigahamaCamera(), $markup);
    $markup = applySpotFullOverlay($markup, 'yuigahama');
    if (hasFullOverlayMedia('yuigahama')) {
        $markup = deferYuigahamaVideo($markup, false);
        if (hasYuigahamaForecastMedia()) {
            $markup = str_replace(['yuigahama-hero-muted.mp4', 'yuigahama-hero-poster.jpg'], ['yuigahama-forecast-hero.mp4', 'yuigahama-forecast-poster.jpg'], $markup);
        }
    }
    $markup = str_replace('鵠沼', '由比ヶ浜', $markup);
    $markup = str_replace('data-kugenuma-advice', 'data-spot-advice', $markup);
    return $markup;
}

function hasMarukiGuideMedia(): bool
{
    $media = dirname(__DIR__) . '/media/';
    $files = ['kamogawa_maruki-guide-hero-muted.mp4', 'kamogawa_maruki-guide-hero-02.mp4', 'kamogawa_maruki-guide-poster.jpg'];
    $count = count(array_filter($files, static fn($name) => is_file($media . $name)));
    if ($count !== 0 && $count !== count($files)) fail('Incomplete Maruki guide-only media');
    return $count === count($files);
}

function hasOnjukuGuideMedia(): bool
{
    $media = dirname(__DIR__) . '/media/';
    $video = is_file($media . 'onjuku-guide-hero.mp4');
    $poster = is_file($media . 'onjuku-guide-poster.jpg');
    if ($video !== $poster) fail('Incomplete Onjuku guide-only media');
    return $video && $poster;
}

function hasYuigahamaForecastMedia(): bool
{
    $media = dirname(__DIR__) . '/media/';
    $video = is_file($media . 'yuigahama-forecast-hero.mp4');
    $poster = is_file($media . 'yuigahama-forecast-poster.jpg');
    if ($video !== $poster) fail('Incomplete Yuigahama forecast-only media');
    return $video && $poster;
}

function deferYuigahamaVideo(string $html, bool $guide, string $spot = 'yuigahama'): string
{
    $html = str_replace([' autoplay muted', 'preload="metadata"', '<source src="../../media/' . $spot . '-hero-muted.mp4"'], [' muted', 'preload="none"', '<source data-src="../../media/' . $spot . '-hero-muted.mp4"'], $html);
    $loader = <<<'JS'
var source=video.querySelector("source[data-src]"), userInteracted=false, queued=false;
function playDeferred(){
  if(source&&source.dataset.src){source.src=source.dataset.src;delete source.dataset.src;video.load();}
  video.defaultPlaybackRate=0.5;video.playbackRate=0.5;
  return video.play();
}
function queueVideo(){
  if(queued)return;queued=true;
  function schedule(){
    function start(){queued=false;if(!userInteracted&&!window.matchMedia("(prefers-reduced-motion: reduce)").matches&&!(navigator.connection&&navigator.connection.saveData)){playDeferred().catch(sync);}}
    if("requestIdleCallback" in window)window.requestIdleCallback(start,{timeout:1500});else window.setTimeout(start,300);
  }
  if(document.readyState==="complete")schedule();else window.addEventListener("load",schedule,{once:true});
}
JS;
    $html = str_replace('video.playbackRate=0.5;', 'video.playbackRate=0.5;' . "\n" . $loader, $html);
    if ($guide) {
        $html = str_replace('else if(!manualPause){video.play().catch(sync);}', 'else if(!manualPause){queueVideo();}', $html);
        $html = str_replace('manualPause=!video.paused;if(manualPause)video.pause();else video.play().catch(sync);', 'userInteracted=true;manualPause=!video.paused;if(manualPause)video.pause();else playDeferred().catch(sync);', $html);
    } else {
        $html = str_replace('if(video.paused){video.play().catch(sync);}else{video.pause();}', 'userInteracted=true;if(video.paused){playDeferred().catch(sync);}else{video.pause();}', $html);
        $html = str_replace('        preference();', '        preference();queueVideo();', $html);
    }
    return $html;
}

function buildYuigahamaCamera(): string
{
    return '<section class="forecast-section" aria-labelledby="camera-title">
      <div class="section-title"><span class="section-number">02</span><h2 id="camera-title">ライブカメラ</h2></div>
      <div class="forecast-panel" style="padding:1rem">
        <p><a href="https://www.surfers-ocean.com/%E3%82%B5%E3%83%BC%E3%83%95%E3%82%A3%E3%83%B3%E6%B3%A2%E6%83%85%E5%A0%B1/%E6%B9%98%E5%8D%97/" target="_blank" rel="noopener noreferrer">由比ヶ浜周辺の公開カメラ一覧（外部） →</a></p>
        <p class="forecast-note">配信状況は提供元で確認してください。映像停止・遅延や過去画像の可能性があります。</p>
      </div>
    </section>';
}

function buildYuigahamaWindy(): string
{
    $html = buildKugenumaWindy();
    $html = str_replace(
        ['KUGENUMA_WINDY', 'kugenuma-windy', '鵠沼', '35.3148611', '139.4708889', '35.315,139.471'],
        ['YUIGAHAMA_WINDY', 'yuigahama-windy', '由比ヶ浜', '35.3094444', '139.5377778', '35.309,139.538'],
        $html
    );
    return $html;
}

function buildYuigahamaAccessMap(): string
{
    $html = buildKugenumaAccessMap();
    $html = str_replace(
        ['KUGENUMA_GOOGLE_MAP', 'kugenuma-access-map', 'kugenuma-map-frame',
         '湘南海岸公園サーフビレッジ（海岸側）', '県立湘南海岸公園サーフビレッジ', '鵠沼'],
        ['YUIGAHAMA_GOOGLE_MAP', 'yuigahama-access-map', 'yuigahama-map-frame',
         '由比ヶ浜海岸（鎌倉市）', '由比ヶ浜海岸', '由比ヶ浜'],
        $html
    );
    // Use the independent near-shore public spot coordinates, never Kugenuma's access address.
    $coord = rawurlencode('35.3094444,139.5377778');
    // Directions lead to a verified public access-side landmark, not an offshore model grid.
    // 由比ガ浜地区（鎌倉海浜公園）: 鎌倉市由比ガ浜4-7-1.
    $accessDestination = rawurlencode('神奈川県鎌倉市由比ガ浜4-7-1 鎌倉海浜公園 由比ガ浜地区');
    $html = preg_replace(
        '~href="https://www.google.com/maps/dir/\?api=1&amp;destination=[^"]+"~',
        'href="https://www.google.com/maps/dir/?api=1&amp;destination=' . $accessDestination . '"',
        $html, 1, $hrefCount
    );
    $html = preg_replace(
        '~src="https://www.google.com/maps\?q=[^"]+"~',
        'src="https://www.google.com/maps?q=' . $coord . '&amp;z=15&amp;output=embed"',
        $html, 1, $frameCount
    );
    if ($hrefCount !== 1 || $frameCount !== 1) fail('Yuigahama map link replacement mismatch');
    $html = str_replace('由比ヶ浜海岸へのアクセス・周辺地図', '鎌倉海浜公園（由比ガ浜地区）への経路案内・海岸周辺地図', $html);
    return $html;
}

function buildYuigahamaBottom(string $context): string
{
    $html = buildKugenumaBottom($context);
    return str_replace(
        ['神奈川県藤沢市・湘南の砂地のビーチブレイク。引地川河口周辺などでサーフィンが行われます。',
         '比較的穏やかな日には初心者にも親しまれますが、混雑、離岸流、海水浴期間の規制には注意してください。'],
        ['神奈川県鎌倉市・由比ヶ浜海岸。砂浜のビーチで、季節によって海水浴区域や利用ルールが変わります。',
         '夏季は遊泳とサーフィンの区分・利用ルールを現地で確認してください。混雑や離岸流、海況の変化にも注意してください。'],
        $html
    );
}



/** Stage two: Ibaraki spots reuse Kugenuma's proven layout but never its images or locations. */
function buildIbarakiHero(array $spot): string
{
    $name = (string)$spot['display_name'];
    $region = (string)$spot['region'];
    $html = buildKugenumaVideoHero();
    $camera = buildKugenumaTop();
    if (substr_count($html, $camera) !== 1) fail('Ibaraki hero camera replacement mismatch');
    $html = str_replace($camera, buildIbarakiCamera($spot), $html);
    $overlaySpot = (string)$spot['id'];
    if ($overlaySpot === 'oarai_onuki' && hasFullOverlayMedia($overlaySpot)) {
        $html = applySpotFullOverlay($html, $overlaySpot);
        $html = deferYuigahamaVideo($html, false, $overlaySpot);
    } else {
        $html = preg_replace('~<video autoplay muted loop playsinline.*?</video>~s', '', $html, 1, $count);
        if ($count !== 1) fail('Ibaraki hero must not reuse Kugenuma video');
    }
    $html = str_replace('鵠沼（湘南）', h($name . '（' . $region . '）'), $html);
    $html = str_replace('鵠沼', h($name), $html);
    $html = str_replace('data-kugenuma-advice', 'data-spot-advice', $html);
    return $html;
}

function buildIbarakiCamera(array $spot): string
{
    if ((string)$spot['id'] === 'oarai_onuki') {
        $url = 'https://www.oarai-info.jp/livecamera/';
        $label = '大洗観光協会公式・大洗サンビーチライブカメラ';
        $note = '大洗サンビーチの映像です。大貫つるかめ下そのものの映像とは限りません。';
    } else {
        $url = 'https://www.bcm-surfpatrol.com/livecam/';
        $label = 'BCM・鹿嶋平井ライブカメラ案内';
        $note = '外部配信です。映像の視聴に会員登録や利用条件が必要な場合があります。';
    }
    return '<section class="forecast-section" aria-labelledby="camera-title">
      <div class="section-title"><span class="section-number">02</span><h2 id="camera-title">ライブカメラ</h2></div>
      <div class="forecast-panel" style="padding:1rem">
        <p><a href="' . h($url) . '" target="_blank" rel="noopener noreferrer">' . h($label) . ' →</a></p>
        <p class="forecast-note">' . h($note) . ' 配信状況と時刻は提供元で確認してください。</p>
      </div>
    </section>';
}

function buildIbarakiWindy(array $spot): string
{
    $id = (string)$spot['id'];
    $name = (string)$spot['display_name'];
    $lat = (string)$spot['latitude'];
    $lon = (string)$spot['longitude'];
    $html = buildKugenumaWindy();
    return str_replace(
        ['KUGENUMA_WINDY', 'kugenuma-windy', '鵠沼', '35.3148611', '139.4708889', '35.315,139.471'],
        ['IBARAKI_WINDY', $id . '-windy', h($name), $lat, $lon, sprintf('%.3f,%.3f', (float)$lat, (float)$lon)],
        $html
    );
}

function buildIbarakiAccessMap(array $spot): string
{
    $id = (string)$spot['id'];
    $name = (string)$spot['display_name'];
    $oarai = $id === 'oarai_onuki';
    // These destinations are verified public beach facilities; the displayed pin is the surf coast.
    $access = $oarai
        ? '茨城県東茨城郡大洗町港中央 大洗サンビーチ駐車場'
        : '茨城県鹿嶋市平井 平井海水浴場駐車場';
    $mapLabel = $oarai ? '大洗サンビーチ（大洗町港中央）' : '平井海岸（鹿嶋市平井）';
    // The model input for Kashima is offshore; the Google pin should be on Hirai bathing beach.
    // Beach locator independently cross-checked against MapFan (2026-11-26).
    $beachPosition = $oarai
        ? ((string)$spot['latitude'] . ',' . (string)$spot['longitude'])
        : '35.9704513,140.6734121';
    $coords = rawurlencode($beachPosition);
    $html = buildKugenumaAccessMap();
    $html = str_replace(
        ['KUGENUMA_GOOGLE_MAP', 'kugenuma-access-map', '湘南海岸公園サーフビレッジ（海岸側）',
          '県立湘南海岸公園サーフビレッジ', '鵠沼'],
        ['IBARAKI_GOOGLE_MAP', $id . '-access-map', h($mapLabel),
          h($mapLabel), h($name)],
        $html
    );
    $html = preg_replace(
        '~href="https://www.google.com/maps/dir/\?api=1&amp;destination=[^"]+"~',
        'href="https://www.google.com/maps/dir/?api=1&amp;destination=' . rawurlencode($access) . '"',
        $html, 1, $linkCount
    );
    $html = preg_replace(
        '~src="https://www.google.com/maps\?q=[^"]+"~',
        'src="https://www.google.com/maps?q=' . $coords . '&amp;z=15&amp;output=embed"',
        $html, 1, $mapCount
    );
    if ($linkCount !== 1 || $mapCount !== 1) fail('Ibaraki access map replacement mismatch');
    $html = str_replace($name . '海岸 Googleマップ', $name . ' Googleマップ', $html);
    $parking = $oarai ? '大洗サンビーチ駐車場' : '平井海水浴場駐車場';
    $html = str_replace($name . '海岸へのアクセス・周辺地図',
        '海岸周辺地図と' . $parking . 'への経路案内（地図のピンと経路目的地は別地点です）', $html);
    $html = str_replace($name . '海岸へ行く（Googleマップ）',
        $parking . 'へ行く（Googleマップ）', $html);
    $html = str_replace('Googleマップで' . $name . '海岸への経路案内を開く',
        'Googleマップで' . $parking . 'への経路案内を開く', $html);
    return $html;
}

function buildIbarakiBottom(array $spot, string $context): string
{
    $isOarai = (string)$spot['id'] === 'oarai_onuki';
    $intro = $isOarai
        ? '茨城県大洗町の大貫エリア。南東向きの砂浜で、大洗サンビーチ付近にサーフポイントがあります。'
        : '茨城県鹿嶋市の平井海岸。広い砂浜が続き、北東側からのうねりに反応します。';
    $caution = $isOarai
        ? '南うねりが強まる場合、堤防付近などで強い流れが発生することがあります。現地の危険区域・利用規則を確認してください。'
        : '海水浴場の開設期間は遊泳区域やサーフィンの規制を現地で確認してください。離岸流や混雑にも注意してください。';
    $html = buildKugenumaBottom($context);
    return str_replace(
        ['神奈川県藤沢市・湘南の砂地のビーチブレイク。引地川河口周辺などでサーフィンが行われます。',
         '比較的穏やかな日には初心者にも親しまれますが、混雑、離岸流、海水浴期間の規制には注意してください。'],
        [h($intro), h($caution)],
        $html
    );
}


/**
 * Final five Chiba surf breaks. Maps and routes are distinct from Open-Meteo grid coordinates.
 * Camera links are external-provider directories: never imply free, current or spot-exact feeds.
 */
function chibaPageMeta(string $id): array
{
    $lookup = [
        'katakai' => [
            'station' => '銚子漁港',
            'camera' => 'https://www.bcm-surfpatrol.com/livecam/',
            'camera_label' => 'BCM・片貝漁港周辺カメラ一覧',
            'map_query' => '千葉県九十九里町 片貝新堤 サーフポイント',
            'map_coords' => '35.52766,140.45285',
            'parking' => '片貝新堤付近の駐車場',
            'destination' => '千葉県山武郡九十九里町片貝 片貝新堤 駐車場',
            'intro' => '千葉県九十九里町の片貝新堤周辺。堤防沿いのポイントで潮位や風向によって波質が変わります。',
            'caution' => '漁港・堤防周辺では立入禁止区域や強い流れに注意し、指定の駐車場とローカルルールを確認してください。',
        ],
        'ichinomiya' => [
            'station' => '勝浦',
            'camera' => 'https://www.bcm-surfpatrol.com/livecam/',
            'camera_label' => 'BCM・一宮北側カメラ一覧',
            'map_query' => '千葉県長生郡一宮町 一宮海岸 サーフィン',
            'map_coords' => '35.3780667,140.3912389',
            'parking' => '一宮海岸駐車場',
            'destination' => '千葉県長生郡一宮町 一宮海岸駐車場',
            'intro' => '千葉県一宮町の一宮海岸。外房のオープンなビーチブレイクで、東向きのうねりを受けます。',
            'caution' => '海水浴場の季節的な区分と駐車場の規制、混雑時の安全な入水動線を確認してください。',
        ],
        'taito' => [
            'station' => '勝浦',
            'camera' => 'https://www.bcm-surfpatrol.com/livecam/',
            'camera_label' => 'BCM・太東堤防横カメラ一覧',
            'map_query' => '千葉県いすみ市岬町中原 太東海水浴場',
            'map_coords' => '35.3296278,140.3992972',
            'parking' => '太東海水浴場駐車場',
            'destination' => '千葉県いすみ市岬町中原 太東海水浴場駐車場',
            'intro' => '千葉県いすみ市の太東海水浴場。堤防周辺を含め多くのサーファーに利用される海岸です。',
            'caution' => '海水浴場開設中は遊泳区域の規制があり、周辺道路にも一方通行などの臨時規制が設定される場合があります。',
        ],
        'onjuku' => [
            'station' => '勝浦',
            'camera' => 'https://www.bcm-surfpatrol.com/livecam/',
            'camera_label' => 'BCM・御宿岩和田周辺カメラ一覧',
            'map_query' => '千葉県夷隅郡御宿町 御宿中央海岸',
            'map_coords' => '35.183358,140.356983',
            'parking' => '御宿中央海岸町営駐車場',
            'destination' => '千葉県夷隅郡御宿町浜2163-112 御宿中央海岸駐車場',
            'intro' => '千葉県御宿町の御宿中央海岸。白い砂浜が続くビーチで、砂の地形と潮位によって波質が変わります。',
            'caution' => '夏季の遊泳区域・町営駐車場の料金や利用時間・離岸流に注意してください。',
        ],
        'kamogawa_maruki' => [
            'station' => '勝浦',
            'camera' => 'https://www.bcm-surfpatrol.com/livecam/',
            'camera_label' => 'BCM・鴨川マルキ周辺カメラ一覧',
            'map_query' => 'マルキポイント・県営坂下海岸駐車場（アクセス地点）',
            'map_coords' => '35.121203,140.131652',
            'parking' => '県営坂下海岸駐車場（無料・130台）',
            'destination' => '県営坂下海岸駐車場 千葉県鴨川市東町994-20',
            'intro' => '千葉県鴨川市東町のマルキ。東条海岸沿いのサーフポイントで、季節とうねりによって波の形が変化します。',
            'caution' => '海岸周辺の駐車・通行ルールに注意し、混雑、離岸流、潮位変化を確認してください。',
        ],
    ];
    if (!isset($lookup[$id])) fail('Unknown Chiba spot: ' . $id);
    return $lookup[$id];
}

function hasFullOverlayMedia(string $id): bool
{
    if (!in_array($id, ['taito', 'katakai', 'yuigahama', 'onjuku', 'ichinomiya', 'oarai_onuki', 'kamogawa_maruki'], true)) return false;
    $media = dirname(__DIR__) . '/media/';
    return is_file($media . $id . '-hero-muted.mp4') && is_file($media . $id . '-hero-poster.jpg')
        && ($id !== 'kamogawa_maruki' || is_file($media . $id . '-hero-02.mp4'));
}

function buildChibaHero(array $spot): string
{
    $name = (string)$spot['display_name'];
    $html = buildKugenumaVideoHero();
    $camera = buildKugenumaTop();
    if (substr_count($html, $camera) !== 1) fail('Chiba hero camera mismatch');
    $meta = chibaPageMeta((string)$spot['id']);
    $cameraHtml = '<section class="forecast-section" aria-labelledby="camera-title">
      <div class="section-title"><span class="section-number">02</span><h2 id="camera-title">ライブカメラ</h2></div>
      <div class="forecast-panel" style="padding:1rem">
        <p><a href="' . h($meta['camera']) . '" target="_blank" rel="noopener noreferrer">' . h($meta['camera_label']) . ' →</a></p>
        <p class="forecast-note">映像は外部配信です。実際に対象ポイントを映しているか、配信時刻・会員条件・配信休止は提供元で確認してください。</p>
      </div>
    </section>';
    $html = str_replace($camera, $cameraHtml, $html);
    $overlaySpot = (string)$spot['id'];
    $html = applySpotFullOverlay($html, $overlaySpot);
    if (in_array($overlaySpot, ['onjuku', 'ichinomiya', 'kamogawa_maruki'], true) && hasFullOverlayMedia($overlaySpot)) {
        $html = deferYuigahamaVideo($html, false, $overlaySpot);
    }
    if ($overlaySpot === 'kamogawa_maruki' && hasFullOverlayMedia($overlaySpot)) {
        // Each clip plays through before switching; never loop a single clip.
        $html = str_replace('muted loop playsinline', 'muted playsinline', $html);
        $playlist = <<<'JS'
var marukiClips=["../../media/kamogawa_maruki-hero-muted.mp4","../../media/kamogawa_maruki-hero-02.mp4"], marukiIndex=0;
video.addEventListener("ended",function(){
  if(motion.matches)return;
  marukiIndex=(marukiIndex+1)%marukiClips.length;
  source.src=marukiClips[marukiIndex];
  video.load();
  video.defaultPlaybackRate=0.5;video.playbackRate=0.5;
  video.play().catch(sync);
});
JS;
        $html = str_replace('preference();queueVideo();', $playlist . "\n        preference();queueVideo();", $html);
    }
    if ($overlaySpot === 'ichinomiya' && hasFullOverlayMedia($overlaySpot)) {
        $html = str_replace('</style>', <<<'CSS'
        /* Portrait: moderate pullback with a continuous cinematic hero, not letterboxing. */
        @media(max-width:767px) and (orientation:portrait){
          .kugenuma-video-hero:after{height:82svh;background-position:76% center;background-size:cover;mask-image:linear-gradient(to bottom,#000 0%,#000 80%,transparent 100%)}
          .kugenuma-video-hero video{inset:0 0 auto;width:100%;height:82svh;object-fit:cover;object-position:76% center;mask-image:linear-gradient(to bottom,#000 0%,#000 80%,transparent 100%)}
          .kugenuma-video-hero:before{background:linear-gradient(180deg,rgba(2,14,23,.30),rgba(2,14,23,.24) 42%,rgba(2,14,23,.62) 80%,#082331)}
        }
        </style>
CSS
        , $html);
    }
    $html = str_replace('鵠沼（湘南）', h($name . '（' . $spot['region'] . '）'), $html);
    $html = str_replace('鵠沼', h($name), $html);
    return str_replace('data-kugenuma-advice', 'data-spot-advice', $html);
}

function applySpotFullOverlay(string $html, string $overlaySpot): string
{
    if (hasFullOverlayMedia($overlaySpot)) {
        $html = str_replace(
            ['kugenuma-hero-muted.mp4', '<video autoplay muted loop playsinline', '</style>', '<p class="kugenuma-video-hero__eyebrow">'],
            ['taito-hero-muted.mp4', '<video poster="../../media/taito-hero-poster.jpg" autoplay muted loop playsinline', '
        .kugenuma-video-hero{padding:0 16px 32px;background:#082331}
        .kugenuma-video-hero:after{content:"";position:absolute;inset:0 0 auto;height:100svh;background:url("../../media/taito-hero-poster.jpg") 56% center/cover no-repeat;z-index:-3}
        .kugenuma-video-hero:before{height:100svh;bottom:auto;background:linear-gradient(180deg,rgba(2,14,23,.45),rgba(2,14,23,.25) 42%,rgba(2,14,23,.7))}
        .kugenuma-video-hero video{height:100svh;object-position:56% center}
        .taito-opening{min-height:100svh;padding:112px 0 28px;display:flex;flex-direction:column;justify-content:center;align-items:center;text-align:center;gap:16px;position:relative}
        .taito-opening .kugenuma-video-hero__title{font-size:clamp(40px,8vw,76px);margin:0;line-height:1.18;letter-spacing:.08em}
        .taito-opening .kugenuma-video-hero__eyebrow{order:-1;margin:0;color:#fff;letter-spacing:.18em;font-size:12px}
        .taito-opening .kugenuma-video-hero__lead{max-width:32em;margin:0;font-size:clamp(13px,2.7vw,16px);line-height:1.65}
        .taito-opening .taito-motion-controls{order:2;justify-content:center;margin:8px 0 0}
        .taito-opening .taito-opening-scroll{order:3;display:inline-flex;align-items:center;justify-content:center;gap:12px;min-height:48px;padding:12px 24px;border:1px solid rgba(255,255,255,.8);border-radius:3px;color:#fff;background:rgba(4,20,29,.62);text-decoration:none;font:600 14px/1.4 "Yu Gothic",sans-serif}
        .taito-opening-scroll:focus-visible{outline:2px solid #fff;outline-offset:4px}
        #advice-title{scroll-margin-top:110px}
        body:has(.taito-opening) .site-header .site-menu:not([hidden]){position:fixed;inset:0;width:100%;max-width:none;height:100dvh;max-height:none;padding:100px clamp(24px,8vw,120px) 32px;border:0;border-radius:0;box-shadow:none;overflow-y:auto;overscroll-behavior:contain;background:#082331;z-index:1}
        body:has(.taito-opening) .site-header .menu-button{position:relative;z-index:2}
        body:has(.taito-opening) .site-header:has(.menu-button[aria-expanded="true"]) .brand{position:relative;z-index:2;pointer-events:none}
        body:has(.taito-opening) .site-menu a{font-size:clamp(16px,2.2vw,24px);min-height:44px;padding:12px 8px}
        body:has(.taito-opening) .menu-spot-group{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 14px}
        body:has(.taito-opening) .menu-group-label{grid-column:1/-1}
        @media(min-width:760px){body:has(.taito-opening) .menu-spot-group{grid-template-columns:repeat(3,minmax(0,1fr))}}
        @media(max-width:520px){.taito-opening{padding:88px 0 24px;gap:14px}.taito-opening .kugenuma-video-hero__title{font-size:clamp(36px,9.5vw,48px)}}
        @media(prefers-reduced-motion:no-preference){.taito-opening .kugenuma-video-hero__title,.taito-opening .kugenuma-video-hero__eyebrow,.taito-opening .kugenuma-video-hero__lead{animation:taito-enter .8s cubic-bezier(.22,1,.36,1) both}.taito-opening .kugenuma-video-hero__lead{animation-delay:.12s}@keyframes taito-enter{from{opacity:.2;transform:translateY(14px)}to{opacity:1;transform:none}}}
        .taito-motion-controls{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 12px;margin:0 0 16px;color:#fff;font-size:12px;text-shadow:0 1px 5px #000}
        .taito-motion-toggle{min-height:44px;padding:8px 12px;color:#fff;background:#102d3a;border:1px solid rgba(255,255,255,.7);border-radius:4px;font:inherit;font-size:12px;cursor:pointer}
        .taito-motion-toggle[hidden]{display:none}
        .taito-motion-toggle:focus-visible{outline:2px solid #fff;outline-offset:3px}
        @media(prefers-reduced-motion:reduce){.taito-motion-toggle{display:none}}
      </style>', '<div class="taito-motion-controls"><span>背景はイメージ映像（ライブではありません）</span>
      <button type="button" class="taito-motion-toggle" hidden>背景動画を停止</button></div>
      <script>(function(){
        var button=document.querySelector(".taito-motion-toggle"), video=document.querySelector(".kugenuma-video-hero video");
        if(!button||!video)return;
        video.defaultPlaybackRate=0.5;
        video.playbackRate=0.5;
        var motion=window.matchMedia("(prefers-reduced-motion: reduce)");
        function sync(){button.textContent=video.paused?"背景動画を再生":"背景動画を停止";}
        function preference(){if(motion.matches){video.pause();button.hidden=true;}else{button.hidden=false;sync();}}
        button.addEventListener("click",function(){if(video.paused){video.play().catch(sync);}else{video.pause();}});
        video.addEventListener("play",sync);video.addEventListener("pause",sync);
        if(motion.addEventListener) motion.addEventListener("change",preference);
        else if(motion.addListener) motion.addListener(preference);
        preference();
        document.addEventListener("DOMContentLoaded",function(){
          var menu=document.getElementById("site-menu"), trigger=document.querySelector(".menu-button");
          if(!menu||!trigger)return;
          var open=false, priorOverflow="", blocked=[];
          function update(){
            var next=!menu.hidden;if(next===open)return;open=next;
            if(open){
              priorOverflow=document.documentElement.style.overflow;
              document.documentElement.style.overflow="hidden";
              blocked=Array.from(document.querySelectorAll("main,footer,.site-header .brand,.site-header .sns-buttons")).map(function(el){var old=el.inert;el.inert=true;return [el,old];});
              (menu.querySelector("a[href]")||trigger).focus({preventScroll:true});
            }else{
              document.documentElement.style.overflow=priorOverflow;
              blocked.forEach(function(pair){pair[0].inert=pair[1];});blocked=[];
              trigger.focus({preventScroll:true});
            }
          }
          new MutationObserver(update).observe(menu,{attributes:true,attributeFilter:["hidden"]});
          document.addEventListener("keydown",function(e){
            if(!open||e.key!=="Tab")return;
            var nodes=[trigger].concat(Array.from(menu.querySelectorAll("a[href]")));
            var index=nodes.indexOf(document.activeElement);
            if(index<0||(!e.shiftKey&&index===nodes.length-1)||(e.shiftKey&&index===0)){
              e.preventDefault();nodes[e.shiftKey?nodes.length-1:0].focus();
            }
          });
        });
      })();</script><p class="kugenuma-video-hero__eyebrow">'],
            $html
        );
        $html = str_replace(
            ['<h1 class="kugenuma-video-hero__title">', '<div class="kugenuma-video-hero__advice">'],
            ['<div class="taito-opening"><h1 class="kugenuma-video-hero__title">', '<a class="taito-opening-scroll" href="#advice-title">今日の波情報を見る <span aria-hidden="true">↓</span></a></div><div class="kugenuma-video-hero__advice">'],
            $html
        );
        // Keep each point's media and CSS hooks isolated; the Daito markup remains unchanged.
        if ($overlaySpot !== 'taito') $html = str_replace('taito-', $overlaySpot . '-', $html);
    } else {
        $html = preg_replace('~<video autoplay muted loop playsinline.*?</video>~s', '', $html, 1, $removed);
        if ($removed !== 1) fail('Chiba hero video removal failed');
    }
    return $html;
}

function buildChibaWindy(array $spot): string
{
    $id = (string)$spot['id'];
    $lat = (string)$spot['latitude']; $lon = (string)$spot['longitude'];
    return str_replace(
        ['KUGENUMA_WINDY', 'kugenuma-windy', '鵠沼', '35.3148611', '139.4708889', '35.315,139.471'],
        ['CHIBA_WINDY', $id . '-windy', h((string)$spot['display_name']), $lat, $lon, sprintf('%.3f,%.3f', (float)$lat, (float)$lon)],
        buildKugenumaWindy()
    );
}

function buildChibaAccessMap(array $spot): string
{
    $id = (string)$spot['id'];
    $name = (string)$spot['display_name'];
    $meta = chibaPageMeta($id);
    $html = buildKugenumaAccessMap();
    $html = str_replace(
        ['KUGENUMA_GOOGLE_MAP', 'kugenuma-access-map', '湘南海岸公園サーフビレッジ（海岸側）',
         '県立湘南海岸公園サーフビレッジ', '鵠沼海岸'],
        ['CHIBA_GOOGLE_MAP', $id . '-access-map', h($meta['map_query']),
         h($meta['map_query']), h($name)],
        $html
    );
    $html = preg_replace('~href="https://www.google.com/maps/dir/\?api=1&amp;destination=[^"]+"~',
        'href="https://www.google.com/maps/dir/?api=1&amp;destination=' . rawurlencode($meta['destination']) . '"', $html, 1, $linkCount);
    $html = preg_replace('~src="https://www.google.com/maps\?q=[^"]+"~',
        'src="https://www.google.com/maps?q=' . rawurlencode($meta['map_coords']) . '&amp;z=15&amp;output=embed"', $html, 1, $mapCount);
    if ($linkCount !== 1 || $mapCount !== 1) fail('Chiba map frame or route mismatch: ' . $id);
    $html = str_replace($name . ' Googleマップ', $name . ' Googleマップ', $html);
    $html = str_replace($name . 'へのアクセス・周辺地図',
        '海岸周辺地図と' . h($meta['parking']) . 'への経路案内。地図のピンと経路目的地は別地点の可能性があります。', $html);
    $html = str_replace($name . 'へ行く（Googleマップ）', h($meta['parking']) . 'へ行く（Googleマップ）', $html);
    $html = str_replace('Googleマップで' . $name . 'への経路案内を開く',
        'Googleマップで' . h($meta['parking']) . 'への経路案内を開く', $html);
    return $html;
}

function buildChibaBottom(array $spot, string $context): string
{
    $meta = chibaPageMeta((string)$spot['id']);
    $html = buildKugenumaBottom($context);
    return str_replace(
        ['神奈川県藤沢市・湘南の砂地のビーチブレイク。引地川河口周辺などでサーフィンが行われます。',
         '比較的穏やかな日には初心者にも親しまれますが、混雑、離岸流、海水浴期間の規制には注意してください。'],
        [h($meta['intro']), h($meta['caution'])],
        $html
    );
}

/**
 * 10日間の波・風予報（日別6列表）。値は build_public_forecast.php が生成する payload.daily を
 * app.js が描画するだけで、ブラウザ側で集約・補完はしない。全スポット共通テンプレート。
 */
function buildDailySection(string $spotName, string $number = '05'): string
{
    return '<section class="forecast-section daily-section" id="daily-forecast" aria-labelledby="daily-title" data-daily>
      <div class="section-title"><span class="section-number">' . h($number) . '</span><span class="section-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 18 18" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" data-ks-heading-icon="daily"><rect x="3" y="4.5" width="12" height="10.5" rx="1.5"/><path d="M6 3v3m6-3v3M3 8h12"/></svg></span><h2 id="daily-title">10日間の波・風予報</h2></div>
      <p class="daily-subtitle"><span data-daily-spot>' . h($spotName) . '</span>｜5:00〜17:00</p>
      <div class="daily-table-wrap">
        <table class="daily-table" aria-label="' . h($spotName) . ' 10日間の波と風の予報">
          <colgroup><col class="c-date"><col class="c-weather"><col class="c-wave"><col class="c-wind"><col class="c-dir"><col class="c-judge"></colgroup>
          <thead><tr><th scope="col">日付</th><th scope="col">天気</th><th scope="col">モデル波高 <small>(m)</small></th><th scope="col">風速 <small>(m/s)</small></th><th scope="col">風向</th><th scope="col">判定</th></tr></thead>
          <tbody data-daily-body><tr><td colspan="6" class="daily-empty">データ取得中...</td></tr></tbody>
        </table>
      </div>
      <div class="daily-meta"><span data-daily-updated>データ取得中...</span><span>提供：Open-Meteo</span></div>
      <p class="daily-note">波高：Open-Meteo海洋モデル波高の5〜17時の最小〜最大（実際のブレイクサイズではありません）／風速：同時間帯の平均値／風向：同時間帯の風速加重平均／天気：11時／判定：モデル波高と風を用いた暫定的な星評価です。実際のブレイクサイズや海況の良さを保証するものではありません。データ不足時は「検証中」。横棒はこの10日間での相対比較です。データ不足時は「—」と表示し、推測補完しません。</p>
    </section>';
}

/**
 * Shared collapsible navigation for all 13 public pages.
 * Reuses the existing nine internal spot URLs; the footer remains unchanged.
 */
function menuGuideBadgeStyles(): string
{
    return <<<'HTML'
<style id="ks-menu-guide-styles">
/* Kansai menu GUIDE badge, using independent semantic links. */
.site-menu .menu-spot-row{display:flex;align-items:center;gap:8px;min-width:0;border-bottom:1px solid var(--line)}
.site-menu .menu-spot-row .menu-forecast-link{flex:1;min-width:0;border:0;overflow-wrap:anywhere;min-height:44px;display:flex;align-items:center}
.site-menu .menu-spot-row .menu-guide-badge{flex:none;display:inline-flex;align-items:center;justify-content:center;min-height:44px;min-width:60px;padding:0 8px!important;margin:0 6px 0 auto;border:0;background:transparent!important;color:#ef977d!important;font:700 10px/1 monospace!important;letter-spacing:.12em;white-space:nowrap;position:relative;isolation:isolate}
.site-menu .menu-spot-row .menu-guide-badge::before{content:"";position:absolute;inset:8px 0;border:1px solid #ef977d;border-radius:4px;z-index:-1;transition:background .2s,color .2s}
.site-menu .menu-spot-row .menu-guide-badge:hover,.site-menu .menu-spot-row .menu-guide-badge:focus-visible{color:#082331!important;outline:2px solid #ef977d;outline-offset:1px;border-radius:4px}
.site-menu .menu-spot-row .menu-guide-badge:hover::before,.site-menu .menu-spot-row .menu-guide-badge:focus-visible::before{background:#ef977d}
@media(max-width:759px){.site-menu .menu-spot-group:has(.menu-spot-row){display:block!important}}
@media(prefers-reduced-motion:reduce){.site-menu .menu-guide-badge::before{transition:none}}
</style>
HTML;
}

function buildTrustFooterLinks(string $prefix): string
{
    $links = ['blog/' => '地域ブログ', 'line/' => 'サーフィン仲間募集', 'about/' => 'サイト概要', 'model/' => 'モデル紹介', 'contact/' => 'お問い合わせ', 'privacy/' => 'プライバシー'];
    $html = '<nav class="trust-links" aria-label="サイト情報">';
    foreach ($links as $route => $label) {
        $html .= '<a href="' . h($prefix . $route) . '">' . h($label) . '</a>';
    }
    return $html . '</nav>';
}

function buildSurfFooterLinks(): string
{
    $html = file_get_contents(__DIR__ . '/footer_surf_links.html');
    if ($html === false) fail('Shared surf footer links missing.');
    return $html;
}

function buildHeaderMenu(string $spotLinks, string $basePrefix): string
{
    $base = $basePrefix === '' ? './' : $basePrefix;
    return '<button class="menu-button" type="button" aria-label="メニューを開く" aria-expanded="false" aria-controls="site-menu"><span></span><span></span><span></span></button>'
        . '<nav class="site-menu" id="site-menu" aria-label="サイトメニュー" hidden>'
        . '<a href="' . h($base) . '">ホーム</a>'
        . '<div class="menu-spot-group" role="group" aria-label="サーフスポット別予報">'
        . '<p class="menu-group-label">サーフスポット（9地点）</p>' . $spotLinks . '</div>'
        . '<div class="menu-info-group" role="group" aria-label="サイト情報">'
        . '<a href="' . h($basePrefix . 'blog/') . '">地域ブログ</a>'
        . '<a href="' . h($basePrefix . 'line/') . '">LINEで仲間募集</a>'
        . '<a href="' . h($basePrefix . 'about/') . '">サイト概要</a>'
        . '<a href="' . h($basePrefix . 'contact/') . '">お問い合わせ</a>'
        . '<a href="' . h($basePrefix . 'privacy/') . '">プライバシー</a></div>'
        . '</nav>';
}

function buildSpotNavigationLinks(array $spots, string $prefix, ?string $activeId = null, bool $includeGuides = false): string
{
    $links = [];
    foreach ($spots as $spot) {
        $current = $activeId !== null && $activeId === (string)$spot['id'] ? ' aria-current="page"' : '';
        $slug = rawurlencode((string)$spot['slug']);
        $name = (string)$spot['display_name'];
        if (!$includeGuides) {
            $links[] = '<a href="' . h($prefix . 'spots/' . $slug . '/') . '"' . $current . '>' . h($name) . '</a>';
            continue;
        }
        $links[] = '<div class="menu-spot-row"><a class="menu-forecast-link" href="' . h($prefix . 'spots/' . $slug . '/') . '"' . $current . '>' . h($name) . '</a><a class="menu-guide-badge" href="' . h($prefix . 'guides/' . $slug . '/') . '" aria-label="' . h($name . 'ガイド') . '">GUIDE</a></div>';
    }
    return implode(PHP_EOL, $links);
}

function contextItem(string $label, string $value): string
{
    return '<div><dt>' . h($label) . '</dt><dd>' . h($value) . '</dd></div>';
}


/**
 * Kansai Surf SNS layout: two icons at the header's right edge, centered in footer.
 * Instagram is Kanto's verified handle. Facebook is explicitly labelled as the
 * sister Kansai site until a dedicated Kanto Facebook page URL is registered.
 */
function buildKantoSnsLinks(bool $footer = false): string
{
    $className = $footer ? 'footer-sns' : 'sns-buttons';
    $label = $footer ? 'SNSリンク' : '公式SNS・系列サイト';
    $instagramIcon = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="4.2" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="17.3" cy="6.9" r="1.1" fill="currentColor"/></svg>';
    $facebookIcon = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M14.4 21v-7.6h2.6l.4-3.1h-3V8.3c0-.9.3-1.4 1.5-1.4h1.7V4.2a23 23 0 0 0-2.5-.2c-3 0-4.8 1.8-4.8 5v1.3H8v3.1h2.3V21h4.1Z"/></svg>';
    return '<nav class="' . $className . '" aria-label="' . h($label) . '">'
        . '<a href="https://www.instagram.com/kanto_surfer_ks/" target="_blank" rel="noopener noreferrer" aria-label="関東サーファーKS Instagram" title="Instagram｜関東サーファーKS">' . $instagramIcon . '</a>'
        . '<a href="https://www.facebook.com/profile.php?id=61595144364123" target="_blank" rel="noopener noreferrer" aria-label="関東サーファーKS Facebook" title="Facebook｜関東サーファーKS">' . $facebookIcon . '</a>'
        . '</nav>';
}

/**
 * $options (all optional; defaults keep about/contact/privacy/thanks byte-identical):
 *   eyebrow    — label above the H1
 *   lead_nav   — replaces the "← ホームへ" link (e.g. a breadcrumb)
 *   extra_head — extra markup appended after the inline info CSS (OG, JSON-LD, guide CSS)
 */
function buildInfoPage(
    array $spots, string $slug, string $title, string $description, string $heading, string $body,
    string $relativePrefix = '../', bool $noindex = false, array $options = []
): string
{
    $eyebrow = (string)($options['eyebrow'] ?? 'KANTO SURFER KS / SITE INFO');
    $leadNav = (string)($options['lead_nav'] ?? '<a class="back-home" href="' . h($relativePrefix) . '">← ホームへ</a>');
    $extraHead = (string)($options['extra_head'] ?? '');
    $guideSpot = match ($slug) { 'guides/katakai' => 'katakai', 'guides/yuigahama' => 'yuigahama', 'guides/onjuku' => 'onjuku', 'guides/kamogawa-maruki' => 'kamogawa-maruki', default => '' };
    $guideOverlay = match ($guideSpot) {
        'kamogawa-maruki' => hasMarukiGuideMedia(),
        'onjuku' => hasOnjukuGuideMedia(),
        default => $guideSpot !== '' && hasFullOverlayMedia($guideSpot),
    };
    $mainContent = $leadNav . '<p class="beta-label">' . h($eyebrow) . '</p><h1>' . h($heading) . '</h1>' . $body;
    if (!empty($options['custom_intro'])) $mainContent = $body;
    if ($guideOverlay) {
        $guideStyles = katakaiGuideOverlayStyles();
        $guideHero = katakaiGuideOverlay($heading, $relativePrefix);
        if ($guideSpot === 'yuigahama') {
            $guideStyles = str_replace('katakai', 'yuigahama', $guideStyles);
            $guideHero = str_replace(['katakai', '片貝'], ['yuigahama', '由比ヶ浜'], $guideHero);
            $guideHero = deferYuigahamaVideo($guideHero, true);
        } elseif ($guideSpot === 'kamogawa-maruki') {
            $guideStyles = str_replace(['katakai', 'kamogawa-maruki-hero-poster.jpg'], ['kamogawa-maruki', 'kamogawa_maruki-guide-poster.jpg'], $guideStyles);
            $guideStyles = str_replace('kamogawa-maruki-hero-poster.jpg', 'kamogawa_maruki-guide-poster.jpg', $guideStyles);
            $guideHero = marukiGuideOverlay($guideHero);
        } elseif ($guideSpot === 'onjuku') {
            $guideStyles = str_replace(['katakai', 'onjuku-hero-poster.jpg'], ['onjuku', 'onjuku-guide-poster.jpg'], $guideStyles);
            $guideStyles = str_replace('onjuku-hero-poster.jpg', 'onjuku-guide-poster.jpg', $guideStyles);
            $guideStyles = str_replace('</style>', <<<'HTML'
@media(prefers-reduced-motion:no-preference){
  .ks-onjuku-guide-hero video{animation:onjuku-guide-pan-right 32s ease-in-out infinite alternate;animation-play-state:paused;transform:translateX(-3%) scale(1.08);will-change:transform}
  .ks-onjuku-guide-hero.ks-video-playing video{animation-play-state:running}
  @keyframes onjuku-guide-pan-right{from{transform:translateX(-3%) scale(1.08)}to{transform:translateX(3%) scale(1.08)}}
}
</style>
HTML
, $guideStyles);
            $guideHero = str_replace(['katakai', '片貝'], ['onjuku', '御宿'], $guideHero);
            $guideHero = deferYuigahamaVideo($guideHero, true, 'onjuku');
            $guideHero = str_replace(['onjuku-hero-muted.mp4', 'onjuku-hero-poster.jpg'], ['onjuku-guide-hero.mp4', 'onjuku-guide-poster.jpg'], $guideHero);
            $guideHero = str_replace('function sync(){toggle.textContent=', 'function sync(){hero.classList.toggle("ks-video-playing",!video.paused);toggle.textContent=', $guideHero);
        }
        $extraHead .= $guideStyles;
        $mainContent = $guideHero . '<div id="guide-content" tabindex="-1">' . $leadNav . $body . '</div>';
    }
    $spotNavLinks = buildSpotNavigationLinks($spots, $relativePrefix);
    $styleVersion = substr(hash_file('sha256', dirname(__DIR__) . '/prototype/spot-forecast/styles.css'), 0, 12);
    $canonicalUrl = 'https://kanto.rss7.net/' . implode('/', array_map('rawurlencode', explode('/', $slug))) . '/';
    $robots = $noindex ? 'noindex,follow' : 'index,follow';
    $infoCss = file_get_contents(dirname(__DIR__) . '/prototype/spot-forecast/info-pages.css');
    if ($infoCss === false) throw new RuntimeException('Information page CSS could not be loaded');
    $contactScript = '';
    if ($slug === 'contact') {
        $helper = file_get_contents(dirname(__DIR__) . '/prototype/spot-forecast/contact-helper.js');
        if ($helper === false) throw new RuntimeException('Contact helper could not be loaded');
        $contactScript = '<script id="ks-contact-script">' . $helper . '</script>';
    } elseif ($slug === 'contact/thanks') {
        $helper = file_get_contents(dirname(__DIR__) . '/prototype/spot-forecast/thanks-helper.js');
        if ($helper === false) throw new RuntimeException('Thank-you helper could not be loaded');
        $contactScript = '<script id="ks-thanks-script">' . $helper . '</script>';
    }
    return '<!doctype html>
<html lang="ja">
<head>
  <meta charset="utf-8"><link rel="icon" type="image/svg+xml" sizes="any" href="/favicon.svg">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="theme-color" content="#082331">
  <meta name="robots" content="' . $robots . '">
  <meta name="description" content="' . h($description) . '">
  <link rel="canonical" href="' . h($canonicalUrl) . '">
  <title>' . h($title) . '</title>
  <link rel="stylesheet" href="' . h($relativePrefix) . 'styles.css?v=' . h($styleVersion) . '">
  <style id="ks-info-styles">' . $infoCss . '</style>' . $extraHead . '
  ' . menuGuideBadgeStyles() . '
  <script defer src="' . h($relativePrefix) . 'app.js?v=' . h(substr(hash_file('sha256', dirname(__DIR__) . '/prototype/spot-forecast/app.js'), 0, 12)) . '"></script>
</head>
<body>
  <header class="site-header"><a class="brand" href="' . h($relativePrefix) . '" aria-label="関東サーファーKS ホーム"><span class="brand-mark">KS</span><span class="brand-copy">Kanto Surf</span></a>' . buildKantoSnsLinks() . buildHeaderMenu(buildSpotNavigationLinks($spots, $relativePrefix, null, true), $relativePrefix) . '</header>
  <main class="info-page ks-info-page' . ($guideOverlay ? ' ks-guide-overlay-page' : '') . '">' . $mainContent . '</main>
  <footer class="site-footer"><span>KS / KANTO SURFER</span><span>MODEL FORECAST</span><a class="youtube-link" href="https://www.youtube.com/channel/UCsGqnLPpcWnAB740uqkglzg" target="_blank" rel="noopener noreferrer" aria-label="関東サーファー YouTube"><svg viewBox="0 0 28 20" aria-hidden="true"><path d="M27.4 3.1A3.5 3.5 0 0 0 25 0.6C22.8 0 14 0 14 0S5.2 0 3 0.6A3.5 3.5 0 0 0 0.6 3.1C0 5.3 0 10 0 10s0 4.7 0.6 6.9A3.5 3.5 0 0 0 3 19.4c2.2 0.6 11 0.6 11 0.6s8.8 0 11-0.6a3.5 3.5 0 0 0 2.4-2.5C28 14.7 28 10 28 10s0-4.7-0.6-6.9Z"/><path class="youtube-play" d="m11.2 14.3 7.3-4.3-7.3-4.3v8.6Z"/></svg><span>YouTube</span></a>' . buildKantoSnsLinks(true) . '<nav class="footer-spot-nav" aria-label="サーフスポット個別ページ"><strong>サーフスポット</strong><div class="footer-spot-grid">' . $spotNavLinks . '</div></nav>' . buildSurfFooterLinks() . buildTrustFooterLinks($relativePrefix) . '</footer>
  ' . $contactScript . '
</body>
</html>
';
}

function katakaiGuideOverlayStyles(): string
{
    return <<<'HTML'
<style id="ks-katakai-guide-overlay">
body:has(.ks-guide-overlay-page) .site-header{position:fixed;top:0;left:0;right:0;z-index:100;background:linear-gradient(180deg,rgba(2,14,23,.68),transparent);border-color:transparent}
body:has(.ks-guide-overlay-page) .site-header .site-menu:not([hidden]){position:fixed;inset:0;width:100%;max-width:none;height:100dvh;max-height:none;padding:100px clamp(24px,8vw,120px) 32px;border:0;border-radius:0;box-shadow:none;overflow-y:auto;overscroll-behavior:contain;background:#082331;z-index:1}
body:has(.ks-guide-overlay-page) .site-header .menu-button{position:relative;z-index:2}
body:has(.ks-guide-overlay-page) .site-header:has(.menu-button[aria-expanded="true"]) .brand{position:relative;z-index:2}
body:has(.ks-guide-overlay-page) .site-menu a{min-height:44px;padding:12px 8px}
main.ks-guide-overlay-page{width:100%;max-width:none;padding:0 0 72px;margin:0}
.ks-guide-overlay-page #guide-content{width:min(calc(100% - 32px),760px);margin:0 auto;padding-top:36px;scroll-margin-top:84px}
.ks-katakai-guide-hero{position:relative;isolation:isolate;display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:100svh;box-sizing:border-box;padding:100px 20px 44px;text-align:center;color:#fff;overflow:hidden;background:#082331 url("../../media/katakai-hero-poster.jpg") center/cover no-repeat}
.ks-katakai-guide-hero video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:-2}
.ks-katakai-guide-hero:before{content:"";position:absolute;inset:0;z-index:-1;background:linear-gradient(180deg,rgba(2,14,23,.38),rgba(2,14,23,.28) 45%,rgba(2,14,23,.72))}
.ks-katakai-guide-hero h1{margin:0 0 20px;color:#fff;line-height:1.2;font-size:clamp(34px,7vw,72px);font-weight:600;text-shadow:0 2px 24px #000}
.ks-katakai-guide-hero .ks-overlay-eyebrow{color:#fff;font-size:12px;letter-spacing:.16em}
.ks-katakai-guide-hero .ks-overlay-note{color:#fff;font-size:12px;text-shadow:0 1px 5px #000}
.ks-katakai-guide-hero .ks-overlay-links{display:flex;flex-wrap:wrap;justify-content:center;gap:10px}
.ks-katakai-guide-hero a,.ks-katakai-guide-hero button{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:10px 18px;border:1px solid #fff;border-radius:3px;background:rgba(5,29,40,.72);color:#fff;font:600 14px/1.4 "Yu Gothic",sans-serif;text-decoration:none;cursor:pointer}
.ks-katakai-guide-hero button[hidden]{display:none}
.ks-katakai-guide-hero a:focus-visible,.ks-katakai-guide-hero button:focus-visible{outline:2px solid #fff;outline-offset:4px}
@media(prefers-reduced-motion:no-preference){.ks-katakai-guide-hero h1,.ks-katakai-guide-hero .ks-overlay-eyebrow{animation:katakai-guide-enter .8s ease-out both}@keyframes katakai-guide-enter{from{opacity:.2;transform:translateY(14px)}to{opacity:1;transform:none}}.ks-guide-overlay-page .ks-reveal-pending{opacity:0;transform:translateY(14px);transition:opacity .55s ease,transform .55s ease}.ks-guide-overlay-page .ks-reveal-pending.ks-revealed{opacity:1;transform:none}}
@media(prefers-reduced-motion:reduce){.ks-katakai-guide-hero video,.ks-katakai-guide-hero button{display:none}}
/* From Uiverse.io by gsperandio - https://uiverse.io/gsperandio/shaggy-kangaroo-12
MIT License, Copyright (c) gsperandio (Gustavo Sperandio)
Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:
The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.
THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
*/
.ks-guide-overlay-page .ks-uiverse-loader{position:absolute;right:max(12px,env(safe-area-inset-right));bottom:max(12px,env(safe-area-inset-bottom));width:88px;height:176px;font-size:8px;pointer-events:none;z-index:1}
.ks-guide-overlay-page .ks-uiverse-loader[hidden]{display:none}
.ks-uiverse-loader .ks-uiverse-cubes{position:absolute;top:50%;left:50%;transform-style:preserve-3d}
.ks-uiverse-loader .ks-uiverse-loop{transform:rotateX(-35deg) rotateY(-45deg) translateZ(1.5625em)}
@keyframes ks-uiverse-cube-scale{to{transform:scale3d(.2,.2,.2)}}
.ks-uiverse-loader .ks-uiverse-item{margin:-1.5625em;width:3.125em;height:3.125em;transform-origin:50% 50% -1.5625em;box-shadow:0 0 .125em currentColor;background:currentColor;animation:ks-uiverse-cube-scale .6s cubic-bezier(.45,.03,.51,.95) infinite alternate}
.ks-uiverse-loader .ks-uiverse-item:before,.ks-uiverse-loader .ks-uiverse-item:after{position:absolute;width:inherit;height:inherit;transform-origin:0 100%;box-shadow:inherit;background:currentColor;content:""}
.ks-uiverse-loader .ks-uiverse-item:before{bottom:100%;transform:rotateX(90deg)}
.ks-uiverse-loader .ks-uiverse-item:after{left:100%;transform:rotateY(90deg)}
.ks-uiverse-loader .ks-uiverse-item:nth-child(1){margin-top:6.25em;color:#fe1e52;animation-delay:-1.2s}
.ks-uiverse-loader .ks-uiverse-item:nth-child(1):before{color:#ff6488}
.ks-uiverse-loader .ks-uiverse-item:nth-child(1):after{color:#ff416d}
.ks-uiverse-loader .ks-uiverse-item:nth-child(2){margin-top:3.125em;color:#fe4252;animation-delay:-1s}
.ks-uiverse-loader .ks-uiverse-item:nth-child(2):before{color:#ff8892}
.ks-uiverse-loader .ks-uiverse-item:nth-child(2):after{color:#ff6572}
.ks-uiverse-loader .ks-uiverse-item:nth-child(3){margin-top:0em;color:#fe6553;animation-delay:-0.8s}
.ks-uiverse-loader .ks-uiverse-item:nth-child(3):before{color:#ffa499}
.ks-uiverse-loader .ks-uiverse-item:nth-child(3):after{color:#ff8476}
.ks-uiverse-loader .ks-uiverse-item:nth-child(4){margin-top:-3.125em;color:#fe8953;animation-delay:-0.6s}
.ks-uiverse-loader .ks-uiverse-item:nth-child(4):before{color:#ffb999}
.ks-uiverse-loader .ks-uiverse-item:nth-child(4):after{color:#ffa176}
.ks-uiverse-loader .ks-uiverse-item:nth-child(5){margin-top:-6.25em;color:#feac54;animation-delay:-0.4s}
.ks-uiverse-loader .ks-uiverse-item:nth-child(5):before{color:#ffce9a}
.ks-uiverse-loader .ks-uiverse-item:nth-child(5):after{color:#ffbd77}
.ks-uiverse-loader .ks-uiverse-item:nth-child(6){margin-top:-9.375em;color:#fed054;animation-delay:-0.2s}
.ks-uiverse-loader .ks-uiverse-item:nth-child(6):before{color:#ffe49a}
.ks-uiverse-loader .ks-uiverse-item:nth-child(6):after{color:#ffda77}
@media(prefers-reduced-motion:reduce){.ks-guide-overlay-page .ks-uiverse-loader{display:none}}
</style>
HTML;
}

function marukiGuideOverlay(string $html): string
{
    $html = str_replace(['katakai', '片貝'], ['kamogawa-maruki', '鴨川・マルキ'], $html);
    $html = deferYuigahamaVideo($html, true, 'kamogawa-maruki');
    $html = str_replace(
        ['kamogawa-maruki-hero-muted.mp4', 'kamogawa-maruki-hero-poster.jpg', '<video muted loop playsinline'],
        ['kamogawa_maruki-guide-hero-muted.mp4', 'kamogawa_maruki-guide-poster.jpg', '<video muted playsinline'],
        $html
    );
    $playlist = <<<'JS'
var playlist=[source.dataset.src,"../../media/kamogawa_maruki-guide-hero-02.mp4"], playlistIndex=0;
video.addEventListener("ended",function(){
  if(manualPause||reduced.matches)return;
  playlistIndex=(playlistIndex+1)%playlist.length;
  source.src=playlist[playlistIndex];
  delete source.dataset.src;
  video.load();
  playDeferred().catch(sync);
});
JS;
    return str_replace('var source=video.querySelector("source[data-src]"), userInteracted=false, queued=false;',
        'var source=video.querySelector("source[data-src]"), userInteracted=false, queued=false;' . "\n" . $playlist, $html);
}

function katakaiGuideOverlay(string $heading, string $relativePrefix): string
{
    $hero = '<section class="ks-katakai-guide-hero" aria-label="片貝サーフィンガイド">'
        . '<video muted loop playsinline preload="none" poster="../../media/katakai-hero-poster.jpg" aria-hidden="true" disablepictureinpicture><source src="../../media/katakai-hero-muted.mp4" type="video/mp4"></video>'
        . '<!-- From Uiverse.io by gsperandio - https://uiverse.io/gsperandio/shaggy-kangaroo-12
MIT License, Copyright (c) gsperandio (Gustavo Sperandio) --><div class="ks-uiverse-loader" hidden aria-hidden="true"><div class="ks-uiverse-loop ks-uiverse-cubes"><div class="ks-uiverse-item ks-uiverse-cubes"></div><div class="ks-uiverse-item ks-uiverse-cubes"></div><div class="ks-uiverse-item ks-uiverse-cubes"></div><div class="ks-uiverse-item ks-uiverse-cubes"></div><div class="ks-uiverse-item ks-uiverse-cubes"></div><div class="ks-uiverse-item ks-uiverse-cubes"></div></div></div>'
        . '<p class="ks-overlay-eyebrow">KANTO SURFER KS / SURF GUIDE</p><h1>' . h($heading) . '</h1>'
        . '<div class="ks-overlay-links"><a href="#guide-content">ガイドを見る ↓</a><a href="' . h($relativePrefix) . 'spots/katakai/">波予報を見る →</a></div>'
        . '<p class="ks-overlay-note">背景はイメージ映像（ライブではありません）</p><button type="button" hidden>背景動画を再生</button></section>';
    return $hero . <<<'HTML'
<script>(function(){
  var hero=document.querySelector(".ks-katakai-guide-hero"), video=hero.querySelector("video"), toggle=hero.querySelector("button");
  var reduced=window.matchMedia("(prefers-reduced-motion: reduce)"), manualPause=false;
  // Brief, non-blocking entrance preview, then indicate actual video buffering.
  var cubeLoader=hero.querySelector(".ks-uiverse-loader"), cubeShowTimer=0, cubeStopTimer=0, cubeIntroTimer=0, cubeIntro=false;
  function hideCubeLoader(force){
    clearTimeout(cubeShowTimer);cubeShowTimer=0;
    if(cubeIntro&&force!==true)return;
    clearTimeout(cubeStopTimer);clearTimeout(cubeIntroTimer);
    cubeStopTimer=0;cubeIntroTimer=0;cubeIntro=false;cubeLoader.hidden=true;
  }
  function showCubeLoader(){
    if(reduced.matches||video.paused||video.error||video.readyState>=3||cubeShowTimer||!cubeLoader.hidden)return;
    cubeShowTimer=setTimeout(function(){
      cubeShowTimer=0;
      if(reduced.matches||video.paused||video.error||video.readyState>=3)return;
      cubeLoader.hidden=false;
      cubeStopTimer=setTimeout(function(){hideCubeLoader(true);},5000);
    },180);
  }
  if(!reduced.matches){
    cubeIntro=true;cubeLoader.hidden=false;
    cubeIntroTimer=setTimeout(function(){
      cubeIntro=false;cubeIntroTimer=0;
      if(!video.paused&&!video.error&&video.readyState<3){
        cubeStopTimer=setTimeout(function(){hideCubeLoader(true);},3800);
      }else{hideCubeLoader(true);}
    },1200);
  }
  ["play","waiting"].forEach(function(name){video.addEventListener(name,showCubeLoader);});
  ["playing","canplay","pause","ended","error","abort","emptied"].forEach(function(name){video.addEventListener(name,function(){hideCubeLoader(false);});});
  if(reduced.addEventListener)reduced.addEventListener("change",function(){hideCubeLoader(true);});else if(reduced.addListener)reduced.addListener(function(){hideCubeLoader(true);});
  video.defaultPlaybackRate=0.5;video.playbackRate=0.5;
  function sync(){toggle.textContent=video.paused?"背景動画を再生":"背景動画を停止";}
  function apply(){toggle.hidden=reduced.matches;if(reduced.matches){video.pause();}else if(!manualPause){video.play().catch(sync);}sync();}
  toggle.addEventListener("click",function(){manualPause=!video.paused;if(manualPause)video.pause();else video.play().catch(sync);});
  video.addEventListener("play",sync);video.addEventListener("pause",sync);
  if(reduced.addEventListener)reduced.addEventListener("change",apply);else if(reduced.addListener)reduced.addListener(apply);
  apply();
  document.addEventListener("DOMContentLoaded",function(){
    if(!reduced.matches&&"IntersectionObserver" in window){
      var observer=new IntersectionObserver(function(entries){entries.forEach(function(e){if(e.isIntersecting){e.target.classList.add("ks-revealed");observer.unobserve(e.target);}});},{threshold:.08});
      document.querySelectorAll(".ks-guide-section h2,.ks-guide-section img").forEach(function(el){el.classList.add("ks-reveal-pending");observer.observe(el);});
    }
    var menu=document.getElementById("site-menu"), trigger=document.querySelector(".menu-button");
    if(!menu||!trigger)return;
    var open=false,previous="",blocked=[];
    function update(){var next=!menu.hidden;if(next===open)return;open=next;if(open){previous=document.documentElement.style.overflow;document.documentElement.style.overflow="hidden";blocked=Array.from(document.querySelectorAll("main,footer,.site-header .brand,.site-header .sns-buttons")).map(function(el){var old=el.inert;el.inert=true;return [el,old];});(menu.querySelector("a[href]")||trigger).focus({preventScroll:true});}else{document.documentElement.style.overflow=previous;blocked.forEach(function(p){p[0].inert=p[1];});blocked=[];trigger.focus({preventScroll:true});}}
    new MutationObserver(update).observe(menu,{attributes:true,attributeFilter:["hidden"]});
    document.addEventListener("keydown",function(e){if(!open||e.key!=="Tab")return;var nodes=[trigger].concat(Array.from(menu.querySelectorAll("a[href]")));var index=nodes.indexOf(document.activeElement);if(index<0||(!e.shiftKey&&index===nodes.length-1)||(e.shiftKey&&index===0)){e.preventDefault();nodes[e.shiftKey?nodes.length-1:0].focus();}});
  });
})();</script>
HTML;
}

function parseOptions(array $argv): array
{
    $out = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (strpos($arg, '--') !== 0) continue;
        $pair = substr($arg, 2);
        $pos = strpos($pair, '=');
        if ($pos === false) $out[$pair] = '1';
        else $out[substr($pair, 0, $pos)] = substr($pair, $pos + 1);
    }
    return $out;
}

function readJson(string $path): array
{
    if (!is_file($path)) fail('JSON file not found: ' . $path);
    $raw = file_get_contents($path);
    if ($raw === false) fail('Unable to read JSON: ' . $path);
    try { $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { fail('Invalid JSON: ' . $e->getMessage()); }
    if (!is_array($data)) fail('JSON root must be an object.');
    return $data;
}

function resetDirectory(string $path, string $root): void
{
    $normalizedPath = rtrim(str_replace('\\', '/', $path), '/');
    $normalizedRoot = rtrim(str_replace('\\', '/', $root), '/');
    if ($normalizedPath === '' || $normalizedPath === '/' || $normalizedPath === $normalizedRoot) {
        fail('Refusing to reset unsafe output directory.');
    }
    if (is_dir($path)) removeTree($path);
    ensureDirectory($path);
}

function removeTree(string $path): void
{
    $items = scandir($path);
    if ($items === false) fail('Unable to scan output directory.');
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        $child = $path . DIRECTORY_SEPARATOR . $item;
        if (is_dir($child) && !is_link($child)) removeTree($child);
        elseif (!unlink($child)) fail('Unable to remove: ' . $child);
    }
    if (!rmdir($path)) fail('Unable to remove directory: ' . $path);
}

function copyRequired(string $from, string $to): void
{
    if (!is_file($from)) fail('Required file missing: ' . $from);
    if (!copy($from, $to)) fail('Unable to copy: ' . $from);
}

function ensureDirectory(string $path): void
{
    if (is_dir($path)) return;
    if (!mkdir($path, 0775, true) && !is_dir($path)) fail('Unable to create directory: ' . $path);
}

function atomicWrite(string $path, string $contents): void
{
    // All generated HTML documents, including standalone 404 and thank-you.
    // Verification files have no head and must remain byte-identical.
    if (str_ends_with($path, '.html') && str_contains($contents, '</head>')) {
        $source = dirname(__DIR__) . '/prototype/spot-forecast/';
        $cssVersion = substr(hash_file('sha256', $source . 'scroll-effects.css'), 0, 12);
        $jsVersion = substr(hash_file('sha256', $source . 'scroll-effects.js'), 0, 12);
        $tags = '<link rel="stylesheet" href="/scroll-effects.css?v=' . $cssVersion . '">'
            . '<script defer src="/scroll-effects.js?v=' . $jsVersion . '"></script>';

        // Page share controls (header + footer) are independent of social profile links.
        // A 404 or private acknowledgement is not a shareable destination.
        if (str_contains($contents, 'class="footer-sns"') && !str_ends_with(str_replace('\\', '/', $path), '/contact/thanks/index.html')) {
            $shareCss = substr(hash_file('sha256', $source . 'page-share.css'), 0, 12);
            $shareJs = substr(hash_file('sha256', $source . 'page-share.js'), 0, 12);
            $tags .= '<link rel="stylesheet" href="/page-share.css?v=' . $shareCss . '">'
                . '<script defer src="/page-share.js?v=' . $shareJs . '"></script>';
            $shareUrl = preg_match('/<link rel="canonical" href="([^"]+)"/', $contents, $m) === 1 ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : '';
            $shareTitle = preg_match('/<title>([^<]*)<\/title>/', $contents, $m) === 1 ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : '関東サーファーKS';
            // Header: one fine icon beside the SNS links; footer: the same four targets in a quiet row.
            $head = buildPageShareHeader($shareUrl, $shareTitle);
            $foot = buildPageShareFooter($shareUrl, $shareTitle);
            $contents = preg_replace_callback('/(<nav class="sns-buttons"[^>]*>.*?)<\/nav>/s', fn($m) => $m[1] . $head . '</nav>', $contents, 1);
            $contents = preg_replace_callback('/<nav class="footer-sns"[^>]*>.*?<\/nav>/s', fn($m) => $m[0] . $foot, $contents, 1);
        }
        $contents = str_replace('</head>', $tags . "\n</head>", $contents);
        if (!isset($GLOBALS['options']['without-web-app'])) {
            $contents = str_replace('</head>', kantoAppHead() . "\n</head>", $contents);
            if (str_contains($contents, 'class="trust-links"')) {
                $contents = str_replace('</a></nav></footer>', '</a><a href="/app/">アプリとして追加</a></nav></footer>', $contents);
            }
        }
    }
    $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $contents, LOCK_EX) === false) fail('Unable to write: ' . $tmp);
    if (!rename($tmp, $path)) { @unlink($tmp); fail('Unable to replace: ' . $path); }
}

/**
 * Page share targets (no third-party scripts): X, LINE, Facebook and URL copy.
 * Links are complete without JavaScript; page-share.js adds the copy action and header popover.
 */
function pageShareTargets(string $url, string $title): string
{
    $u = rawurlencode($url);
    $t = rawurlencode($title);
    $icons = [
        'x' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="currentColor"><path d="M17.6 3.5h2.9l-6.3 7.2 7.4 9.8h-5.8l-4.5-5.9-5.2 5.9H3.2l6.7-7.7L2.8 3.5h5.9l4.1 5.4 4.8-5.4Zm-1 15.3h1.6L7.9 5.1H6.2l10.4 13.7Z"/></svg>',
        'line' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"><path d="M12 3.8c-5 0-9 3.2-9 7.2 0 3.6 3.2 6.6 7.5 7.1.5.1.6.4.5.9l-.2 1.4c0 .3.2.5.5.3 2.8-1.6 7.7-4.9 8.9-7.4.5-.8.8-1.6.8-2.3 0-4-4-7.2-9-7.2Z"/><path d="M7.4 9.4v3.4h1.8M10.6 9.4v3.4M12.6 12.8V9.4l2.4 3.4V9.4M18 9.4h-1.7v3.4H18M16.3 11.1H18" stroke-width="1" stroke-linecap="round"/></svg>',
        'facebook' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"><path d="M14.4 21v-7.6h2.6l.4-3.1h-3V8.3c0-.9.3-1.4 1.5-1.4h1.7V4.2a23 23 0 0 0-2.5-.2c-3 0-4.8 1.8-4.8 5v1.3H8v3.1h2.3V21h4.1Z"/></svg>',
        'copy' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/></svg>',
    ];
    $links = [
        ['x', 'https://x.com/intent/post?text=' . $t . '&url=' . $u, 'Xで共有'],
        ['line', 'https://social-plugins.line.me/lineit/share?url=' . $u, 'LINEで送る'],
        ['facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . $u, 'Facebookで共有'],
    ];
    $html = '';
    foreach ($links as [$key, $href, $label]) {
        $html .= '<a class="ks-share-' . $key . '" href="' . h($href) . '" target="_blank" rel="noopener noreferrer" aria-label="' . h($label) . '" title="' . h($label) . '">' . $icons[$key] . '</a>';
    }
    return $html . '<button type="button" class="ks-share-copy" data-url="' . h($url) . '" aria-label="URLをコピー" title="URLをコピー">' . $icons['copy'] . '</button>';
}

function buildPageShareHeader(string $url, string $title): string
{
    $mark = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m7.6 11 8.6-4.6M7.6 13l8.6 4.6" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><circle cx="6" cy="12" r="2.6" fill="currentColor"/><circle cx="18" cy="5.5" r="2.6" fill="currentColor"/><circle cx="18" cy="18.5" r="2.6" fill="currentColor"/></svg>';
    return '<span class="ks-share-head"><button type="button" class="ks-share-toggle" aria-label="このページを共有" title="このページを共有" aria-expanded="false" aria-controls="ks-share-pop">' . $mark . '</button>'
        . '<span class="ks-share-pop" id="ks-share-pop" hidden><span class="ks-share-label" aria-hidden="true">SHARE</span><span class="ks-share-row">' . pageShareTargets($url, $title) . '</span></span></span>';
}

function buildPageShareFooter(string $url, string $title): string
{
    return '<div class="ks-share" role="group" aria-label="このページを共有"><p class="ks-share-label" aria-hidden="true">SHARE</p><div class="ks-share-row">' . pageShareTargets($url, $title) . '</div>'
        . '<span class="ks-page-share-status" role="status" aria-live="polite"></span></div>';
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fail(string $message): void
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}