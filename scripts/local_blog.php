<?php
declare(strict_types=1);

/**
 * 関東サーファーKS 地域ブログ（/blog/）— 地域密着の話題を毎日1本。
 *
 * Posts are JSON files (content/local-blog/posts/YYYY-MM-DD-slug.json) written by the
 * daily research routine (docs/local-blog/ROUTINE.md) and pushed to the content branch
 * `kanto-local-blog`, or merged to main by PR. Nothing here calls a search API or an AI API.
 *
 * Safety: every string from a post is HTML-escaped; posts cannot inject markup, scripts or
 * links outside their https source list. An invalid post is skipped with a warning and never
 * stops the wave-forecast deploy. Posts dated after today (JST) are held until their date.
 * The hero picture is an abstract SVG generated here from the post's area, category and slug.
 */

const LOCAL_BLOG_SCHEMA = 'kanto-local-blog-post-v1';
const LOCAL_BLOG_SITE = 'https://kanto.rss7.net/';
const LOCAL_BLOG_AUTHOR = '関東サーファーKS 地域ブログ編集部';
const LOCAL_BLOG_MOTIFS = ['rings', 'bubbles', 'grid', 'sun', 'arches', 'waves'];

function localBlogConfig(string $root): array
{
    $raw = file_get_contents($root . '/config/local-blog.json');
    if ($raw === false) throw new RuntimeException('config/local-blog.json missing');
    $config = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($config) || ($config['schema_version'] ?? '') !== 'kanto-local-blog-config-v1') {
        throw new RuntimeException('config/local-blog.json has an unknown schema');
    }
    return $config;
}

function localBlogToday(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Tokyo')))->format('Y-m-d');
}

function localBlogLength(string $s): int
{
    return mb_strlen($s, 'UTF-8');
}

/** Returns a list of problems; an empty list means the post may be published. */
function localBlogValidate(mixed $post, string $fileName, array $config): array
{
    $e = [];
    if (!is_array($post)) return ['root must be a JSON object'];
    $allowed = ['schema_version', 'date', 'slug', 'area', 'category', 'title', 'description', 'lead', 'facts', 'sections', 'sources', 'art'];
    foreach (array_keys($post) as $key) {
        if (!in_array($key, $allowed, true)) $e[] = 'unknown field: ' . $key;
    }
    if (($post['schema_version'] ?? '') !== LOCAL_BLOG_SCHEMA) $e[] = 'schema_version must be ' . LOCAL_BLOG_SCHEMA;

    $date = $post['date'] ?? '';
    $dt = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
    if (!$dt || $dt->format('Y-m-d') !== $date) $e[] = 'date must be YYYY-MM-DD';
    $slug = $post['slug'] ?? '';
    if (!is_string($slug) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 60) {
        $e[] = 'slug must be lowercase ascii words joined by hyphens (max 60)';
    }
    if (is_string($date) && is_string($slug) && $fileName !== $date . '-' . $slug . '.json') {
        $e[] = 'file name must be ' . (is_string($date) ? $date : 'DATE') . '-' . (is_string($slug) ? $slug : 'SLUG') . '.json';
    }
    if (!is_string($post['area'] ?? null) || !isset($config['areas'][$post['area']])) $e[] = 'area must be one of: ' . implode(', ', array_keys($config['areas']));
    if (!is_string($post['category'] ?? null) || !isset($config['categories'][$post['category']])) $e[] = 'category must be one of: ' . implode(', ', array_keys($config['categories']));

    $text = static function (string $key, int $min, int $max) use ($post, &$e): void {
        $v = $post[$key] ?? null;
        if (!is_string($v) || trim($v) !== $v || localBlogLength($v) < $min || localBlogLength($v) > $max) {
            $e[] = "$key must be text of $min-$max characters without surrounding spaces";
        }
    };
    $text('title', 8, 60);
    $text('description', 40, 140);
    $text('lead', 40, 300);

    $bodyChars = localBlogLength((string)($post['lead'] ?? ''));
    $facts = $post['facts'] ?? [];
    if (!is_array($facts) || !array_is_list($facts) || count($facts) > 8) $e[] = 'facts must be a list of at most 8 items';
    else foreach ($facts as $i => $f) {
        if (!is_array($f) || array_keys($f) !== ['label', 'value'] || !is_string($f['label']) || !is_string($f['value'])
            || localBlogLength($f['label']) < 1 || localBlogLength($f['label']) > 12 || localBlogLength($f['value']) < 1 || localBlogLength($f['value']) > 120) {
            $e[] = "facts[$i] must be {label (1-12 chars), value (1-120 chars)}";
        }
    }
    $sections = $post['sections'] ?? null;
    if (!is_array($sections) || !array_is_list($sections) || count($sections) < 2 || count($sections) > 6) $e[] = 'sections must be a list of 2-6 items';
    else foreach ($sections as $i => $s) {
        if (!is_array($s) || array_keys($s) !== ['heading', 'paragraphs'] || !is_string($s['heading'])
            || localBlogLength($s['heading']) < 2 || localBlogLength($s['heading']) > 40
            || !is_array($s['paragraphs']) || !array_is_list($s['paragraphs']) || count($s['paragraphs']) < 1 || count($s['paragraphs']) > 6) {
            $e[] = "sections[$i] must be {heading (2-40 chars), paragraphs (1-6 texts)}";
            continue;
        }
        foreach ($s['paragraphs'] as $j => $p) {
            if (!is_string($p) || localBlogLength($p) < 20 || localBlogLength($p) > 420) $e[] = "sections[$i].paragraphs[$j] must be 20-420 characters";
            else $bodyChars += localBlogLength($p);
        }
    }
    if ($bodyChars < 600 || $bodyChars > 4000) $e[] = "lead + paragraphs must total 600-4000 characters (now $bodyChars)";

    $sources = $post['sources'] ?? null;
    if (!is_array($sources) || !array_is_list($sources) || count($sources) < 1 || count($sources) > 6) $e[] = 'sources must be a list of 1-6 items';
    else {
        $seen = [];
        foreach ($sources as $i => $s) {
            $ok = is_array($s) && array_keys($s) === ['title', 'publisher', 'url', 'checked']
                && is_string($s['title']) && localBlogLength($s['title']) >= 2 && localBlogLength($s['title']) <= 120
                && is_string($s['publisher']) && localBlogLength($s['publisher']) >= 2 && localBlogLength($s['publisher']) <= 60
                && is_string($s['url']) && localBlogSafeUrl($s['url'])
                && is_string($s['checked']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s['checked']);
            if (!$ok) { $e[] = "sources[$i] must be {title, publisher, url (https, no credentials), checked (YYYY-MM-DD)}"; continue; }
            if (isset($seen[$s['url']])) $e[] = "sources[$i] repeats a url";
            $seen[$s['url']] = true;
            if (is_string($date) && $s['checked'] > $date) $e[] = "sources[$i].checked is after the post date";
        }
    }
    if (isset($post['art'])) {
        if (!is_array($post['art']) || array_keys($post['art']) !== ['motif'] || !in_array($post['art']['motif'], LOCAL_BLOG_MOTIFS, true)) {
            $e[] = 'art must be {motif: ' . implode('|', LOCAL_BLOG_MOTIFS) . '}';
        }
    }

    // Body text is plain prose: no markup, no links (links belong in sources only).
    $all = [];
    array_walk_recursive($post, static function ($v, $k) use (&$all) { if (is_string($v) && $k !== 'url') $all[] = $v; });
    foreach ($all as $v) {
        if (preg_match('/https?:\/\/|www\.|<[a-z\/!]/i', $v)) { $e[] = 'text fields must not contain links or HTML'; break; }
    }
    foreach ($all as $v) {
        if (preg_match('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $v)) { $e[] = 'text fields contain control characters'; break; }
    }
    return $e;
}

function localBlogSafeUrl(string $url): bool
{
    if (strlen($url) > 400 || !preg_match('/^https:\/\/[^\s"<>\\\\]+$/', $url)) return false;
    $p = parse_url($url);
    return is_array($p) && ($p['scheme'] ?? '') === 'https' && !empty($p['host'])
        && !isset($p['user']) && !isset($p['pass']) && !isset($p['port'])
        && preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $p['host']);
}

/**
 * Load posts from several directories (main first, then the content branch).
 * Invalid, blocked, duplicate or future posts are skipped and reported in $warnings.
 * Returns posts newest first, keyed by "date-slug".
 */
function localBlogLoad(array $dirs, array $config, string $today, array &$warnings): array
{
    $posts = [];
    $slugs = [];
    if (($config['enabled'] ?? false) !== true) { $warnings[] = 'local blog disabled in config/local-blog.json'; return []; }
    $blocked = array_flip(array_map('strval', $config['blocked_slugs'] ?? []));
    foreach ($dirs as $dir) {
        if ($dir === '' || !is_dir($dir)) continue;
        $files = glob(rtrim($dir, '/') . '/*.json') ?: [];
        sort($files);
        foreach ($files as $file) {
            $name = basename($file);
            if (is_link($file) || filesize($file) > 64000) { $warnings[] = "$name: skipped (link or too large)"; continue; }
            try { $post = json_decode((string)file_get_contents($file), true, 16, JSON_THROW_ON_ERROR); }
            catch (JsonException $ex) { $warnings[] = "$name: invalid JSON (" . $ex->getMessage() . ')'; continue; }
            $problems = localBlogValidate($post, $name, $config);
            if ($problems !== []) { $warnings[] = "$name: skipped — " . implode('; ', $problems); continue; }
            if (isset($blocked[$post['slug']])) { $warnings[] = "$name: skipped (blocked_slugs)"; continue; }
            if ($post['date'] > $today) { $warnings[] = "$name: held until {$post['date']}"; continue; }
            if (isset($slugs[$post['slug']])) { $warnings[] = "$name: skipped (slug already published)"; continue; }
            $slugs[$post['slug']] = true;
            $posts[$post['date'] . '-' . $post['slug']] = $post;
        }
    }
    krsort($posts, SORT_STRING);
    return $posts;
}

function localBlogUrlPath(array $post): string
{
    return 'blog/' . $post['date'] . '-' . $post['slug'] . '/';
}

function localBlogDateLabel(string $date): string
{
    $d = new DateTimeImmutable($date, new DateTimeZone('Asia/Tokyo'));
    $w = ['日', '月', '火', '水', '木', '金', '土'][(int)$d->format('w')];
    return $d->format('Y年n月j日') . '（' . $w . '）';
}

/** Deterministic pseudo-random numbers from the slug, so the same post always gets the same art. */
function localBlogRng(string $seed): Closure
{
    $state = hexdec(substr(hash('sha256', $seed), 0, 8)) ?: 1;
    return static function (int $min, int $max) use (&$state): int {
        $state = ($state * 1103515245 + 12345) % 2147483648;
        return $min + ($state % ($max - $min + 1));
    };
}

/** Abstract SVG hero (1200×630). Palette follows the region, shapes follow the category. */
function localBlogSvg(array $post, array $config, string $idSuffix = '', bool $animate = true): string
{
    $palettes = [
        '湘南' => ['#0b3a4a', '#1d6f7a', '#f2a07b', '#ffd9a8'],
        '茨城' => ['#14213d', '#2a4d8f', '#e8b04b', '#f6e3b4'],
        '千葉北' => ['#06303a', '#0f7c84', '#7fd3c6', '#e9fbf7'],
        '千葉南' => ['#2a1a3d', '#7a3f6b', '#f08a5d', '#fde2c8'],
        '関東' => ['#0b2533', '#24566b', '#9ad0d8', '#f4f1e8'],
    ];
    $region = (string)$config['areas'][$post['area']]['region'];
    [$c1, $c2, $c3, $c4] = $palettes[$region] ?? $palettes['関東'];
    $motif = $post['art']['motif'] ?? ['event' => 'rings', 'gourmet' => 'bubbles', 'town' => 'grid', 'season' => 'sun', 'culture' => 'arches', 'ocean' => 'waves'][$post['category']];
    $r = localBlogRng($post['date'] . $post['slug']);
    $id = 'lb' . substr(hash('sha256', $post['slug'] . $idSuffix), 0, 8);
    $shapes = '';
    switch ($motif) {
        case 'rings':
            for ($i = 0; $i < 4; $i++) {
                $cx = $r(150, 1050); $cy = $r(120, 500); $rad = $r(60, 200);
                for ($k = 0; $k < 3; $k++) $shapes .= sprintf('<circle cx="%d" cy="%d" r="%d" fill="none" stroke="%s" stroke-width="%d" opacity="%.2f"/>', $cx, $cy, $rad + $k * 26, $k % 2 ? $c4 : $c3, 2 + $k, 0.55 - $k * 0.14);
            }
            break;
        case 'bubbles':
            for ($i = 0; $i < 9; $i++) $shapes .= sprintf('<circle cx="%d" cy="%d" r="%d" fill="%s" opacity="%.2f"/>', $r(80, 1120), $r(80, 560), $r(40, 170), $i % 3 ? $c3 : $c4, $r(15, 45) / 100);
            break;
        case 'grid':
            for ($i = 0; $i < 14; $i++) $shapes .= sprintf('<rect x="%d" y="%d" width="%d" height="%d" rx="14" fill="%s" opacity="%.2f"/>', $r(40, 1040), $r(40, 480), $r(60, 200), $r(40, 140), $i % 2 ? $c3 : $c4, $r(12, 40) / 100);
            for ($x = 100; $x < 1200; $x += 100) $shapes .= sprintf('<line x1="%d" y1="0" x2="%d" y2="630" stroke="%s" stroke-width="1" opacity=".18"/>', $x, $x, $c4);
            break;
        case 'sun':
            $cx = $r(300, 900);
            $shapes .= sprintf('<circle cx="%d" cy="%d" r="%d" fill="%s" opacity=".85"/>', $cx, $r(200, 300), $r(110, 160), $c3);
            for ($k = 0; $k < 4; $k++) $shapes .= sprintf('<path d="M0 %1$d C300 %2$d 900 %3$d 1200 %1$d L1200 630 L0 630Z" fill="%4$s" opacity="%5$.2f"/>', 420 + $k * 50, 380 + $k * 50 + $r(-30, 30), 470 + $k * 50 + $r(-30, 30), $k % 2 ? $c2 : $c1, 0.55 + $k * 0.1);
            break;
        case 'arches':
            for ($i = 0; $i < 7; $i++) { $x = 80 + $i * 160 + $r(-20, 20); $h = $r(180, 420); $w = $r(70, 120); $shapes .= sprintf('<path d="M%d 630 V%d A%d %d 0 0 1 %d %d V630" fill="none" stroke="%s" stroke-width="%d" opacity="%.2f"/>', $x, 630 - $h, $w / 2, $w / 2, $x + $w, 630 - $h, $i % 2 ? $c3 : $c4, $r(3, 8), $r(35, 75) / 100); }
            break;
        default: // waves
            for ($k = 0; $k < 6; $k++) { $y = 200 + $k * 70; $shapes .= sprintf('<path d="M0 %d C200 %d 400 %d 600 %d S1000 %d 1200 %d" fill="none" stroke="%s" stroke-width="%d" stroke-linecap="round" opacity="%.2f"/>', $y, $y - $r(40, 90), $y + $r(40, 90), $y, $y - $r(40, 90), $y, $k % 2 ? $c3 : $c4, $r(3, 10), 0.3 + $k * 0.1); }
    }
    $dots = '';
    for ($i = 0; $i < 18; $i++) $dots .= sprintf('<circle cx="%d" cy="%d" r="%d" fill="%s" opacity=".5"/>', $r(10, 1190), $r(10, 620), $r(2, 5), $c4);
    $label = $config['areas'][$post['area']]['name'] . '｜' . $config['categories'][$post['category']];
    return '<svg class="ks-lb-art' . ($animate ? ' ks-lb-animate' : '') . '" viewBox="0 0 1200 630" role="img" aria-labelledby="' . $id . 't" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg">'
        . '<title id="' . $id . 't">' . localBlogH('イメージ図（抽象）：' . $label) . '</title>'
        . '<defs><linearGradient id="' . $id . 'g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $c1 . '"/><stop offset="1" stop-color="' . $c2 . '"/></linearGradient></defs>'
        . '<rect width="1200" height="630" fill="url(#' . $id . 'g)"/>'
        . '<g class="ks-lb-float">' . $shapes . '</g><g class="ks-lb-twinkle">' . $dots . '</g></svg>';
}

function localBlogStyles(): string
{
    return '<style id="ks-local-blog-styles">'
        . '.ks-lb-hero{margin:0 0 26px;border-radius:14px;overflow:hidden;aspect-ratio:1200/630;background:#0b2533}.ks-lb-art{display:block;width:100%;height:100%}'
        . '@media(prefers-reduced-motion:no-preference){.ks-lb-animate .ks-lb-float{animation:ks-lb-float 14s ease-in-out infinite alternate;transform-origin:center}.ks-lb-animate .ks-lb-twinkle{animation:ks-lb-twinkle 6s ease-in-out infinite alternate}}'
        . '@keyframes ks-lb-float{from{transform:translate(-10px,4px)}to{transform:translate(10px,-6px)}}@keyframes ks-lb-twinkle{from{opacity:.45}to{opacity:1}}'
        . '.ks-lb-meta{display:flex;flex-wrap:wrap;gap:8px 14px;margin:0 0 18px;color:#9fc2cc;font:12px/1.6 system-ui,sans-serif}.ks-lb-chip{border:1px solid rgba(183,236,242,.35);border-radius:99px;padding:2px 10px;color:#e1ebee}'
        . '.ks-lb-facts{display:grid;grid-template-columns:max-content 1fr;gap:6px 18px;margin:22px 0;padding:16px 18px;border:1px solid rgba(183,236,242,.22);border-radius:10px;background:rgba(5,29,40,.25)}.ks-lb-facts dt{color:#9fc2cc;font:12px/1.8 system-ui,sans-serif}.ks-lb-facts dd{margin:0;color:#eaf4f6;font:14px/1.8 system-ui,sans-serif}'
        . '.ks-lb-body h2{font-size:clamp(20px,3vw,28px);margin:34px 0 12px}.ks-lb-sources ol{padding-left:1.3em}.ks-lb-sources li{font-size:13px}.ks-lb-note{font-size:12px!important;color:#9fc2cc!important}'
        . '.ks-lb-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:18px;margin:26px 0;padding:0;list-style:none}.ks-lb-card a{display:block;height:100%;text-decoration:none;border:1px solid rgba(183,236,242,.2);border-radius:12px;overflow:hidden;background:rgba(5,29,40,.25)}.ks-lb-card a:hover{border-color:rgba(183,236,242,.6)}'
        . '.ks-lb-card .ks-lb-thumb{aspect-ratio:1200/630}.ks-lb-card-body{padding:12px 14px 16px}.ks-lb-card h3{color:#eaf4f6;font-size:16px;margin:4px 0 6px}.ks-lb-card p{margin:0;font-size:12px!important;line-height:1.7!important}'
        . '.ks-lb-related{margin-top:40px}@media(max-width:720px){.ks-lb-facts{grid-template-columns:1fr}.ks-lb-facts dd{margin-bottom:6px}}'
        . '</style>';
}

function localBlogCard(array $post, array $config): string
{
    $area = $config['areas'][$post['area']];
    return '<li class="ks-lb-card"><a href="/' . localBlogH(localBlogUrlPath($post)) . '">'
        . '<div class="ks-lb-thumb">' . localBlogSvg($post, $config, 'card', false) . '</div>'
        . '<div class="ks-lb-card-body"><p class="ks-lb-meta"><time datetime="' . localBlogH($post['date']) . '">' . localBlogH(localBlogDateLabel($post['date'])) . '</time><span class="ks-lb-chip">' . localBlogH($area['name']) . '</span><span class="ks-lb-chip">' . localBlogH($config['categories'][$post['category']]) . '</span></p>'
        . '<h3>' . localBlogH($post['title']) . '</h3><p>' . localBlogH($post['description']) . '</p></div></a></li>';
}

/** @return array{title:string,description:string,heading:string,body:string,extra_head:string,lead_nav:string} */
function localBlogArticle(array $post, array $all, array $config): array
{
    $area = $config['areas'][$post['area']];
    $cat = $config['categories'][$post['category']];
    $url = LOCAL_BLOG_SITE . localBlogUrlPath($post);
    $body = '<figure class="ks-lb-hero">' . localBlogSvg($post, $config) . '</figure>'
        . '<p class="ks-lb-meta"><time datetime="' . localBlogH($post['date']) . '">' . localBlogH(localBlogDateLabel($post['date'])) . '</time><span class="ks-lb-chip">' . localBlogH($area['region'] . '・' . $area['name']) . '</span><span class="ks-lb-chip">' . localBlogH($cat) . '</span><span>' . LOCAL_BLOG_AUTHOR . '</span></p>'
        . '<div class="ks-lb-body"><p class="ks-lead">' . localBlogH($post['lead']) . '</p>';
    if (($post['facts'] ?? []) !== []) {
        $body .= '<dl class="ks-lb-facts">';
        foreach ($post['facts'] as $f) $body .= '<dt>' . localBlogH($f['label']) . '</dt><dd>' . localBlogH($f['value']) . '</dd>';
        $body .= '</dl>';
    }
    foreach ($post['sections'] as $s) {
        $body .= '<h2>' . localBlogH($s['heading']) . '</h2>';
        foreach ($s['paragraphs'] as $p) $body .= '<p>' . localBlogH($p) . '</p>';
    }
    $body .= '</div><section class="ks-lb-sources" aria-labelledby="ks-lb-sources-h"><h2 id="ks-lb-sources-h">出典</h2><ol>';
    foreach ($post['sources'] as $s) {
        $body .= '<li><a href="' . localBlogH($s['url']) . '" target="_blank" rel="noopener noreferrer nofollow">' . localBlogH($s['title']) . '</a>（' . localBlogH($s['publisher']) . '、' . localBlogH($s['checked']) . '確認）</li>';
    }
    $body .= '</ol><p class="ks-lb-note">記事の内容は各出典の確認日時点のものです。日時・料金・内容は変わることがあるため、お出かけ前に必ず公式情報をご確認ください。誤りに気づかれた場合は<a href="/contact/">お問い合わせ</a>からお知らせください。</p></section>';
    if ($post['area'] !== 'kanto') {
        $body .= '<p><a class="back-home" href="/spots/' . localBlogH($post['area']) . '/">' . localBlogH($area['name']) . 'の波予報を見る →</a> <a class="back-home" href="/guides/' . localBlogH($post['area']) . '/">' . localBlogH($area['name']) . 'のサーフガイド →</a></p>';
    }
    $related = array_slice(array_values(array_filter($all, static fn($p) => $p['slug'] !== $post['slug'] && ($p['area'] === $post['area'] || $p['category'] === $post['category']))), 0, 3);
    if ($related !== []) {
        $body .= '<section class="ks-lb-related"><h2>あわせて読みたい</h2><ul class="ks-lb-list">';
        foreach ($related as $p) $body .= localBlogCard($p, $config);
        $body .= '</ul></section>';
    }
    $jsonLd = [
        '@context' => 'https://schema.org', '@type' => 'BlogPosting',
        'headline' => $post['title'], 'description' => $post['description'],
        'datePublished' => $post['date'] . 'T06:00:00+09:00', 'dateModified' => $post['date'] . 'T06:00:00+09:00',
        'author' => ['@type' => 'Organization', 'name' => LOCAL_BLOG_AUTHOR],
        'publisher' => ['@type' => 'Organization', 'name' => '関東サーファーKS', 'url' => LOCAL_BLOG_SITE],
        'mainEntityOfPage' => $url, 'inLanguage' => 'ja',
        'about' => ['@type' => 'Place', 'name' => $area['region'] . ' ' . $area['name']],
    ];
    $title = $post['title'] . '｜関東サーファーKS 地域ブログ';
    $extraHead = localBlogStyles() . localBlogOgp($title, $post['description'], $url, 'article')
        . '<script type="application/ld+json">' . json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
    return [
        'title' => $title,
        'description' => $post['description'],
        'heading' => $post['title'],
        'body' => $body,
        'extra_head' => $extraHead,
        'lead_nav' => '<nav class="back-home" aria-label="パンくず"><a href="/">ホーム</a> › <a href="/blog/">地域ブログ</a></nav>',
    ];
}

function localBlogIndex(array $posts, array $config): array
{
    $title = '関東の海辺の地域ブログ｜湘南・茨城・千葉の話題｜関東サーファーKS';
    $description = '鵠沼・由比ヶ浜・大洗・鹿嶋・片貝・一宮・太東・御宿・鴨川など、関東のサーフスポット周辺の地域イベント、グルメ、街の話題を毎日お届けします。';
    $body = '<p class="ks-lead">波の情報だけでなく、海のまわりの街の話題も。関東サーファーKSの9地点を中心に、地域のイベント、グルメ、季節の便り、海の取り組みを、公式情報などの出典を確かめて毎日ひとつお届けします。</p>';
    if ($posts === []) {
        $body .= '<p>最初の記事を準備しています。</p>';
    } else {
        $body .= '<ul class="ks-lb-list">';
        foreach (array_slice($posts, 0, 60) as $p) $body .= localBlogCard($p, $config);
        $body .= '</ul>';
    }
    $body .= '<p class="ks-lb-note">各記事の内容は出典の確認日時点のものです。お出かけ前に公式情報をご確認ください。</p>';
    return [
        'title' => $title, 'description' => $description, 'heading' => '関東の海辺の地域ブログ', 'body' => $body,
        'extra_head' => localBlogStyles() . localBlogOgp($title, $description, LOCAL_BLOG_SITE . 'blog/', 'website'),
        'lead_nav' => '<a class="back-home" href="/">← ホームへ</a>',
    ];
}

function localBlogOgp(string $title, string $description, string $url, string $type): string
{
    $out = '';
    foreach (['og:title' => $title, 'og:description' => $description, 'og:url' => $url, 'og:type' => $type, 'og:site_name' => '関東サーファーKS', 'og:locale' => 'ja_JP'] as $k => $v) {
        $out .= '<meta property="' . $k . '" content="' . localBlogH($v) . '">';
    }
    return $out;
}

function localBlogH(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}
