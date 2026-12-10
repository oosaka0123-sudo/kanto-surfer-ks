<?php
declare(strict_types=1);

/**
 * Check local blog posts before they are pushed or published.
 *
 *   php scripts/validate_local_blog.php [--dir=DIR ...] [--new=FILE]
 *
 * --dir  directories of posts (default: content/local-blog/posts). Every file must be valid.
 * --new  a post about to be added: also rejected when its title or any source url was already
 *        used by a post in the last 45 days, or when another post already has its date+area.
 * Exit 0 = all good, 1 = problems (printed). Used by the daily routine and by CI.
 */

require_once __DIR__ . '/local_blog.php';

$root = dirname(__DIR__);
$dirs = [];
$new = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--dir=')) $dirs[] = substr($arg, 6);
    elseif (str_starts_with($arg, '--new=')) $new = substr($arg, 6);
    else { fwrite(STDERR, "Unknown argument: $arg\n"); exit(2); }
}
if ($dirs === []) $dirs[] = $root . '/content/local-blog/posts';

$config = localBlogConfig($root);
$problems = [];
$posts = [];
$files = [];
foreach ($dirs as $dir) {
    if (!is_dir($dir)) continue;
    foreach (glob(rtrim($dir, '/') . '/*.json') ?: [] as $f) $files[realpath($f) ?: $f] = $f;
}
if ($new !== null) {
    if (!is_file($new)) { fwrite(STDERR, "New post not found: $new\n"); exit(1); }
    $files[realpath($new) ?: $new] = $new;
}
foreach ($files as $key => $file) {
    $name = basename($file);
    try { $post = json_decode((string)file_get_contents($file), true, 16, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { $problems[] = "$name: invalid JSON (" . $e->getMessage() . ')'; continue; }
    foreach (localBlogValidate($post, $name, $config) as $p) $problems[] = "$name: $p";
    if (is_array($post)) $posts[$key] = $post;
}

$slugs = [];
foreach ($posts as $key => $post) {
    $slug = (string)($post['slug'] ?? '');
    if (isset($slugs[$slug])) $problems[] = basename($files[$key]) . ': slug already used by ' . basename($files[$slugs[$slug]]);
    $slugs[$slug] = $key;
}

if ($new !== null) {
    $newKey = realpath($new) ?: $new;
    $np = $posts[$newKey] ?? null;
    if (is_array($np) && is_string($np['date'] ?? null)) {
        $since = (new DateTimeImmutable($np['date']))->modify('-45 days')->format('Y-m-d');
        $newUrls = array_column(is_array($np['sources'] ?? null) ? $np['sources'] : [], 'url');
        foreach ($posts as $key => $p) {
            if ($key === $newKey || !is_string($p['date'] ?? null)) continue;
            if (($p['date'] ?? '') === $np['date'] && ($p['area'] ?? '') === ($np['area'] ?? '')) $problems[] = 'new post: another post already covers this area on this date (' . basename($files[$key]) . ')';
            if ($p['date'] < $since) continue;
            if (($p['title'] ?? '') === ($np['title'] ?? null)) $problems[] = 'new post: same title as ' . basename($files[$key]);
            $dup = array_intersect($newUrls, array_column(is_array($p['sources'] ?? null) ? $p['sources'] : [], 'url'));
            if ($dup !== []) $problems[] = 'new post: source already used within 45 days by ' . basename($files[$key]) . ' (' . implode(', ', $dup) . ')';
        }
    }
}

if ($problems !== []) {
    fwrite(STDERR, "LOCAL_BLOG_INVALID\n");
    foreach ($problems as $p) fwrite(STDERR, "  - $p\n");
    exit(1);
}
fwrite(STDOUT, sprintf("LOCAL_BLOG_OK posts=%d\n", count($posts)));
exit(0);
