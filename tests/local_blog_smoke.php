<?php
declare(strict_types=1);

// Local blog: validation, escaping, hold/skip rules and the validator CLI. No network.
require_once __DIR__ . '/../scripts/local_blog.php';

$root = dirname(__DIR__);
$config = localBlogConfig($root);
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FAIL: $msg\n"); exit(1); } }

$base = [
    'schema_version' => LOCAL_BLOG_SCHEMA, 'date' => '2026-12-11', 'slug' => 'test-post', 'area' => 'onjuku', 'category' => 'gourmet',
    'title' => 'テスト用の地域ブログ記事タイトル', 'description' => str_repeat('説明文です。', 8),
    'lead' => str_repeat('リード文です。', 8),
    'facts' => [['label' => '場所', 'value' => '御宿町']],
    'sections' => [
        ['heading' => '見出しひとつめ', 'paragraphs' => [str_repeat('本文の段落です。', 45)]],
        ['heading' => '見出しふたつめ', 'paragraphs' => [str_repeat('本文の段落です。', 45)]],
    ],
    'sources' => [['title' => '公式ページ', 'publisher' => '御宿町', 'url' => 'https://www.town.onjuku.chiba.jp/', 'checked' => '2026-12-10']],
];
check(localBlogValidate($base, '2026-12-11-test-post.json', $config) === [], 'valid post passes');
check(localBlogValidate($base, 'wrong-name.json', $config) !== [], 'file name must match');

$bad = static function (callable $edit, string $msg) use ($base, $config): void {
    $p = $base; $edit($p);
    check(localBlogValidate($p, ($p['date'] ?? 'x') . '-' . ($p['slug'] ?? 'x') . '.json', $config) !== [], $msg);
};
$bad(fn(&$p) => $p['area'] = 'tokyo', 'unknown area rejected');
$bad(fn(&$p) => $p['category'] = 'surf', 'unknown category rejected');
$bad(fn(&$p) => $p['sources'] = [], 'a source is required');
$bad(fn(&$p) => $p['sources'][0]['url'] = 'http://example.com/', 'http source rejected');
$bad(fn(&$p) => $p['sources'][0]['url'] = 'javascript:alert(1)', 'javascript url rejected');
$bad(fn(&$p) => $p['sources'][0]['url'] = 'https://user:pw@example.com/', 'credentials in url rejected');
$bad(fn(&$p) => $p['sources'][0]['checked'] = '2026-12-12', 'source checked after post date rejected');
$bad(fn(&$p) => $p['sections'][0]['paragraphs'][0] = 'くわしくは https://example.com を見てください。本文の段落です。', 'link in body rejected');
$bad(fn(&$p) => $p['lead'] = '<script>alert(1)</script>' . str_repeat('リード文です。', 8), 'html in text rejected');
$bad(fn(&$p) => $p['extra'] = 'x', 'unknown field rejected');
$bad(fn(&$p) => $p['sections'] = [$p['sections'][0]], 'at least two sections');
$bad(fn(&$p) => $p['art'] = ['motif' => 'photo'], 'unknown art motif rejected');
$bad(fn(&$p) => $p['art'] = ['scene' => 'noon'], 'unknown art scene rejected');
$bad(fn(&$p) => $p['art'] = ['motif' => 'waves', 'image' => 'x.png'], 'unknown art key rejected');
$bad(fn(&$p) => $p['art'] = [], 'empty art rejected');
foreach ([['motif' => 'lights'], ['scene' => 'night'], ['motif' => 'rings'], ['scene' => 'dawn', 'motif' => 'food']] as $art) {
    $p = $base; $p['art'] = $art;
    check(localBlogValidate($p, '2026-12-11-test-post.json', $config) === [], 'art ' . json_encode($art) . ' accepted');
}
$bad(fn(&$p) => $p['slug'] = 'Bad Slug', 'slug format enforced');

// Escaping: quotes and ampersands in allowed text are rendered as entities.
$p = $base; $p['title'] = '海の家 "なみ" & カフェ特集のお知らせ';
check(localBlogValidate($p, '2026-12-11-test-post.json', $config) === [], 'quotes and ampersand allowed');
$a = localBlogArticle($p, [$p], $config);
check(str_contains($a['body'] . $a['extra_head'], '&quot;なみ&quot; &amp;') || str_contains($a['extra_head'], '&'), 'title escaped');
check(!str_contains($a['body'], '"なみ"'), 'no raw quotes in body');
check(str_contains($a['body'], 'rel="noopener noreferrer nofollow"'), 'source links are nofollow');
check(str_contains($a['body'], '<svg class="ks-lb-art'), 'SVG illustration hero');
check(str_contains($a['body'], 'イラスト：'), 'illustration has a descriptive title');
// The AI-picture notice stays small even under the site's ".info-page p" (14px) rule.
check(str_contains($a['body'] . $a['extra_head'], '.ks-lb-hero-note{margin:-20px 0 22px!important;color:#8fb3bd!important;font:10px/1.5 system-ui,sans-serif!important'), 'AI picture notice is small (10px, wins over page paragraph style)');
// A common writer introduction appears once on each article, never on the listing.
check(substr_count($a['body'], 'class="ks-lb-writer"') === 1, 'one writer card');
check(str_contains($a['body'], 'この記事のライター') && str_contains($a['body'], '藤沢 美緒') && str_contains($a['body'], '専属モデル・ライター') && str_contains($a['body'], '記事制作：地域ブログ編集部。') && !str_contains($a['body'], 'AIバーチャル'), 'writer title and editorial attribution');
check(str_contains($a['body'], 'src="/media/model-writer.jpg"') && str_contains($a['body'], 'loading="lazy"') && str_contains($a['body'], 'href="/model/"'), 'existing lazy portrait and profile link');
check(str_contains($a['extra_head'], '.ks-lb-writer__avatar'), 'writer card styling present');
check(strpos($a['body'], 'class="ks-lb-writer"') > strpos($a['body'], 'class="ks-lb-sources"'), 'writer after sources');
check(!str_contains(localBlogIndex([$p], $config)['body'], 'class="ks-lb-writer"'), 'no writer card on index');
// Every spot x category draws a well-formed SVG with its landmark name and no external references.
foreach (array_keys($config['areas']) as $area) {
    foreach (array_keys($config['categories']) as $cat) {
        $p = $base; $p['area'] = $area; $p['category'] = $cat;
        $svg = localBlogSvg($p, $config);
        $doc = new DOMDocument();
        check(@$doc->loadXML($svg) !== false, "svg $area/$cat is well-formed XML");
        check(str_contains($svg, LOCAL_BLOG_LANDMARKS[$area]), "svg $area/$cat names its landmark");
        check(!preg_match('/<(image|script|foreignObject)\b|href=|https?:/i', str_replace('http://www.w3.org/2000/svg', '', $svg)), "svg $area/$cat has no external references");
    }
}
$p = $base;
check(localBlogSvg($p, $config) === localBlogSvg($p, $config), 'SVG is deterministic');

// Loader: future posts held, blocked/duplicate/invalid skipped, newest first.
$dir = sys_get_temp_dir() . '/ks-local-blog-' . bin2hex(random_bytes(4));
mkdir($dir);
$write = static function (array $post, ?string $name = null) use ($dir): void {
    file_put_contents($dir . '/' . ($name ?? $post['date'] . '-' . $post['slug'] . '.json'), json_encode($post, JSON_UNESCAPED_UNICODE));
};
$write($base);
$p2 = $base; $p2['date'] = '2026-12-12'; $p2['slug'] = 'future-post'; $p2['sources'][0]['checked'] = '2026-12-12'; $write($p2);
$p3 = $base; $p3['date'] = '2026-12-09'; $p3['slug'] = 'older-post'; $p3['sources'][0]['checked'] = '2026-12-09'; $write($p3);
$p4 = $base; $p4['lead'] = 'short'; $p4['slug'] = 'broken-post'; $write($p4);
$p5 = $base; $p5['slug'] = 'blocked-post'; $write($p5);
file_put_contents($dir . '/2026-12-08-not-json.json', '{oops');
$cfg = $config; $cfg['blocked_slugs'] = ['blocked-post'];
$warnings = [];
$posts = localBlogLoad([$dir], $cfg, '2026-12-11', $warnings);
check(array_keys($posts) === ['2026-12-11-test-post', '2026-12-09-older-post'], 'published posts newest first: ' . implode(',', array_keys($posts)));
check(count($warnings) === 4, 'four warnings (future, broken, blocked, bad json): ' . count($warnings));
$cfg['enabled'] = false; $w = [];
check(localBlogLoad([$dir], $cfg, '2026-12-11', $w) === [], 'kill switch hides every post');

// Validator CLI: existing posts pass; a new post reusing a recent source is rejected.
exec('php ' . escapeshellarg($root . '/scripts/validate_local_blog.php') . ' 2>&1', $out, $code);
check($code === 0, 'repository posts are valid: ' . implode("\n", $out));
foreach (glob($dir . '/*') as $f) unlink($f);
$write($p3);
$write($base);
exec('php ' . escapeshellarg($root . '/scripts/validate_local_blog.php') . ' --dir=' . escapeshellarg($dir) . ' --new=' . escapeshellarg($dir . '/2026-12-11-test-post.json') . ' 2>&1', $out2, $code2);
check($code2 === 1 && str_contains(implode("\n", $out2), 'source already used'), 'duplicate recent source rejected');
foreach (glob($dir . '/*') as $f) unlink($f);
rmdir($dir);

// Region tags and the picture-card block before spot/guide footers.
$kg = $base; $kg['area'] = 'kugenuma';
check(localBlogRegionSlug($kg, $config) === 'shonan', 'kugenuma post is tagged shonan');
check(localBlogRegionSlug($base, $config) === 'chiba-south', 'onjuku post is tagged chiba-south');
$k = $base; $k['area'] = 'kanto';
check(localBlogRegionSlug($k, $config) === '', 'kanto-wide post has no region tag');
$mk = static function (string $date, string $slug, string $area) use ($base): array { $p = $base; $p['date'] = $date; $p['slug'] = $slug; $p['area'] = $area; return $p; };
$posts = [$mk('2026-12-10', 'a-onjuku', 'onjuku'), $mk('2026-12-09', 'b-kugenuma', 'kugenuma'), $mk('2026-12-08', 'c-kamogawa', 'kamogawa-maruki'), $mk('2026-12-07', 'd-katakai', 'katakai')];
$block = localBlogRegionBlock($posts, $config, 'onjuku');
check(str_starts_with($block, '<!-- ks-region-blog:start -->') && str_ends_with($block, '<!-- ks-region-blog:end -->'), 'region block has markers');
check(str_contains($block, '千葉南エリアの地域ブログ') && str_contains($block, 'href="/blog/#chiba-south"'), 'region block heading and more link');
check(substr_count($block, 'class="ks-lb-card"') === 3, 'region block shows three cards');
check(strpos($block, 'a-onjuku') < strpos($block, 'c-kamogawa') && strpos($block, 'c-kamogawa') < strpos($block, 'b-kugenuma'), 'own region first, then others');
check(!str_contains($block, '<script'), 'region block has no script');
check(!preg_match('/<title\b/i', $block), 'region block adds no <title> (live tools expect one per page)');
// The live copier (chat-homepage kanto_region_blog.py) accepts only plain markup under 300 KB
// whose links go to /blog/ posts or /blog/#region. Keep both sides in step.
check(strlen($block) < 300000, 'region block stays under the live copier size limit');
check(!preg_match('/\son[a-z]+\s*=|javascript:|data:|@import|<iframe|<image|<foreignObject/i', $block), 'region block has no handlers, data URLs or embeds');
preg_match_all('/\b(?:href|src)="([^"]*)"/', $block, $links);
foreach ($links[1] as $link) {
    check((bool)preg_match('#^/blog/(\d{4}-\d{2}-\d{2}-[a-z0-9-]+/|\#(shonan|ibaraki|chiba-north|chiba-south))?$#', $link), 'region block link allowed by the live copier: ' . $link);
}
$fallback = localBlogRegionBlock([$posts[1]], $config, 'oarai-onuki');
check(str_contains($fallback, '関東の地域ブログ'), 'region without posts falls back to kanto heading');
check(localBlogRegionBlock([], $config, 'onjuku') === '<!-- ks-region-blog:start --><!-- ks-region-blog:end -->', 'empty block when no posts');
$page = '<main>x</main><footer class="site-footer">f</footer>';
$once = localBlogInsertRegionBlock($page, $block);
check(localBlogInsertRegionBlock($once, $block) === $once, 'region block insert is idempotent');
check(str_contains($once, '<!-- ks-region-blog:end --><footer class="site-footer">'), 'block sits right before the footer');
$index = localBlogIndex($posts, $config)['body'];
check(str_contains($index, 'data-latest="2026-12-10-a-onjuku"'), 'blog index marks its newest post');
$keyed = array_combine(array_map(static fn($p) => $p['slug'], $posts), $posts);
check(str_contains(localBlogIndex($keyed, $config)['body'], 'data-latest="2026-12-10-a-onjuku"'), 'newest-post mark works when posts are keyed by name');
check(substr_count($index, '<script>') === 1 && str_contains($index, 'cache:"reload"'), 'blog index checks for a newer list once');
check(str_contains($index, 'id="chiba-south"') && str_contains($index, 'href="#chiba-south"') && str_contains($index, 'data-region="chiba-south"'), 'blog index region filter');
check(str_contains($index, 'ks-lb-empty-shonan') === false && str_contains($index, 'ks-lb-empty-ibaraki'), 'empty-region note only where needed');

// Optional place field and aerial map card below facts.
$pPlace = $base;
$pPlace['place'] = ['name' => 'おさかな新鮮大使', 'query' => '九十九里漁協直売所 おさかな新鮮大使 千葉県山武郡九十九里町小関2347-36'];
check(localBlogValidate($pPlace, '2026-12-11-test-post.json', $config) === [], 'valid place accepted');
$bad(fn(&$p) => $p['place'] = ['name' => 'おさかな新鮮大使'], 'place without query rejected');
$bad(fn(&$p) => $p['place'] = ['name' => 'おさかな新鮮大使', 'query' => 'https://example.com'], 'place url rejected');
$bad(fn(&$p) => $p['place'] = ['name' => 'おさかな新鮮大使', 'query' => '千葉県九十九里町', 'zoom' => 99], 'place zoom out of range rejected');

$artPlain = localBlogArticle($base, [$base], $config, null, 'AIzaSyDummyKeyForUnitTest1234567890');
check(!str_contains($artPlain['body'], 'class="ks-lb-map"') && !str_contains($artPlain['body'], '<iframe'), 'post without place hides map');
check(str_contains($artPlain['body'], '<dl class="ks-lb-facts"><div><dt>'), 'facts rendered in card wrappers');

$artNoKey = localBlogArticle($pPlace, [$pPlace], $config, null, '');
check(str_contains($artNoKey['body'], 'class="ks-lb-map-go"') && str_contains($artNoKey['body'], 'おさかな新鮮大使へ行く') && !str_contains($artNoKey['body'], '<iframe'), 'place without maps key shows button only');

$artKey = localBlogArticle($pPlace, [$pPlace], $config, null, 'AIzaSyDummyKeyForUnitTest1234567890');
check(str_contains($artKey['body'], '<iframe') && str_contains($artKey['body'], 'https://www.google.com/maps/embed/v1/place'), 'maps embed iframe emitted');
check(str_contains($artKey['body'], 'maptype=satellite') && str_contains($artKey['body'], 'zoom=18') && str_contains($artKey['body'], 'language=ja') && str_contains($artKey['body'], 'region=JP') && !str_contains($artKey['body'], 'solution_id'), 'satellite zoom=18 locale set without solution_id');
check(str_contains($artKey['body'], 'referrerpolicy="strict-origin-when-cross-origin"') && str_contains($artKey['body'], 'allowfullscreen'), 'referrerpolicy and allowfullscreen set');
check(strpos($artKey['body'], 'class="ks-lb-facts"') < strpos($artKey['body'], 'class="ks-lb-map"') && strpos($artKey['body'], 'class="ks-lb-map"') < strpos($artKey['body'], '<h2>'), 'map placed directly after facts and before body headings');

echo "PASS local blog: validation, escaping, deterministic SVG, hold/skip/kill switch, validator CLI, region cards, aerial map\n";
