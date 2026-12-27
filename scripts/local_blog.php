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
 * The hero picture is an SVG illustration drawn in local_blog_art.php from the post's spot
 * (landmark silhouette), category (scene and motif) and slug. No photos, no image APIs.
 */

require_once __DIR__ . '/local_blog_art.php';

const LOCAL_BLOG_SCHEMA = 'kanto-local-blog-post-v1';
const LOCAL_BLOG_SITE = 'https://kanto.rss7.net/';
const LOCAL_BLOG_AUTHOR = '関東サーファーKS 地域ブログ編集部';

function localBlogConfig(string $root): array
{
    $raw = file_get_contents($root . '/config/local-blog.json');
    if ($raw === false) throw new RuntimeException('config/local-blog.json missing');
    $config = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($config) || ($config['schema_version'] ?? '') !== 'kanto-local-blog-config-v1') {
        throw new RuntimeException('config/local-blog.json has an unknown schema');
    }
    foreach ($config['areas'] as $key => $area) {
        $slug = $config['regions'][$area['region']] ?? null;
        if ($key !== 'kanto' && (!is_string($slug) || !preg_match('/^[a-z][a-z-]{1,30}$/', $slug))) {
            throw new RuntimeException("config/local-blog.json: area $key has no region tag");
        }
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
    $allowed = ['schema_version', 'date', 'slug', 'area', 'category', 'title', 'description', 'lead', 'facts', 'sections', 'sources', 'art', 'place'];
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
        $art = $post['art'];
        $motifs = array_merge(LOCAL_BLOG_ART_MOTIFS, array_keys(LOCAL_BLOG_LEGACY_MOTIFS));
        if (!is_array($art) || $art === [] || array_diff(array_keys($art), ['motif', 'scene']) !== []
            || (isset($art['motif']) && !in_array($art['motif'], $motifs, true))
            || (isset($art['scene']) && !in_array($art['scene'], LOCAL_BLOG_SCENES, true))) {
            $e[] = 'art must be {motif?: ' . implode('|', LOCAL_BLOG_ART_MOTIFS) . ', scene?: ' . implode('|', LOCAL_BLOG_SCENES) . '}';
        }
    }
    if (isset($post['place'])) {
        $place = $post['place'];
        $pkeys = is_array($place) ? array_keys($place) : [];
        if (!is_array($place) || !isset($place['name'], $place['query']) || array_diff($pkeys, ['name', 'query', 'zoom']) !== []
            || !is_string($place['name']) || trim($place['name']) !== $place['name'] || preg_match('/[\r\n]/', $place['name'])
            || localBlogLength($place['name']) < 1 || localBlogLength($place['name']) > 40
            || !is_string($place['query']) || trim($place['query']) !== $place['query'] || preg_match('/[\r\n]/', $place['query'])
            || localBlogLength($place['query']) < 2 || localBlogLength($place['query']) > 120
            || (isset($place['zoom']) && (!is_int($place['zoom']) || $place['zoom'] < 14 || $place['zoom'] > 20))) {
            $e[] = 'place must be {name (1-40 chars), query (2-120 chars), zoom?: 14-20}';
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

/** Illustrated SVG hero (1200×630): see local_blog_art.php. */
function localBlogSvg(array $post, array $config, string $idSuffix = '', bool $animate = true): string
{
    return localBlogArt($post, $config, $idSuffix, $animate);
}

function localBlogStyles(): string
{
    return '<style id="ks-local-blog-styles">'
        . '.ks-lb-hero{margin:0 0 26px;border-radius:14px;overflow:hidden;aspect-ratio:1200/630;background:#0b2533}.ks-lb-art{display:block;width:100%;height:100%}.ks-lb-photo{display:block;width:100%;height:100%;object-fit:cover}.ks-lb-hero-note{margin:-20px 0 22px!important;color:#8fb3bd!important;font:10px/1.5 system-ui,sans-serif!important;letter-spacing:.02em}'
        . '@media(prefers-reduced-motion:no-preference){.ks-lb-animate .ks-lb-float{animation:ks-lb-float 14s ease-in-out infinite alternate;transform-origin:center}.ks-lb-animate .ks-lb-twinkle{animation:ks-lb-twinkle 3.2s ease-in-out infinite alternate}.ks-lb-animate .ks-lb-shimmer{animation:ks-lb-shimmer 7s ease-in-out infinite alternate}.ks-lb-animate .ks-lb-pulse{animation:ks-lb-twinkle 2.4s ease-in-out infinite alternate}.ks-lb-animate .ks-lb-blink{animation:ks-lb-twinkle 1.2s steps(2) infinite}.ks-lb-animate .ks-lb-spin{animation:ks-lb-spin 9s linear infinite}.ks-lb-animate .ks-lb-steam{animation:ks-lb-steam 4s ease-in-out infinite alternate}}'
        . '@keyframes ks-lb-float{from{transform:translate(-10px,4px)}to{transform:translate(10px,-6px)}}@keyframes ks-lb-twinkle{from{opacity:.45}to{opacity:1}}@keyframes ks-lb-shimmer{from{transform:translateX(-14px)}to{transform:translateX(14px)}}@keyframes ks-lb-spin{to{transform:rotate(360deg)}}@keyframes ks-lb-steam{from{transform:translateY(4px);opacity:.35}to{transform:translateY(-8px);opacity:.8}}'
        . '.ks-lb-meta{display:flex;flex-wrap:wrap;gap:8px 14px;margin:0 0 18px;color:#9fc2cc;font:12px/1.6 system-ui,sans-serif}.ks-lb-chip{border:1px solid rgba(183,236,242,.35);border-radius:99px;padding:2px 10px;color:#e1ebee}'
        . '.ks-lb-facts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:22px 0;padding:12px;border:1px solid rgba(183,236,242,.22);border-radius:14px;background:rgba(5,29,40,.45)}.ks-lb-facts::before{content:"おでかけデータ";grid-column:1/-1;font:700 12px/1.4 system-ui,sans-serif;letter-spacing:.14em;color:#e8dcc4;padding:0 2px 6px;border-bottom:1px solid rgba(183,236,242,.22)}.ks-lb-facts div{background:rgba(6,18,32,.82);border:1px solid rgba(183,236,242,.22);border-left:3px solid #f28060;border-radius:10px;padding:10px 12px;display:flex;flex-direction:column;gap:6px;min-width:0}.ks-lb-facts div:last-child:nth-child(odd){grid-column:1/-1}.ks-lb-facts dt{display:inline-block;width:fit-content;padding:2px 9px;border-radius:999px;background:rgba(45,100,112,.55);color:#e8dcc4;font:700 12px/1.45 system-ui,sans-serif;letter-spacing:.03em}.ks-lb-facts dd{margin:0;color:#eaf4f6;font:15px/1.62 system-ui,sans-serif;font-variant-numeric:tabular-nums;overflow-wrap:anywhere}'
        . '.ks-lb-map{margin:16px 0 22px;display:flex;flex-direction:column;gap:10px}.ks-lb-map iframe{display:block;width:100%;height:320px;border:1px solid rgba(183,236,242,.28);border-radius:12px;background:#061220}.ks-lb-map-go{display:flex;align-items:center;justify-content:center;gap:7px;width:100%;min-height:48px;padding:10px 16px;border-radius:10px;background:#f28060;color:#fff!important;font:700 15px/1.4 system-ui,sans-serif;text-decoration:none;text-align:center;box-sizing:border-box}.ks-lb-map-go:hover{opacity:.92}'
        . '.ks-lb-body h2{font-size:clamp(20px,3vw,28px);margin:34px 0 12px}.ks-lb-sources ol{padding-left:1.3em}.ks-lb-sources li{font-size:13px}.ks-lb-note{font-size:12px!important;color:#9fc2cc!important}'
        . '.ks-lb-writer{display:flex;align-items:flex-start;gap:16px;margin:28px 0;padding:18px;border:1px solid rgba(239,179,204,.35);border-radius:14px;background:rgba(10,31,48,.45)}.ks-lb-writer__avatar{display:block;position:relative;flex:0 0 80px;width:80px;height:80px;overflow:hidden;border-radius:50%;border:2px solid #efb3cc}.ks-lb-writer__avatar img{position:absolute;width:250%;max-width:none;height:auto;left:-55%;top:0;display:block}.ks-lb-writer__copy{flex:1;min-width:0}.ks-lb-writer .ks-lb-writer__label{font:12px/1.5 system-ui,sans-serif;color:#efb3cc;margin:0 0 5px}.ks-lb-writer h2{font-size:19px;line-height:1.4;margin:0 0 5px}.ks-lb-writer .ks-lb-writer__role{font-size:12px;line-height:1.6;color:#c5dce4;margin:0 0 8px}.ks-lb-writer .ks-lb-writer__bio{font-size:13px;line-height:1.7;margin:0 0 8px}.ks-lb-writer a{color:#efb3cc}.ks-lb-writer a:focus-visible{outline:2px solid #efb3cc;outline-offset:3px}@media(max-width:420px){.ks-lb-writer{gap:12px;padding:14px}.ks-lb-writer__avatar{flex-basis:68px;width:68px;height:68px}}'
        . localBlogCardCss()
        . localBlogFilterCss()
        . '.ks-lb-related{margin-top:40px}@media(max-width:720px){.ks-lb-facts{grid-template-columns:1fr;gap:8px;padding:10px}}'
        . '</style>';
}

/** Region tag for a post: one of the four coast regions (shonan…), or '' for kanto-wide posts. */
function localBlogRegionSlug(array $post, array $config): string
{
    return (string)($config['regions'][$config['areas'][$post['area']]['region']] ?? '');
}

/**
 * One card: picture + date, region tag, category and title (+ summary on wide screens).
 * The picture is the post's generated image when the build found one (`_hero`), else its SVG.
 * The same markup is used on /blog/, under articles, and in the region block on spot/guide pages.
 * The region block passes $withImage = false: spot/guide pages carry no <img> (image-rights rule), so they keep the SVG.
 */
function localBlogCard(array $post, array $config, string $idSuffix = 'card', bool $withSummary = true, bool $withImage = true): string
{
    $area = $config['areas'][$post['area']];
    $region = localBlogRegionSlug($post, $config);
    return '<li class="ks-lb-card"' . ($region !== '' ? ' data-region="' . localBlogH($region) . '"' : '') . '><a href="/' . localBlogH(localBlogUrlPath($post)) . '">'
        . '<div class="ks-lb-thumb">' . ($withImage && isset($post['_hero']['width'], $post['_hero']['height'])
            ? '<img src="/' . localBlogH(localBlogUrlPath($post)) . 'hero.webp" width="' . (int)$post['_hero']['width'] . '" height="' . (int)$post['_hero']['height'] . '" alt="" loading="lazy" decoding="async">'
            : localBlogSvg($post, $config, $idSuffix, false)) . '</div>'
        . '<div class="ks-lb-card-body"><div class="ks-lb-card-meta"><time datetime="' . localBlogH($post['date']) . '">' . localBlogH(localBlogDateLabel($post['date'])) . '</time>'
        . '<span class="ks-lb-tag">#' . localBlogH($area['region']) . '</span><span class="ks-lb-tag">' . localBlogH($config['categories'][$post['category']]) . '</span></div>'
        . '<h3>' . localBlogH($post['title']) . '</h3>'
        . ($withSummary ? '<p class="ks-lb-card-desc">' . localBlogH($post['description']) . '</p>' : '')
        . '</div></a></li>';
}

/** Card list layout: three columns with the picture on top; on phones, picture left and text right. */
function localBlogCardCss(): string
{
    return '.ks-lb-list{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px;margin:22px 0;padding:0;list-style:none}'
        . '.ks-lb-card{margin:0;padding:0;min-width:0}.ks-lb-card a{display:flex;flex-direction:column;height:100%;text-decoration:none;border:1px solid rgba(183,236,242,.22);border-radius:12px;overflow:hidden;background:rgba(5,29,40,.45);color:#eaf4f6}.ks-lb-card a:hover,.ks-lb-card a:focus-visible{border-color:rgba(183,236,242,.7)}'
        . '.ks-lb-thumb{position:relative;aspect-ratio:1200/630;background:#0b2533;overflow:hidden}.ks-lb-thumb svg,.ks-lb-thumb img{position:absolute;inset:0;display:block;width:100%;height:100%}.ks-lb-thumb img{object-fit:cover}'
        . '.ks-lb-card-body{padding:12px 14px 16px;min-width:0}.ks-lb-card-meta{display:flex;flex-wrap:wrap;align-items:center;gap:4px 8px;color:#9fc2cc;font:11px/1.6 system-ui,sans-serif}'
        . '.ks-lb-tag{border:1px solid rgba(183,236,242,.35);border-radius:99px;padding:0 8px;color:#e1ebee}'
        . '.ks-lb-card h3{margin:6px 0 6px;color:#eaf4f6;font-size:16px;line-height:1.5;font-weight:700}'
        . '.ks-lb-card .ks-lb-card-desc{margin:0;color:#9fc2cc!important;font:12px/1.7 system-ui,sans-serif!important;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}'
        . '@media(max-width:720px){.ks-lb-list{grid-template-columns:1fr;gap:10px}.ks-lb-card a{flex-direction:row;align-items:stretch}.ks-lb-thumb{flex:0 0 40%;aspect-ratio:auto;min-height:96px}.ks-lb-card-body{flex:1;padding:8px 10px}.ks-lb-card h3{margin:4px 0 0;font-size:14px;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}.ks-lb-card .ks-lb-card-desc{display:none}}';
}

/** /blog/ region filter without JavaScript: /blog/#shonan etc. hides the other regions' cards. */
function localBlogFilterCss(): string
{
    $css = '.ks-lb-anchor{display:block;position:relative;top:-80px}.ks-lb-filter{display:flex;flex-wrap:wrap;gap:8px;margin:22px 0 0}.ks-lb-filter a{border:1px solid rgba(183,236,242,.35);border-radius:99px;padding:6px 14px;color:#e1ebee;text-decoration:none;font:13px/1.4 system-ui,sans-serif}'
        . '.ks-lb-filter a[href="#all"]{background:rgba(127,211,198,.18);border-color:#7fd3c6}';
    foreach (['shonan', 'ibaraki', 'chiba-north', 'chiba-south'] as $r) {
        $css .= '#' . $r . ':target~.ks-lb-list .ks-lb-card:not([data-region="' . $r . '"]){display:none}'
            . '#' . $r . ':target~.ks-lb-filter a[href="#' . $r . '"]{background:rgba(127,211,198,.18);border-color:#7fd3c6}'
            . '#' . $r . ':target~.ks-lb-filter a[href="#all"]{background:none;border-color:rgba(183,236,242,.35)}'
            . '#' . $r . ':target~.ks-lb-empty-' . $r . '{display:block}';
    }
    return $css . '.ks-lb-empty{display:none;color:#9fc2cc}';
}

/**
 * Block shown just before the footer of a spot (波情報) or guide page: the newest posts from
 * that spot's region as picture cards. Wrapped in markers so the live site can swap it hourly.
 * Fewer than 3 regional posts are topped up with the newest posts from other areas.
 */
function localBlogRegionBlock(array $posts, array $config, string $area, int $limit = 3): string
{
    $start = '<!-- ks-region-blog:start -->';
    $end = '<!-- ks-region-blog:end -->';
    if (!isset($config['areas'][$area]) || $posts === []) return $start . $end;
    $regionName = (string)$config['areas'][$area]['region'];
    $region = (string)($config['regions'][$regionName] ?? '');
    $mine = array_values(array_filter($posts, static fn($p) => $region !== '' && localBlogRegionSlug($p, $config) === $region));
    $others = array_values(array_filter($posts, static fn($p) => !in_array($p, $mine, true)));
    $picked = array_slice(array_merge($mine, $others), 0, $limit);
    $heading = $mine !== [] ? $regionName . 'エリアの地域ブログ' : '関東の地域ブログ';
    $cards = '';
    foreach ($picked as $p) $cards .= localBlogCard($p, $config, 'rb', false, false);
    $more = $mine !== [] ? '<a class="ks-rb-more" href="/blog/#' . localBlogH($region) . '">' . localBlogH($regionName) . 'の記事をもっと見る →</a>' : '<a class="ks-rb-more" href="/blog/">地域ブログをもっと見る →</a>';
    return $start . '<section class="ks-rb" aria-labelledby="ks-rb-h"><style>'
        . '.ks-rb{box-sizing:border-box;width:min(calc(100% - 24px),1120px);margin:44px auto 28px;padding:22px 20px 20px;border:1px solid rgba(183,236,242,.22);border-radius:16px;background:#0b2533;color:#eaf4f6;font-family:system-ui,sans-serif}'
        . '.ks-rb-eyebrow{margin:0;color:#7fd3c6;font:700 11px/1.5 system-ui,sans-serif;letter-spacing:.14em}.ks-rb h2{margin:4px 0 0;color:#eaf4f6;font-size:clamp(18px,3vw,24px);line-height:1.4;font-weight:700}'
        . '.ks-rb-more{display:inline-block;margin-top:4px;color:#eaf4f6;text-decoration:none;border-bottom:1px solid rgba(183,236,242,.45);font-size:13px}'
        . '@media(max-width:720px){.ks-rb{width:calc(100% - 16px);padding:16px 12px}}'
        . localBlogCardCss()
        . '</style><p class="ks-rb-eyebrow">LOCAL BLOG</p><h2 id="ks-rb-h">' . localBlogH($heading) . '</h2><ul class="ks-lb-list">' . $cards . '</ul>' . $more . '</section>' . $end;
}

/** Puts the region block right before the page's site footer (replacing an older block). */
function localBlogInsertRegionBlock(string $html, string $block): string
{
    $html = preg_replace('/<!-- ks-region-blog:start -->.*?<!-- ks-region-blog:end -->/s', '', $html) ?? $html;
    $needle = '<footer class="site-footer">';
    if (substr_count($html, $needle) !== 1) throw new RuntimeException('expected exactly one site footer');
    return str_replace($needle, $block . $needle, $html);
}

/** @return array{title:string,description:string,heading:string,body:string,extra_head:string,lead_nav:string} */
/**
 * A generated hero image for a post, if one passed validation: the post directories'
 * sibling images/ folder holds {date}-{slug}.webp (see scripts/local_blog_image.php).
 * Returns ['file', 'width', 'height'] or null (the SVG is used).
 */
function localBlogHeroImage(array $postDirs, array $post): ?array
{
    require_once __DIR__ . '/local_blog_image.php';
    $id = $post['date'] . '-' . $post['slug'];
    foreach ($postDirs as $dir) {
        if ($dir === '') continue;
        $file = dirname(rtrim($dir, '/')) . '/images/' . $id . '.webp';
        $size = localBlogImageValid($file);
        if ($size !== null) return ['file' => $file] + $size;
    }
    return null;
}

function localBlogRenderMap(array $post, string $mapsKey): string
{
    $place = $post['place'] ?? null;
    if (!is_array($place) || !isset($place['name'], $place['query'])) return '';
    $q = rawurlencode((string)$place['query']);
    $zoom = (int)($place['zoom'] ?? 18);
    $dirUrl = 'https://www.google.com/maps/dir/?api=1&destination=' . $q;
    $iframe = '';
    if ($mapsKey !== '' && preg_match('/^[A-Za-z0-9_-]{20,100}$/', $mapsKey)) {
        $embedUrl = 'https://www.google.com/maps/embed/v1/place?key=' . rawurlencode($mapsKey)
            . '&q=' . $q . '&maptype=satellite&zoom=' . $zoom . '&language=ja&region=JP';
        $iframe = '<iframe src="' . localBlogH($embedUrl) . '" width="100%" height="320" style="border:0" allowfullscreen'
            . ' loading="lazy" referrerpolicy="strict-origin-when-cross-origin"'
            . ' title="' . localBlogH($place['name']) . 'の航空写真マップ"></iframe>';
    }
    $btn = '<a class="ks-lb-map-go" href="' . localBlogH($dirUrl) . '" target="_blank"'
        . ' rel="nofollow noopener noreferrer">🚗 ' . localBlogH($place['name']) . 'へ行く</a>';
    return '<div class="ks-lb-map">' . $iframe . $btn . '</div>';
}

function localBlogArticle(array $post, array $all, array $config, ?array $image = null, ?string $mapsKey = null): array
{
    $area = $config['areas'][$post['area']];
    $cat = $config['categories'][$post['category']];
    $url = LOCAL_BLOG_SITE . localBlogUrlPath($post);
    $key = $mapsKey === null ? trim((string)(getenv('KS_GUIDE_MAPS_BROWSER_KEY') ?: '')) : trim($mapsKey);
    $hero = $image === null
        ? '<figure class="ks-lb-hero">' . localBlogSvg($post, $config) . '</figure>'
        : '<figure class="ks-lb-hero"><img class="ks-lb-photo" src="hero.webp" width="' . (int)$image['width'] . '" height="' . (int)$image['height']
            . '" alt="' . localBlogH('イメージイラスト：' . $area['name'] . 'の海辺（' . $cat . '）') . '" decoding="async"></figure>'
            . '<p class="ks-lb-hero-note">イメージイラスト（AIで作成。実在の人物・店舗ではありません）</p>';
    $body = $hero
        . '<p class="ks-lb-meta"><time datetime="' . localBlogH($post['date']) . '">' . localBlogH(localBlogDateLabel($post['date'])) . '</time><span class="ks-lb-chip">' . localBlogH($area['region'] . '・' . $area['name']) . '</span><span class="ks-lb-chip">' . localBlogH($cat) . '</span><span>' . LOCAL_BLOG_AUTHOR . '</span></p>'
        . '<div class="ks-lb-body"><p class="ks-lead">' . localBlogH($post['lead']) . '</p>';
    if (($post['facts'] ?? []) !== []) {
        $body .= '<dl class="ks-lb-facts">';
        foreach ($post['facts'] as $f) $body .= '<div><dt>' . localBlogH($f['label']) . '</dt><dd>' . localBlogH($f['value']) . '</dd></div>';
        $body .= '</dl>';
    }
    $body .= localBlogRenderMap($post, $key);
    foreach ($post['sections'] as $s) {
        $body .= '<h2>' . localBlogH($s['heading']) . '</h2>';
        foreach ($s['paragraphs'] as $p) $body .= '<p>' . localBlogH($p) . '</p>';
    }
    $body .= '</div><section class="ks-lb-sources" aria-labelledby="ks-lb-sources-h"><h2 id="ks-lb-sources-h">出典</h2><ol>';
    foreach ($post['sources'] as $s) {
        $body .= '<li><a href="' . localBlogH($s['url']) . '" target="_blank" rel="noopener noreferrer nofollow">' . localBlogH($s['title']) . '</a>（' . localBlogH($s['publisher']) . '、' . localBlogH($s['checked']) . '確認）</li>';
    }
    $body .= '</ol><p class="ks-lb-note">記事の内容は各出典の確認日時点のものです。日時・料金・内容は変わることがあるため、お出かけ前に必ず公式情報をご確認ください。誤りに気づかれた場合は<a href="/contact/">お問い合わせ</a>からお知らせください。</p></section>';
    $body .= '<aside class="ks-lb-writer" aria-labelledby="ks-lb-writer-name">'
        . '<a class="ks-lb-writer__avatar" href="/model/" aria-label="藤沢美緒のプロフィール"><img src="/media/model-cafe.jpg" width="1200" height="800" alt="藤沢美緒のプロフィール画像" loading="lazy" decoding="async"></a>'
        . '<div class="ks-lb-writer__copy"><p class="ks-lb-writer__label">この記事のライター</p>'
        . '<h2 id="ks-lb-writer-name"><a href="/model/">藤沢 美緒</a></h2>'
        . '<p class="ks-lb-writer__role">関東サーファーKS 専属モデル・ライター</p>'
        . '<p class="ks-lb-writer__bio">湘南・鵠沼を中心に、関東の海辺の暮らしや旅、グルメを紹介します。記事制作：地域ブログ編集部。</p>'
        . '<a href="/model/">プロフィールを見る →</a></div></aside>';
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
        // Region filter: plain links to #shonan etc.; CSS shows only that region's cards.
        $regions = $config['regions'];
        foreach ($regions as $slug) $body .= '<span class="ks-lb-anchor" id="' . localBlogH($slug) . '"></span>';
        $body .= '<nav class="ks-lb-filter" aria-label="地域で絞り込む"><a href="#all">すべて</a>';
        foreach ($regions as $name => $slug) $body .= '<a href="#' . localBlogH($slug) . '">#' . localBlogH($name) . '</a>';
        $body .= '</nav>';
        $shown = array_values(array_slice($posts, 0, 60));
        foreach ($regions as $name => $slug) {
            if (!array_filter($shown, static fn($p) => localBlogRegionSlug($p, $config) === $slug)) {
                $body .= '<p class="ks-lb-empty ks-lb-empty-' . localBlogH($slug) . '">' . localBlogH($name) . 'の記事はまだありません。順番に毎日お届けします。</p>';
            }
        }
        $latest = $shown[0]['date'] . '-' . $shown[0]['slug'];
        $body .= '<ul class="ks-lb-list" data-latest="' . localBlogH($latest) . '">';
        foreach ($shown as $p) $body .= localBlogCard($p, $config);
        $body .= '</ul>' . localBlogFreshScript();
    }
    $body .= '<p class="ks-lb-note">各記事の内容は出典の確認日時点のものです。お出かけ前に公式情報をご確認ください。</p>';
    return [
        'title' => $title, 'description' => $description, 'heading' => '関東の海辺の地域ブログ', 'body' => $body,
        'extra_head' => localBlogStyles() . localBlogOgp($title, $description, LOCAL_BLOG_SITE . 'blog/', 'website'),
        'lead_nav' => '<a class="back-home" href="/">← ホームへ</a>',
    ];
}

/**
 * Phones (Safari tabs, the home-screen app) can show a list kept from an earlier visit.
 * This asks the server for the current list, bypassing the browser cache, and reloads
 * once when a newer post exists (never loops: a second try opens ?latest=..., which no cache
 * holds, and stops there). Same-site only; no data leaves the page.
 */
function localBlogFreshScript(): string
{
    return '<script>(function(){var l=document.querySelector(".ks-lb-list[data-latest]");'
        . 'if(!l||!window.fetch)return;var mine=l.getAttribute("data-latest"),t=Date.now(),busy=false;'
        . 'function go(v){var k="ks-lb-fresh";if(location.search.indexOf("latest="+v)>=0)return;try{if(sessionStorage.getItem(k)===v){location.replace(location.pathname+"?latest="+v+location.hash);return}sessionStorage.setItem(k,v)}catch(e){}location.reload()}'
        . 'function check(){if(busy)return;busy=true;fetch(location.pathname,{cache:"reload",credentials:"same-origin"})'
        . '.then(function(r){return r.ok?r.text():""}).then(function(h){var m=h.match(/data-latest="([a-z0-9-]+)"/);'
        . 'if(m&&m[1]>mine)go(m[1])}).catch(function(){}).then(function(){busy=false;t=Date.now()})}'
        . 'check();document.addEventListener("visibilitychange",function(){if(document.visibilityState==="visible"&&Date.now()-t>120000)check()});'
        . 'window.addEventListener("pageshow",function(e){if(e.persisted)check()})})();</script>';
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
