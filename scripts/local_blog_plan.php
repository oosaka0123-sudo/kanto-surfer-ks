<?php
declare(strict_types=1);

/**
 * Today's assignment for the daily local blog routine (docs/local-blog/ROUTINE.md).
 *
 *   php scripts/local_blog_plan.php [--date=YYYY-MM-DD] [--dir=DIR ...]
 *
 * Prints JSON: the date (JST), the area and category to try first, the fallback order,
 * and what was already written in the last 45 days (titles and source urls) to avoid repeats.
 * Rotation starts on 2026-12-10, the first post's date.
 */

require_once __DIR__ . '/local_blog.php';

$root = dirname(__DIR__);
$date = localBlogToday();
$dirs = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--date=')) $date = substr($arg, 7);
    elseif (str_starts_with($arg, '--dir=')) $dirs[] = substr($arg, 6);
    else { fwrite(STDERR, "Unknown argument: $arg\n"); exit(2); }
}
if ($dirs === []) $dirs[] = $root . '/content/local-blog/posts';
$day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Tokyo'));
if (!$day || $day->format('Y-m-d') !== $date) { fwrite(STDERR, "Bad --date\n"); exit(2); }

$config = localBlogConfig($root);
$rotation = $config['rotation'];
$offset = (int)(new DateTimeImmutable('2026-12-10', new DateTimeZone('Asia/Tokyo')))->diff($day)->format('%r%a');
$index = (($offset % count($rotation)) + count($rotation)) % count($rotation);
$areas = [];
for ($i = 0; $i < count($rotation); $i++) $areas[] = $rotation[($index + $i) % count($rotation)];
$weekday = $day->format('N');
$category = $config['weekday_categories'][$weekday];
$categories = array_values(array_unique(array_merge([$category], array_keys($config['categories']))));

$warnings = [];
$posts = localBlogLoad($dirs, $config, '9999-12-31', $warnings);
$since = $day->modify('-45 days')->format('Y-m-d');
$recent = [];
$usedUrls = [];
foreach ($posts as $p) {
    if ($p['date'] < $since) continue;
    $recent[] = ['date' => $p['date'], 'area' => $p['area'], 'category' => $p['category'], 'title' => $p['title']];
    foreach ($p['sources'] as $s) $usedUrls[] = $s['url'];
}

echo json_encode([
    'date' => $date,
    'weekday' => ['', '月', '火', '水', '木', '金', '土', '日'][(int)$weekday],
    'first_choice' => [
        'area' => $areas[0],
        'area_name' => $config['areas'][$areas[0]]['name'],
        'towns' => $config['areas'][$areas[0]]['towns'],
        'category' => $category,
        'category_name' => $config['categories'][$category],
    ],
    'category_fallback_order' => $categories,
    'area_fallback_order' => array_merge($areas, ['kanto']),
    'already_posted_today' => array_values(array_filter($recent, static fn($r) => $r['date'] === $date)),
    'recent_posts_45_days' => $recent,
    'source_urls_used_45_days' => array_values(array_unique($usedUrls)),
    'invalid_posts' => $warnings,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
