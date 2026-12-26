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
icheck(str_contains($prompt, 'Create a brand-new picture') && str_contains($prompt, 'Do not draw a flat vector illustration') && !str_contains($prompt, 'attached'), 'prompt draws a new picture, not a traced SVG');
icheck(str_contains($prompt, 'halfway between ultra-detailed photorealism and high-quality Japanese anime background art') && str_contains($prompt, 'fantastical and mysterious') && str_contains($prompt, 'semi-real'), 'prompt asks for the owner\'s semi-real style');
icheck(str_contains($prompt, (string)$post['description']) || str_contains($prompt, str_replace('"', '', (string)$post['description'])), 'prompt carries the article summary');
icheck(str_contains($prompt, 'Main subject') && str_contains($prompt, LOCAL_BLOG_IMAGE_THEMES[$post['category']]), 'prompt names the main subject for the category');
icheck(str_contains($prompt, 'may appear small in the far background or be left out'), 'the area landmark no longer takes over the picture');
icheck(str_contains($prompt, 'bright, high-key exposure') && str_contains($prompt, 'wide-angle view') && str_contains($prompt, 'ultra-high detail') && str_contains($prompt, 'Never dark'), 'prompt asks for a bright, sharp, wide-angle picture (owner, 2026-12-26)');
icheck(!str_contains($prompt, 'soft haze'), 'no haze that dulls the picture');
icheck(str_contains(localBlogImageTime(['art' => ['scene' => 'night']]), 'brightly lit'), 'night pictures stay bright');
icheck(str_contains(localBlogImageTime(['art' => ['scene' => 'day']]), 'blue sky') && str_contains(localBlogImageTime(['art' => ['scene' => 'day']]), 'strong sunshine'), 'daytime is a clear blue sky with strong sun');
// Time of day from the post: art.scene first, then the first clock time, else daytime.
icheck(str_contains(localBlogImageTime(['facts' => [['label' => '日時', 'value' => '2026年12月12日（土）14:00〜16:00']]]), 'daytime'), '14:00 is daytime');
icheck(str_contains(localBlogImageTime(['facts' => [['label' => '日時', 'value' => '2027年1月1日 5:00〜7:00']]]), 'dawn'), '5:00 is dawn');
icheck(str_contains(localBlogImageTime(['lead' => '点灯は17:00から']), 'sunset'), '17:00 is sunset');
icheck(str_contains(localBlogImageTime(['facts' => [['label' => '時間', 'value' => '19：30〜']]]), 'night'), '19:30 (full-width colon) is night');
icheck(str_contains(localBlogImageTime(['art' => ['scene' => 'night'], 'facts' => [['label' => '時間', 'value' => '14:00']]]), 'night'), 'art.scene wins');
icheck(str_contains(localBlogImageTime([]), 'daytime'), 'no time: daytime');
icheck(!str_contains(localBlogImagePrompt(['area' => 'oarai-onuki', 'category' => 'event', 'date' => '2026-12-12', 'title' => 'x', 'description' => 'y']), 'paper lanterns'), 'events no longer default to lanterns');
foreach (['no people', 'no faces', 'no text', 'no logos', 'real shop'] as $rule) icheck(str_contains($prompt, $rule), "prompt forbids: $rule");
icheck(!str_contains($prompt, '"冬の"'), 'quotes in the title cannot break the prompt');
foreach (array_keys($config['areas']) as $area) icheck(isset(LOCAL_BLOG_IMAGE_SCENES[$area]), "scene for $area");
foreach (LOCAL_BLOG_IMAGE_SCENES as $scene) icheck(!preg_match('/\b(person|people|man|woman|surfer|rider|statue)\b/i', $scene), 'scenes show no people');
$req = json_decode(localBlogImageRequestBody($prompt), true);
icheck($req['service_tier'] === 'flex', 'request uses the Flex tier');
icheck($req['generationConfig']['responseModalities'] === ['IMAGE'] && $req['generationConfig']['imageConfig']['aspectRatio'] === '16:9', 'request asks for one wide image');
icheck(count($req['contents'][0]['parts']) === 1 && isset($req['contents'][0]['parts'][0]['text']), 'text only, no input picture');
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
icheck(localBlogImageGenerate($posts, $id, $images, '2026-12-11', $mock([[200, $ok]], $calls), $noSleep, true) === 'ok', 'preview generated');
icheck($calls === 1 && is_file("$images/previews/$id.webp") && !is_file("$images/$id.webp"), 'preview saved apart, post image untouched');
$l = localBlogImageLedger($images);
icheck($l['preview:2026-12-11']['status'] === 'ok' && $l['preview:2026-12-11']['input'] === 'article' && $l['2026-12-11']['status'] === 'reserved', 'ledger keeps preview and daily apart');
$calls = 0;
icheck(str_starts_with(localBlogImageGenerate($posts, $id, $images, '2026-12-11', $mock([[200, $ok]], $calls), $noSleep, true), 'failed: no fresh reservation') && $calls === 0, 'preview re-run makes no call');
unlink("$images/previews/$id.webp"); rmdir("$images/previews");

// Owner-approved batch (2026-12-12): up to 7 posts, one image each, made before their dates.
$reset();
$held = ['date' => '2026-12-14', 'slug' => 'held-post'] + $post;
file_put_contents("$postsDir/2026-12-14-held-post.json", json_encode($held, JSON_UNESCAPED_UNICODE));
$hid = '2026-12-14-held-post';
$w = [];
icheck(!isset(localBlogLoad([$postsDir], $config, '2026-12-11', $w)[$hid]), 'a later post stays held in the normal load');
$all = localBlogLoad([$postsDir], $config, '9999-12-31', $w);
$why = [];
icheck(localBlogImageReserveBatch($all, array_map(fn($n) => "2026-12-2$n-x", range(0, 7)), $images, '2026-12-11', $why) === [] && !is_file("$images/ledger.json"), 'a batch over 7 posts is refused whole');
$why = [];
icheck(localBlogImageReserveBatch($all, [$id, $hid, 'nope'], $images, '2026-12-11', $why) === [$id, $hid] && count($why) === 1, 'batch reserves each listed post, skips an unknown one');
$l = localBlogImageLedger($images);
icheck($l["post:$hid"]['status'] === 'reserved' && $l["post:$hid"]['calls'] === 0 && !isset($l['2026-12-11']), 'batch uses per-post keys, not the daily key');
$why = [];
icheck(localBlogImageReserveBatch($all, [$id, $hid], $images, '2026-12-11', $why) === [] && count($why) === 2, 'a second batch never reserves the same posts again');
$calls = 0;
icheck(localBlogImageGenerate($all, $hid, $images, '2026-12-11', $mock([[200, $ok]], $calls), $noSleep, false, true) === 'ok' && $calls === 1 && is_file("$images/$hid.webp"), 'batch image made for the held post');
$calls = 0;
icheck(str_starts_with(localBlogImageGenerate($all, $hid, $images, '2026-12-11', $mock([[200, $ok]], $calls), $noSleep, false, true), 'failed: no fresh reservation') && $calls === 0, 'batch re-run makes no call');
$calls = 0;
icheck(str_starts_with(localBlogImageGenerate($all, $id, $images, '2026-12-11', $mock([[500, '']], $calls), $noSleep, false, true), 'failed') && $calls === 1, 'a failed batch image keeps the SVG');
$reason = '';
icheck(localBlogImageReserve(localBlogLoad([$postsDir], $config, '2026-12-14', $w), $images, '2026-12-14', $reason) === '', 'on its date the batch post is not paid again by the daily image');
icheck(localBlogImageReserve($posts, $images, '2026-12-11', $reason) === '' && str_contains($reason, 'approved batch'), 'a failed batch post is not retried by the daily image');
$why = [];
icheck(localBlogImageReserveBatch($all, [$id], $images, '2026-12-12', $why) === [] && str_contains(implode(' ', $why), 'before today'), 'a batch never makes images for past posts');
@unlink("$images/$hid.webp"); unlink("$postsDir/2026-12-14-held-post.json");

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
$card = localBlogCard(['_hero' => $hero] + $posts[$id], $config);
icheck(str_contains($card, '<img src="/blog/2026-12-11-test-post/hero.webp" width="1200"') && !str_contains($card, '<svg'), 'card shows the generated image');
icheck(str_contains(localBlogCard($posts[$id], $config), '<svg') , 'card without an image keeps the SVG');
$rb = localBlogRegionBlock([$id => ['_hero' => $hero] + $posts[$id]], $config, 'onjuku');
icheck(str_contains($rb, '<img src="/blog/2026-12-11-test-post/hero.webp" width="1200"') && !str_contains($rb, '<svg'), 'region block on spot/guide pages shows the same image as the article');
icheck(localBlogHeroImage([$postsDir], $post) === null, 'broken image file falls back to the SVG');
file_put_contents("$images/$id.webp", str_repeat('x', LOCAL_BLOG_IMAGE_MAX_BYTES + 1));
icheck(localBlogHeroImage([$postsDir], $post) === null, 'oversized file falls back to the SVG');

$reset(); @rmdir($images); @unlink("$postsDir/2026-12-11-test-post.json");
echo "PASS local blog images: Flex request, one a day reserved first, retry cap, no retry after 200, new picture from the article, semi-real prompt, time of day, one preview a day, owner-approved batch of up to 7, SVG fallback, build use\n";
