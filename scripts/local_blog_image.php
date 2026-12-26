<?php
declare(strict_types=1);

/**
 * Daily local blog: one generated hero image per post (Google Gemini, paid).
 *
 * Approved by the owner on 2026-12-10 with these limits, which this file enforces:
 *   - model gemini-2.5-flash-image, Flex tier (service_tier "flex", about $0.0195 an image);
 *   - one image per post and at most one image per JST day (a ledger reserves the day
 *     BEFORE the API is called, so a crashed or re-run job never pays twice);
 *   - at most two HTTP calls a day, and a second call only after a 429/503 answer, which
 *     returns no image; a 200 answer is never retried, even when its image is unusable;
 *   - on any failure, or when GEMINI_API_KEY is not set, nothing is generated and the post
 *     keeps its SVG illustration.
 *   - a style preview (manual run only) may add one more image a JST day; it is written to
 *     images/previews/ and is never published until someone copies it over the post's image.
 * Style (owner's request, 2026-12-11): a fantastical, mysterious picture halfway between
 * ultra-detailed photorealism and high-quality Japanese anime background art (semi-real).
 * Since 2026-12-12 the picture is drawn new from the article itself (title and summary, the
 * time of day, the season, the place), not traced from the SVG: a traced SVG came back looking
 * like the SVG. The SVG stays only as the fallback when no image is made.
 * The prompt forbids people, text and logos, and is built only from the post's own fields.
 *
 * CLI (used by .github/workflows/local-blog-image.yml):
 *   php scripts/local_blog_image.php --reserve  --posts=DIR[,DIR] --images=DIR [--today=YYYY-MM-DD]
 *       prints the reserved post id (date-slug), or nothing when there is nothing to do.
 *   php scripts/local_blog_image.php --generate --post=ID --posts=DIR[,DIR] --images=DIR [--preview]
 *       needs GEMINI_API_KEY; writes IMAGES/ID.webp (or IMAGES/previews/ID.webp) and updates IMAGES/ledger.json.
 *   php scripts/local_blog_image.php --reserve-preview --post=ID --posts=DIR[,DIR] --images=DIR
 *       reserves today's one style preview for any published post; prints the id or nothing.
 *   php scripts/local_blog_image.php --reserve-batch --batch=ID[,ID...] --posts=DIR[,DIR] --images=DIR
 *       a week of posts approved together by the owner (2026-12-12: up to 7 posts, about 3 yen
 *       each, made when the owner says yes, before the posts' own dates). Reserves one image per
 *       listed post under the ledger key "post:ID" and prints the reserved ids, one per line.
 *       A post that already has an image or any ledger entry is skipped, so nothing is paid twice.
 *   php scripts/local_blog_image.php --generate --batch-key --post=ID --posts=DIR[,DIR] --images=DIR
 *       makes the image reserved for ID in a batch (ledger key "post:ID").
 */

require_once __DIR__ . '/local_blog.php';

const LOCAL_BLOG_IMAGE_MODEL = 'gemini-2.5-flash-image';
const LOCAL_BLOG_IMAGE_ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/' . LOCAL_BLOG_IMAGE_MODEL . ':generateContent';
const LOCAL_BLOG_IMAGE_MAX_CALLS = 2;
const LOCAL_BLOG_IMAGE_BATCH_MAX = 7;      // posts in one owner-approved batch
const LOCAL_BLOG_IMAGE_MAX_BYTES = 450000;   // published file
const LOCAL_BLOG_IMAGE_MAX_RAW = 12000000;   // decoded API image
const LOCAL_BLOG_IMAGE_WIDTH = 1200;

/** People-free scenes for each area (the statue at Onjuku shows riders, so the beach is used). */
const LOCAL_BLOG_IMAGE_SCENES = [
    'kugenuma' => 'Enoshima island and its lighthouse tower seen across Sagami Bay from the beach',
    'yuigahama' => 'the green hills of Kamakura behind Yuigahama beach, with Mount Fuji far away',
    'oarai-onuki' => 'a red torii gate standing on sea rocks at Oarai with waves around it',
    'kashima-hirai' => 'tall white wind turbines along the long Kashima-nada coast',
    'katakai' => 'the long sandy Kujukuri beach with small fishing boats pulled up on the sand',
    'ichinomiya' => 'a quiet sandy beach at Ichinomiya with pine trees and gentle surf',
    'taito' => 'the cliffs of Cape Taito with a small white lighthouse above the sea',
    'onjuku' => 'the white sand beach and soft dunes of Onjuku with a calm blue sea',
    'kamogawa-maruki' => 'small rocky islets with pine trees off the Kamogawa coast',
    'kanto' => 'the Kanto coastline with Mount Fuji on the horizon',
];

/** The main subject for each category; the article's own title and summary say what exactly. */
const LOCAL_BLOG_IMAGE_THEMES = [
    'event' => 'the place and the things of the local event the article describes, ready and waiting, with no crowd',
    'gourmet' => 'the local food the article describes, beautifully arranged on a wooden table outdoors by the sea, no shop front',
    'town' => 'the seaside town streets and roofs the article describes, no readable signs',
    'season' => 'the seasonal nature by the sea the article describes',
    'culture' => 'the historic place by the sea the article describes, such as a shrine or an old stone path',
    'ocean' => 'the clean sea and beach the article describes',
];

function localBlogImageSeason(string $date): string
{
    $m = (int)substr($date, 5, 2);
    return match (true) {
        $m >= 3 && $m <= 5 => 'spring',
        $m >= 6 && $m <= 8 => 'summer',
        $m >= 9 && $m <= 11 => 'autumn',
        default => 'winter',
    };
}

/** Time of day for the picture: the post's art.scene if set, else the first clock time in its facts or lead, else daytime. */
function localBlogImageTime(array $post): string
{
    $map = [
        'dawn' => 'at dawn as the sun rises, with the bright golden morning sun already lighting the whole scene',
        'day' => 'in brilliant daytime under a deep clear blue sky with big white cumulus clouds and strong sunshine with a gentle sun flare',
        'sunset' => 'at sunset, still bright, in glowing warm golden light with a luminous sky',
        'night' => 'at night but brightly lit: glowing warm lights and a luminous deep-blue starry sky, well exposed and easy to see',
    ];
    $scene = is_array($post['art'] ?? null) ? (string)($post['art']['scene'] ?? '') : '';
    if (isset($map[$scene])) return $map[$scene];
    $text = '';
    foreach (($post['facts'] ?? []) as $f) if (is_array($f)) $text .= ' ' . (string)($f['value'] ?? '');
    $text .= ' ' . (string)($post['lead'] ?? '');
    if (preg_match('/(?<!\d)([01]?\d|2[0-3])[:：][0-5]\d/u', $text, $m)) {
        $h = (int)$m[1];
        return $map[match (true) { $h < 4 => 'night', $h < 8 => 'dawn', $h < 16 => 'day', $h < 18 => 'sunset', default => 'night' }];
    }
    return $map['day'];
}

function localBlogImagePrompt(array $post): string
{
    $scene = LOCAL_BLOG_IMAGE_SCENES[$post['area']] ?? LOCAL_BLOG_IMAGE_SCENES['kanto'];
    $theme = LOCAL_BLOG_IMAGE_THEMES[$post['category']] ?? LOCAL_BLOG_IMAGE_THEMES['ocean'];
    $clean = static fn(string $v): string => trim(str_replace(['"', '“', '”', "\n", "\r"], ['', '', '', ' ', ' '], $v));
    $about = $clean((string)$post['title']) . ' / ' . $clean((string)($post['description'] ?? ''));
    $season = localBlogImageSeason((string)$post['date']);
    $time = localBlogImageTime($post);
    return 'Create a brand-new picture for a local blog article. Do not draw a flat vector illustration, an icon, '
        . 'a cartoon or a simple shapes drawing. '
        . 'Style: exactly halfway between ultra-detailed photorealism and high-quality Japanese anime background art '
        . '(semi-real), like a richly painted anime film background with photographic detail: real materials and '
        . 'textures, natural depth, luminous light, clear air and sparkling reflections, with a fantastical and '
        . 'mysterious atmosphere. '
        . 'Look: bright, high-key exposure; vivid, saturated colors; crisp ultra-high detail and sharp focus everywhere; '
        . 'a wide-angle view that takes in a vast open landscape and a far horizon. '
        . 'Never dark, dim, gloomy, murky, foggy or underexposed, even at sunset or at night. '
        . 'What the article is about (in Japanese; use it only to choose what to show, never write it): "' . $about . '". '
        . 'Main subject, large and close in the foreground: ' . $theme . '. '
        . 'Time: ' . $time . ', in ' . $season . '. '
        . 'Place: the seaside near ' . $scene . '; that landmark may appear small in the far background or be left out. '
        . 'Wide 16:9 landscape. '
        . 'Strictly no people, no faces, no human figures, no animals in focus, no text, no letters, no numbers, '
        . 'no signs, no logos, no brand names, no flags, and no realistic depiction of any real shop or building front.';
}

/** The request: the prompt alone (no input picture). */
function localBlogImageRequestBody(string $prompt): string
{
    $parts = [['text' => $prompt]];
    return json_encode([
        'contents' => [['role' => 'user', 'parts' => $parts]],
        'generationConfig' => ['responseModalities' => ['IMAGE'], 'imageConfig' => ['aspectRatio' => '16:9']],
        'service_tier' => 'flex',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

/** The first image in a generateContent answer, as raw bytes. Throws when there is none. */
function localBlogImageExtract(string $responseBody): string
{
    $data = json_decode($responseBody, true, 64, JSON_THROW_ON_ERROR);
    foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
        $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
        if (!is_array($inline)) continue;
        $mime = (string)($inline['mimeType'] ?? $inline['mime_type'] ?? '');
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) continue;
        $b64 = (string)($inline['data'] ?? '');
        if ($b64 === '' || strlen($b64) > LOCAL_BLOG_IMAGE_MAX_RAW * 4 / 3 + 16) throw new RuntimeException('image missing or too large');
        $raw = base64_decode($b64, true);
        if ($raw === false || $raw === '') throw new RuntimeException('image is not valid base64');
        return $raw;
    }
    throw new RuntimeException('answer holds no image');
}

/** Re-encode to a 1200px-wide WebP under the size limit; also strips any metadata. */
function localBlogImageToWebp(string $raw): string
{
    $info = @getimagesizefromstring($raw);
    if ($info === false || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) throw new RuntimeException('not a PNG, JPEG or WebP image');
    [$w, $h] = $info;
    if ($w < 512 || $h < 256 || $w > 8000 || $h > 8000) throw new RuntimeException("unexpected image size {$w}x{$h}");
    if ($w / $h < 1.2 || $w / $h > 2.4) throw new RuntimeException('image is not a wide landscape');
    $src = @imagecreatefromstring($raw);
    if ($src === false) throw new RuntimeException('image cannot be decoded');
    $nw = min(LOCAL_BLOG_IMAGE_WIDTH, $w);
    $nh = (int)round($h * $nw / $w);
    $dst = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    foreach ([80, 70, 60, 50] as $q) {
        ob_start();
        imagewebp($dst, null, $q);
        $out = (string)ob_get_clean();
        if ($out !== '' && strlen($out) <= LOCAL_BLOG_IMAGE_MAX_BYTES) return $out;
    }
    throw new RuntimeException('image too large even at low quality');
}

/** True for a file this site will publish as a hero image. Used by the build too. */
function localBlogImageValid(string $file): ?array
{
    if (!is_file($file) || is_link($file)) return null;
    $size = filesize($file);
    if ($size === false || $size < 1000 || $size > LOCAL_BLOG_IMAGE_MAX_BYTES) return null;
    $head = (string)file_get_contents($file, false, null, 0, 16);
    if (substr($head, 0, 4) !== 'RIFF' || substr($head, 8, 4) !== 'WEBP') return null;
    $info = @getimagesize($file);
    if ($info === false || $info[2] !== IMAGETYPE_WEBP || $info[0] < 400 || $info[0] > 2000 || $info[1] < 200) return null;
    return ['width' => $info[0], 'height' => $info[1]];
}

function localBlogImageLedger(string $imagesDir): array
{
    $file = $imagesDir . '/ledger.json';
    if (!is_file($file)) return [];
    $data = json_decode((string)file_get_contents($file), true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('ledger is not an object');
    return $data;
}

function localBlogImageSaveLedger(string $imagesDir, array $ledger): void
{
    if (!is_dir($imagesDir) && !mkdir($imagesDir, 0775, true)) throw new RuntimeException('cannot create ' . $imagesDir);
    ksort($ledger);
    $ledger = array_slice($ledger, -120, null, true); // keep about four months
    $tmp = $imagesDir . '/ledger.json.tmp';
    file_put_contents($tmp, json_encode($ledger, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
    if (!rename($tmp, $imagesDir . '/ledger.json')) throw new RuntimeException('cannot write ledger');
}

/**
 * Reserve today's single image for today's post. Returns the post id, or '' with a reason.
 * The caller commits the ledger before calling the API.
 */
function localBlogImageReserve(array $posts, string $imagesDir, string $today, string &$reason): string
{
    $ledger = localBlogImageLedger($imagesDir);
    if (isset($ledger[$today])) { $reason = "today's image is already used ({$ledger[$today]['status']})"; return ''; }
    foreach ($posts as $id => $post) {
        if ($post['date'] !== $today) continue;
        if (is_file($imagesDir . '/' . $id . '.webp')) { $reason = "$id already has an image"; return ''; }
        if (isset($ledger[localBlogImageBatchKey($id)])) { $reason = "$id was already tried in an approved batch"; return ''; }
        $ledger[$today] = ['post' => $id, 'status' => 'reserved', 'calls' => 0, 'model' => LOCAL_BLOG_IMAGE_MODEL, 'tier' => 'flex'];
        localBlogImageSaveLedger($imagesDir, $ledger);
        return $id;
    }
    $reason = 'no post dated today';
    return '';
}

/** Ledger key of one post's image in an owner-approved batch. */
function localBlogImageBatchKey(string $id): string
{
    return 'post:' . $id;
}

/**
 * Reserve one image for each post of an owner-approved batch (dated today or later, so the
 * images are ready before the posts appear). Returns the reserved ids; $reasons explains skips.
 * Refuses the whole batch when it lists more than LOCAL_BLOG_IMAGE_BATCH_MAX posts.
 * The caller commits the ledger before calling the API.
 */
function localBlogImageReserveBatch(array $posts, array $ids, string $imagesDir, string $today, array &$reasons): array
{
    $ids = array_values(array_unique($ids));
    if ($ids === [] || count($ids) > LOCAL_BLOG_IMAGE_BATCH_MAX) { $reasons[] = 'a batch lists 1 to ' . LOCAL_BLOG_IMAGE_BATCH_MAX . ' posts'; return []; }
    $ledger = localBlogImageLedger($imagesDir);
    $tried = [];
    foreach ($ledger as $entry) if (is_array($entry) && isset($entry['post'])) $tried[(string)$entry['post']] = true;
    $out = [];
    foreach ($ids as $id) {
        if (!is_string($id) || !isset($posts[$id])) { $reasons[] = "$id: post not found"; continue; }
        if ((string)$posts[$id]['date'] < $today) { $reasons[] = "$id: dated before today"; continue; }
        if (is_file($imagesDir . '/' . $id . '.webp')) { $reasons[] = "$id: already has an image"; continue; }
        if (isset($tried[$id]) || isset($ledger[localBlogImageBatchKey($id)])) { $reasons[] = "$id: already tried"; continue; }
        $ledger[localBlogImageBatchKey($id)] = ['post' => $id, 'status' => 'reserved', 'calls' => 0, 'model' => LOCAL_BLOG_IMAGE_MODEL, 'tier' => 'flex', 'reserved_on' => $today];
        $out[] = $id;
    }
    if ($out !== []) localBlogImageSaveLedger($imagesDir, $ledger);
    return $out;
}

/** Ledger key of the day's one style preview. */
function localBlogImagePreviewKey(string $today): string
{
    return 'preview:' . $today;
}

/**
 * Reserve today's single style preview for an already published post (manual runs only).
 * Returns the post id, or '' with a reason. The caller commits the ledger before calling the API.
 */
function localBlogImageReservePreview(array $posts, string $id, string $imagesDir, string $today, string &$reason): string
{
    $ledger = localBlogImageLedger($imagesDir);
    $key = localBlogImagePreviewKey($today);
    if (isset($ledger[$key])) { $reason = "today's preview is already used ({$ledger[$key]['status']})"; return ''; }
    if (!isset($posts[$id])) { $reason = 'post not found'; return ''; }
    $ledger[$key] = ['post' => $id, 'status' => 'reserved', 'calls' => 0, 'model' => LOCAL_BLOG_IMAGE_MODEL, 'tier' => 'flex'];
    localBlogImageSaveLedger($imagesDir, $ledger);
    return $id;
}

/**
 * Generate the reserved image. $call(string $body): array{0:int,1:string} sends one request
 * (status 0 = network error or timeout). $sleep(int $seconds) waits before the one retry.
 * Returns 'ok' or 'failed: reason'. Never throws for API trouble.
 */
function localBlogImageGenerate(array $posts, string $id, string $imagesDir, string $today, callable $call, callable $sleep, bool $preview = false, bool $batch = false): string
{
    $ledgerKey = $batch ? localBlogImageBatchKey($id) : ($preview ? localBlogImagePreviewKey($today) : $today);
    $outDir = $preview ? $imagesDir . '/previews' : $imagesDir;
    $ledger = localBlogImageLedger($imagesDir);
    $entry = $ledger[$ledgerKey] ?? null;
    if (!is_array($entry) || ($entry['post'] ?? '') !== $id || ($entry['status'] ?? '') !== 'reserved' || (int)($entry['calls'] ?? 0) !== 0) {
        return 'failed: no fresh reservation for ' . $id . ($batch ? ' in the batch' : ' today');
    }
    if (!isset($posts[$id])) return 'failed: post not found';
    $body = localBlogImageRequestBody(localBlogImagePrompt($posts[$id]));
    $result = 'failed: no answer';
    for ($n = 1; $n <= LOCAL_BLOG_IMAGE_MAX_CALLS; $n++) {
        $entry['calls'] = $n;
        $ledger[$ledgerKey] = $entry;
        localBlogImageSaveLedger($imagesDir, $ledger); // count the call before it is made
        [$status, $answer] = $call($body);
        if ($status === 200) {
            try {
                $webp = localBlogImageToWebp(localBlogImageExtract($answer));
                if (!is_dir($outDir) && !mkdir($outDir, 0775, true)) throw new RuntimeException('cannot create ' . $outDir);
                $file = $outDir . '/' . $id . '.webp';
                file_put_contents($file . '.tmp', $webp, LOCK_EX);
                rename($file . '.tmp', $file);
                if (localBlogImageValid($file) === null) { @unlink($file); throw new RuntimeException('saved image failed validation'); }
                $result = 'ok';
            } catch (Throwable $e) {
                $result = 'failed: ' . $e->getMessage();
            }
            break; // a 200 answer may be billed: never ask again
        }
        $result = 'failed: HTTP ' . $status;
        if (($status !== 429 && $status !== 503) || $n === LOCAL_BLOG_IMAGE_MAX_CALLS) break;
        $sleep(60);
    }
    $entry['status'] = $result === 'ok' ? 'ok' : 'failed';
    $entry['note'] = substr($result, 0, 160);
    $entry['input'] = 'article';
    $ledger[$ledgerKey] = $entry;
    localBlogImageSaveLedger($imagesDir, $ledger);
    return $result;
}

function localBlogImageHttp(string $key): Closure
{
    return static function (string $body) use ($key): array {
        $ch = curl_init(LOCAL_BLOG_IMAGE_ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            // The key goes in a header, never in the URL, so it cannot show up in logs.
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $key, 'X-Server-Timeout: 600'],
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 660, // Flex requests can wait in a queue
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $answer = curl_exec($ch);
        $status = $answer === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$status, $answer === false ? '' : (string)$answer];
    };
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $opt = getopt('', ['reserve', 'reserve-preview', 'reserve-batch', 'batch:', 'batch-key', 'generate', 'preview', 'post:', 'posts:', 'images:', 'today:']);
    $root = dirname(__DIR__);
    $config = localBlogConfig($root);
    $today = (string)($opt['today'] ?? localBlogToday());
    $dirs = array_values(array_filter(array_map('trim', explode(',', (string)($opt['posts'] ?? '')))));
    $images = rtrim((string)($opt['images'] ?? ''), '/');
    if ($dirs === [] || $images === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $today)) { fwrite(STDERR, "usage: see file header\n"); exit(2); }
    $warnings = [];
    // A batch is made before its posts' dates, so it also loads posts held for a later day.
    $batchMode = isset($opt['reserve-batch']) || isset($opt['batch-key']);
    $posts = localBlogLoad($dirs, $config, $batchMode ? '9999-12-31' : $today, $warnings);
    if (isset($opt['reserve-batch'])) {
        $reasons = [];
        $ids = localBlogImageReserveBatch($posts, array_values(array_filter(array_map('trim', explode(',', (string)($opt['batch'] ?? ''))))), $images, $today, $reasons);
        foreach ($reasons as $r) fwrite(STDERR, "Skipped: $r\n");
        echo implode("\n", $ids);
        exit(0);
    }
    if (isset($opt['reserve'])) {
        $reason = '';
        $id = localBlogImageReserve($posts, $images, $today, $reason);
        if ($id === '') fwrite(STDERR, "No image today: $reason\n");
        echo $id;
        exit(0);
    }
    if (isset($opt['reserve-preview'])) {
        $reason = '';
        $id = localBlogImageReservePreview($posts, (string)($opt['post'] ?? ''), $images, $today, $reason);
        if ($id === '') fwrite(STDERR, "No preview today: $reason\n");
        echo $id;
        exit(0);
    }
    if (isset($opt['generate'])) {
        $key = (string)getenv('GEMINI_API_KEY');
        if ($key === '') { fwrite(STDERR, "GEMINI_API_KEY is not set; keeping the SVG.\n"); exit(0); }
        $result = localBlogImageGenerate($posts, (string)($opt['post'] ?? ''), $images, $today, localBlogImageHttp($key), static fn(int $s) => sleep($s), isset($opt['preview']), isset($opt['batch-key']));
        echo $result, "\n";
        exit(0); // a failed image never fails the blog: the SVG stays
    }
    fwrite(STDERR, "usage: --reserve or --generate\n");
    exit(2);
}
