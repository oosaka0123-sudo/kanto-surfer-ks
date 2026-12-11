<?php
declare(strict_types=1);

// Generated hero images: prompt, request, limits (one a day, retry cap, no retry after 200),
// fallback to the SVG, and the build's use of the file. No network: the API is mocked.
require_once __DIR__ . '/../scripts/local_blog_image.php';

function icheck(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FAIL: $msg\n"); exit(1); } }

$root = dirname(__DIR__);
$config = localBlogConfig($root);
$tmp = sys_get_temp_dir() . '/ks-lb-image-' . getmypid();
$postsDir = "$tmp/content/local-blog/posts";
$images = "$tmp/content/local-blog/images";
@mkdir($postsDir, 0775, true);
$post = [
    'schema_version' => LOCAL_BLOG_SCHEMA, 'date' => '2026-12-11', 'slug' => 'test-post', 'area' => 'onjuku', 'category' => 'gourmet',
    'title' => '御宿の"冬の"海鮮を味わう', 'description' => str_repeat('説明文です。', 8), 'lead' => str_repeat('リード文です。', 8),
    'facts' => [], 'sections' => [
        ['heading' => '見出しひとつめ', 'paragraphs' => [str_repeat('本文の段落です。', 45)]],
        ['heading' => '見出しふたつめ', 'paragraphs' => [str_repeat('本文の段落です。', 45)]],
    ],
    'sources' => [['title' => '公式ページ', 'publisher' => '御宿町', 'url' => 'https://www.town.onjuku.chiba.jp/', 'checked' => '2026-12-10']],
];
file_put_contents("$postsDir/2026-12-11-test-post.json", json_encode($post, JSON_UNESCAPED_UNICODE));
$w = [];
$posts = localBlogLoad([$postsDir], $config, '2026-12-11', $w);
$id = '2026-12-11-test-post';
icheck(isset($posts[$id]), 'fixture post loads');

// Prompt and request.
$prompt = localBlogImagePrompt($post);
icheck(str_contains($prompt, 'Onjuku') && str_contains($prompt, 'winter'), 'prompt names the place and season');
icheck(str_contains($prompt, 'attached illustration') && str_contains($prompt, 'Keep its composition'), 'prompt keeps the input picture\'s composition');
icheck(str_contains($prompt, 'redraw every simplified or geometric shape as the real thing') && str_contains($prompt, 'real pine trees') && str_contains($prompt, 'real wooden fishing boats') && str_contains($prompt, 'Do not keep any flat'), 'prompt redraws the flat shapes as real objects');
icheck(str_contains($prompt, 'halfway between ultra-detailed photorealism and high-quality Japanese anime background art') && str_contains($prompt, 'fantastical and mysterious'), 'prompt asks for the owner\'s semi-real style');
$words = localBlogImagePrompt($post, false);
icheck(!str_contains($words, 'attached') && str_contains($words, 'semi-real'), 'words-only prompt keeps the style');
foreach (['no people', 'no text', 'no logos'] as $rule) icheck(str_contains($words, $rule), "words-only prompt forbids: $rule");
foreach (['no people', 'no faces', 'no text', 'no logos', 'real shop'] as $rule) icheck(str_contains($prompt, $rule), "prompt forbids: $rule");
icheck(!str_contains($prompt, '"冬の"'), 'quotes in the title cannot break the prompt');
foreach (array_keys($config['areas']) as $area) icheck(isset(LOCAL_BLOG_IMAGE_SCENES[$area]), "scene for $area");
foreach (LOCAL_BLOG_IMAGE_SCENES as $scene) icheck(!preg_match('/\b(person|people|man|woman|surfer|rider|statue)\b/i', $scene), 'scenes show no people');
$req = json_decode(localBlogImageRequestBody($prompt), true);
icheck($req['service_tier'] === 'flex', 'request uses the Flex tier');
icheck($req['generationConfig']['responseModalities'] === ['IMAGE'] && $req['generationConfig']['imageConfig']['aspectRatio'] === '16:9', 'request asks for one wide image');
$svgPng = "$tmp/input.png";
$in = imagecreatetruecolor(1200, 630); ob_start(); imagepng($in); file_put_contents($svgPng, (string)ob_get_clean());
icheck(localBlogImageInput($svgPng) !== '' && localBlogImageInput("$tmp/none.png") === '', 'input picture read when present');
file_put_contents("$tmp/fake.png", '<svg/>');
icheck(localBlogImageInput("$tmp/fake.png") === '', 'a file that is not a PNG is not sent');
$req2 = json_decode(localBlogImageRequestBody($prompt, localBlogImageInput($svgPng)), true);
icheck(count($req2['contents'][0]['parts']) === 2 && $req2['contents'][0]['parts'][1]['inlineData']['mimeType'] === 'image/png', 'request carries the SVG as a PNG');
icheck(count($req['contents'][0]['parts']) === 1, 'no input picture, text only');
icheck(LOCAL_BLOG_IMAGE_MODEL === 'gemini-2.5-flash-image' && str_contains(LOCAL_BLOG_IMAGE_ENDPOINT, 'gemini-2.5-flash-image:generateContent'), 'approved model only');
icheck(LOCAL_BLOG_IMAGE_MAX_CALLS === 2, 'at most two calls a day');

// A fake 1344x768 PNG answer, as the API would return.
$im = imagecreatetruecolor(1344, 768);
for ($y = 0; $y < 768; $y += 8) imagefilledrectangle($im, 0, $y, 1343, $y + 7, imagecolorallocate($im, 20, 60 + intdiv($y, 6), 120 + intdiv($y, 8)));
ob_start(); imagepng($im); $png = (string)ob_get_clean();
$ok = json_encode(['candidates' => [['content' => ['parts' => [['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode($png)]]]]]]]);
icheck(localBlogImageExtract($ok) === $png, 'image read from the answer');
$webp = localBlogImageToWebp($png);
icheck(substr($webp, 0, 4) === 'RIFF' && strlen($webp) <= LOCAL_BLOG_IMAGE_MAX_BYTES, 'answer becomes a small WebP');
icheck(getimagesizefromstring($webp)[0] === 1200, 'WebP is 1200px wide');
foreach (['{}', json_encode(['candidates' => [['content' => ['parts' => [['text' => 'sorry']]]]]])] as $empty) {
    try { localBlogImageExtract($empty); icheck(false, 'answer without image rejected'); } catch (RuntimeException) {}
}
$square = imagecreatetruecolor(800, 800); ob_start(); imagepng($square); $sq = (string)ob_get_clean();
try { localBlogImageToWebp($sq); icheck(false, 'square image rejected'); } catch (RuntimeException) {}

// The run: reserve first, then at most two calls, never after a 200.
$mock = static function (array $answers, int &$calls): Closure {
    return static function (string $body) use (&$answers, &$calls): array { $calls++; return array_shift($answers) ?? [500, '']; };
};
$noSleep = static fn(int $s) => null;
$reset = static function () use ($images): void { foreach (glob("$images/*") ?: [] as $f) unlink($f); };

$reason = '';
icheck(localBlogImageReserve($posts, $images, '2026-12-12', $reason) === '' && $reason === 'no post dated today', 'no post today: nothing reserved');
icheck(!is_file("$images/ledger.json"), 'nothing reserved, nothing written');
icheck(localBlogImageReserve($posts, $images, '2026-12-11', $reason) === $id, 'today\'s post reserved');
icheck(localBlogImageLedger($images)['2026-12-11']['status'] === 'reserved', 'reservation written before any call');
icheck(localBlogImageReserve($posts, $images, '2026-12-11', $reason) === '', 'second reservation the same day refused');

$calls = 0;
icheck(localBlogImageGenerate($posts, $id, $images, '2026-12-11', $mock([[503, ''], [200, $ok]], $calls), $noSleep) === 'ok', 'busy then success');
icheck($calls === 2 && localBlogImageValid("$images/$id.webp") !== null, 'two calls, valid image saved');
$l = localBlogImageLedger($images)['2026-12-11'];
icheck($l['status'] === 'ok' && $l['calls'] === 2 && $l['tier'] === 'flex', 'ledger records the result');
$calls = 0;
icheck(str_starts_with(localBlogImageGenerate($posts, $id, $images, '2026-12-11', $mock([[200, $ok]], $calls), $noSleep), 'failed: no fresh reservation'), 're-run after success makes no call');
icheck($calls === 0, 're-run makes no call');
icheck(localBlogImageReserve($posts, $images, '2026-12-11', $reason) === '', 'post with an image is not reserved again');

$cases = [
    'bad 200 is not retried' => [[[200, '{"candidates":[]}'], [200, $ok]], 1],
    'server error is not retried' => [[[500, ''], [200, $ok]], 1],
    'timeout is not retried' => [[[0, ''], [200, $ok]], 1],
    'two busy answers stop' => [[[429, ''], [503, ''], [200, $ok]], 2],
];
foreach ($cases as $name => [$answers, $expected]) {
    $reset();
    localBlogImageReserve($posts, $images, '2026-12-11', $reason);
    $calls = 0;
    $result = localBlogImageGenerate($posts, $id, $images, '2026-12-11', $mock($answers, $calls), $noSleep);
    icheck(str_starts_with($result, 'failed') && $calls === $expected, $name);
    icheck(!is_file("$images/$id.webp") && localBlogImageLedger($images)['2026-12-11']['status'] === 'failed', "$name: no image, day used");
}

// A crashed run leaves calls > 0 on the reservation: no further call that day.
$reset();
localBlogImageReserve($posts, $images, '2026-12-11', $reason);
$l = localBlogImageLedger($images); $l['2026-12-11']['calls'] = 1; localBlogImageSaveLedger($images, $l);
$calls = 0;
localBlogImageGenerate($posts, $id, $images, '2026-12-11', $mock([[200, $ok]], $calls), $noSleep);
icheck($calls === 0, 'interrupted run is not repeated');

// Style preview: one more a day at most, written beside the images, never over the post's image.
$reset();
$calls = 0;
icheck(localBlogImageReservePreview($posts, 'nope', $images, '2026-12-11', $reason) === '' && $reason === 'post not found', 'preview needs a real post');
icheck(localBlogImageReservePreview($posts, $id, $images, '2026-12-11', $reason) === $id, 'preview reserved');
icheck(localBlogImageReservePreview($posts, $id, $images, '2026-12-11', $reason) === '', 'second preview the same day refused');
icheck(localBlogImageReserve($posts, $images, '2026-12-11', $reason) === $id, 'a preview does not use up the daily image');
icheck(localBlogImageGenerate($posts, $id, $images, '2026-12-11', $mock([[200, $ok]], $calls), $noSleep, localBlogImageInput($svgPng), true) === 'ok', 'preview generated');
icheck($calls === 1 && is_file("$images/previews/$id.webp") && !is_file("$images/$id.webp"), 'preview saved apart, post image untouched');
$l = localBlogImageLedger($images);
icheck($l['preview:2026-12-11']['status'] === 'ok' && $l['preview:2026-12-11']['input'] === 'svg' && $l['2026-12-11']['status'] === 'reserved', 'ledger keeps preview and daily apart');
$calls = 0;
icheck(str_starts_with(localBlogImageGenerate($posts, $id, $images, '2026-12-11', $mock([[200, $ok]], $calls), $noSleep, '', true), 'failed: no fresh reservation') && $calls === 0, 'preview re-run makes no call');
unlink("$images/previews/$id.webp"); rmdir("$images/previews");

// Build: the article uses the image when valid, the SVG otherwise.
$reset();
icheck(localBlogHeroImage([$postsDir], $post) === null, 'no image: SVG');
$art = localBlogArticle($post, $posts, $config, null);
icheck(str_contains($art['body'], '<svg') && !str_contains($art['body'], 'hero.webp'), 'article keeps the SVG without an image');
file_put_contents("$images/$id.webp", $webp);
$hero = localBlogHeroImage([$postsDir], $post);
icheck($hero !== null && $hero['width'] === 1200, 'valid image found');
$art = localBlogArticle($post, $posts, $config, $hero);
icheck(str_contains($art['body'], '<img class="ks-lb-photo" src="hero.webp" width="1200"') && str_contains($art['body'], 'AIで作成'), 'article shows the image with its note');
file_put_contents("$images/$id.webp", 'RIFF0000WEBPnot really an image' . str_repeat('x', 2000));
icheck(localBlogHeroImage([$postsDir], $post) === null, 'broken image file falls back to the SVG');
file_put_contents("$images/$id.webp", str_repeat('x', LOCAL_BLOG_IMAGE_MAX_BYTES + 1));
icheck(localBlogHeroImage([$postsDir], $post) === null, 'oversized file falls back to the SVG');

$reset(); @rmdir($images); @unlink("$postsDir/2026-12-11-test-post.json"); @unlink($svgPng); @unlink("$tmp/fake.png");
echo "PASS local blog images: Flex request, one a day reserved first, retry cap, no retry after 200, SVG input, semi-real prompt, one preview a day, SVG fallback, build use\n";
