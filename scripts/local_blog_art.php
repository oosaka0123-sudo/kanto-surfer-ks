<?php
declare(strict_types=1);

/**
 * 地域ブログの挿絵（SVG, 1200×630）。
 *
 * One picture = sky (scene) + the spot's landmark silhouette + sea + a motif for the
 * post's category. Everything is drawn here: no photos, no image APIs, no external files.
 * The same post always gets the same picture (seeded by date + slug).
 *
 *   scene:  night | sunset | day | dawn          (default from the category)
 *   motif:  lights | food | town | flowers | lanterns | waves   (default from the category)
 */

const LOCAL_BLOG_SCENES = ['night', 'sunset', 'day', 'dawn'];
const LOCAL_BLOG_ART_MOTIFS = ['lights', 'food', 'town', 'flowers', 'lanterns', 'waves'];
/** Older posts may still name the first abstract motifs; they map onto the new ones. */
const LOCAL_BLOG_LEGACY_MOTIFS = ['rings' => 'lights', 'bubbles' => 'food', 'grid' => 'town', 'sun' => 'flowers', 'arches' => 'lanterns'];
const LOCAL_BLOG_HORIZON = 430;

/** Landmark name shown in the picture's accessible title. */
const LOCAL_BLOG_LANDMARKS = [
    'kugenuma' => '江の島とシーキャンドル',
    'yuigahama' => '鎌倉の山並みと富士山',
    'oarai-onuki' => '大洗の海に立つ鳥居',
    'kashima-hirai' => '鹿島灘の風車',
    'katakai' => '九十九里の浜と漁船',
    'ichinomiya' => '一宮の浜の鳥居',
    'taito' => '太東埼の灯台',
    'onjuku' => '御宿の浜の月の沙漠像',
    'kamogawa-maruki' => '鴨川の島と松',
    'kanto' => '関東の海岸と富士山',
];

/** Thumbnails (cards) draw fewer particles so a list of 60 stays light. */
function lbaCount(int $n, ?bool $set = null): int
{
    static $lite = false;
    if ($set !== null) $lite = $set;
    return $lite ? max(1, intdiv($n * 2, 5)) : $n;
}

function lbaN(float $v): string
{
    $s = number_format($v, 1, '.', '');
    return str_ends_with($s, '.0') ? substr($s, 0, -2) : $s;
}

function lbaPalette(string $scene): array
{
    return [
        'night' => ['sky' => ['#050a22', '#17184a', '#3a2c66'], 'sea' => ['#101a46', '#040818'], 'land' => '#05081a', 'land2' => '#0c1230',
            'glow' => '#ffd27a', 'accent' => '#ff8fb1', 'soft' => '#9fb4ff', 'line' => '#c9d4ff'],
        'sunset' => ['sky' => ['#2a2a68', '#c4587a', '#ffb56b'], 'sea' => ['#6a3f72', '#1c1a44'], 'land' => '#24132f', 'land2' => '#46264e',
            'glow' => '#ffe0a0', 'accent' => '#ff7a59', 'soft' => '#ffc6a8', 'line' => '#ffe9d2'],
        'day' => ['sky' => ['#4aa6dd', '#9fd6f0', '#e6f5fb'], 'sea' => ['#1f93b8', '#0a5677'], 'land' => '#1d4656', 'land2' => '#3d7181',
            'glow' => '#ffffff', 'accent' => '#ffc94d', 'soft' => '#ffffff', 'line' => '#ffffff'],
        'dawn' => ['sky' => ['#22305a', '#7a82b6', '#f6c9a2'], 'sea' => ['#41608c', '#1a2c50'], 'land' => '#1a2240', 'land2' => '#3a4670',
            'glow' => '#fff0c4', 'accent' => '#f7a39c', 'soft' => '#ffe1cf', 'line' => '#fff3e4'],
    ][$scene];
}

/** Defaults: what a reader expects to see for each kind of story. */
function lbaDefaults(string $category, string $date): array
{
    $month = (int)substr($date, 5, 2);
    $season = $month >= 11 || $month <= 2 ? 'dawn' : 'day';
    return [
        'event' => ['night', 'lights'],
        'gourmet' => ['sunset', 'food'],
        'town' => ['day', 'town'],
        'season' => [$season, 'flowers'],
        'culture' => ['dawn', 'lanterns'],
        'ocean' => ['day', 'waves'],
    ][$category] ?? ['day', 'waves'];
}

// ------------------------------------------------------------------ sky and sea

function lbaSky(string $id, array $p, string $scene, Closure $r): array
{
    [$a, $b, $c] = $p['sky'];
    $h = LOCAL_BLOG_HORIZON;
    $s = '<linearGradient id="' . $id . 'sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $a . '"/><stop offset=".62" stop-color="' . $b . '"/><stop offset="1" stop-color="' . $c . '"/></linearGradient>';
    $s .= '<radialGradient id="' . $id . 'halo"><stop offset="0" stop-color="' . $p['glow'] . '" stop-opacity=".9"/><stop offset=".35" stop-color="' . $p['glow'] . '" stop-opacity=".35"/><stop offset="1" stop-color="' . $p['glow'] . '" stop-opacity="0"/></radialGradient>';
    $s .= '<radialGradient id="' . $id . 'warm"><stop offset="0" stop-color="' . $p['accent'] . '" stop-opacity=".75"/><stop offset="1" stop-color="' . $p['accent'] . '" stop-opacity="0"/></radialGradient>';
    $s .= '<linearGradient id="' . $id . 'sea" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $p['sea'][0] . '"/><stop offset="1" stop-color="' . $p['sea'][1] . '"/></linearGradient>';
    $defs = $s;
    $body = '<rect width="1200" height="' . $h . '" fill="url(#' . $id . 'sky)"/>';
    if ($scene === 'night' || $scene === 'dawn') {
        $stars = '';
        $n = lbaCount($scene === 'night' ? 46 : 14);
        for ($i = 0; $i < $n; $i++) {
            $stars .= sprintf('<circle cx="%d" cy="%d" r="%s" fill="#fff6dc" opacity="%.2f"/>', $r(10, 1190), $r(8, $scene === 'night' ? 300 : 160), lbaN($r(6, 22) / 10), $r(35, 95) / 100);
        }
        $body .= '<g class="ks-lb-twinkle">' . $stars . '</g>';
    }
    if ($scene === 'night') {
        $mx = $r(110, 240); $my = $r(150, 190);
        $body .= sprintf('<circle cx="%d" cy="%d" r="70" fill="url(#%shalo)" opacity=".45"/><circle cx="%d" cy="%d" r="30" fill="#fff4d6"/><circle cx="%d" cy="%d" r="27" fill="%s"/>', $mx, $my, $id, $mx, $my, $mx + 13, $my - 8, $a);
    } elseif ($scene === 'sunset') {
        $sx = $r(380, 520);
        $body .= sprintf('<circle cx="%d" cy="%d" r="230" fill="url(#%shalo)" opacity=".8"/><circle cx="%d" cy="%d" r="78" fill="#ffd98f"/>', $sx, $h - 10, $id, $sx, $h - 8);
    } elseif ($scene === 'day') {
        $body .= '<circle cx="1050" cy="95" r="120" fill="url(#' . $id . 'halo)" opacity=".7"/><circle cx="1050" cy="95" r="40" fill="#fff8de"/>';
        for ($i = 0; $i < 3; $i++) {
            $cx = $r(120, 900); $cy = $r(70, 210); $w = $r(90, 150);
            $body .= sprintf('<g fill="#ffffff" opacity=".75"><ellipse cx="%d" cy="%d" rx="%d" ry="%d"/><ellipse cx="%d" cy="%d" rx="%d" ry="%d"/><ellipse cx="%d" cy="%d" rx="%d" ry="%d"/></g>',
                $cx, $cy, $w, (int)($w * .22), $cx - (int)($w * .35), $cy - 12, (int)($w * .4), (int)($w * .25), $cx + (int)($w * .25), $cy - 16, (int)($w * .45), (int)($w * .3));
        }
    } else { // dawn
        $sx = $r(820, 980);
        $body .= sprintf('<circle cx="%d" cy="%d" r="200" fill="url(#%shalo)" opacity=".75"/><circle cx="%d" cy="%d" r="46" fill="#ffe7b8"/>', $sx, $h, $id, $sx, $h + 6);
    }
    return [$defs, $body];
}

function lbaFuji(float $x, float $w, float $peak, string $color, string $snow, float $op = 1.0): string
{
    $h = LOCAL_BLOG_HORIZON;
    $l = $x - $w / 2; $rt = $x + $w / 2; $tw = $w * .06;
    $base = sprintf('<path d="M%s %d L%s %s Q%s %s %s %s L%s %s L%s %d Z" fill="%s" opacity="%.2f"/>',
        lbaN($l), $h, lbaN($x - $tw), lbaN($peak), lbaN($x), lbaN($peak - 4), lbaN($x + $tw), lbaN($peak), lbaN($x + $tw), lbaN($peak), lbaN($rt), $h, $color, $op);
    $sy = $peak + ($h - $peak) * .3;
    $sx = ($sy - $peak) / ($h - $peak) * ($w / 2 - $tw);
    $snowPath = sprintf('<path d="M%s %s L%s %s Q%s %s %s %s L%s %s L%s %s L%s %s L%s %s L%s %s Z" fill="%s" opacity="%.2f"/>',
        lbaN($x - $tw), lbaN($peak), lbaN($x - $tw - $sx), lbaN($sy), lbaN($x - $tw - $sx * .6), lbaN($sy - 10), lbaN($x - $tw - $sx * .35), lbaN($sy - 2),
        lbaN($x - $sx * .1), lbaN($sy - 14), lbaN($x + $sx * .3), lbaN($sy - 3), lbaN($x + $tw + $sx * .55), lbaN($sy - 12), lbaN($x + $tw + $sx), lbaN($sy), lbaN($x + $tw), lbaN($peak), $snow, $op);
    return $base . $snowPath;
}

function lbaSea(string $id, array $p, float $lightX, string $scene, Closure $r): string
{
    $h = LOCAL_BLOG_HORIZON;
    $s = '<rect y="' . $h . '" width="1200" height="' . (630 - $h) . '" fill="url(#' . $id . 'sea)"/>';
    $lines = '';
    for ($i = 0, $m = lbaCount(26); $i < $m; $i++) {
        $y = $h + 8 + $i * 195 / $m + $r(0, 4);
        $w = $r(40, 160) * (1 + $i / $m);
        $x = $r(0, 1200);
        $lines .= sprintf('<rect x="%s" y="%s" width="%s" height="%s" rx="1.5" fill="%s" opacity="%.2f"/>', lbaN($x), lbaN($y), lbaN($w), lbaN(1.2 + $i * 2 / $m), $p['line'], $r(8, 22) / 100);
    }
    $s .= '<g class="ks-lb-shimmer">' . $lines . '</g>';
    // Reflection column under the main light source.
    $col = '';
    for ($i = 0; $i < 14; $i++) {
        $y = $h + 6 + $i * 13;
        $w = 14 + $i * 5 + $r(0, 12);
        $col .= sprintf('<rect x="%s" y="%s" width="%s" height="3" rx="1.5" fill="%s" opacity="%.2f"/>', lbaN($lightX - $w / 2 + $r(-8, 8)), lbaN($y), lbaN($w), $p['glow'], max(.12, .75 - $i * .045));
    }
    $s .= '<g class="ks-lb-twinkle">' . $col . '</g>';
    return $s;
}

// ------------------------------------------------------------------ landmarks

/** @return array{0:string,1:float} silhouette SVG and the x of its main light/reflection */
function lbaLandmark(string $area, string $id, array $p, string $scene, Closure $r): array
{
    $h = LOCAL_BLOG_HORIZON;
    $land = $p['land']; $land2 = $p['land2'];
    $lit = $scene === 'night' || $scene === 'sunset' || $scene === 'dawn';
    switch ($area) {
        case 'kugenuma': // 江の島 + 江の島シーキャンドル + 弁天橋, Fuji far left
            $s = lbaFuji(230, 360, 290, $land2, '#e9eef8', .55);
            $s .= '<path d="M590 ' . ($h + 2) . ' C640 420 676 384 716 368 C756 352 792 322 842 314 C892 306 934 320 974 342 C1024 366 1066 396 1140 ' . ($h + 2) . ' Z" fill="' . $land . '"/>';
            $trees = '';
            for ($x = 700; $x <= 1060; $x += 22) {
                $t = ($x - 842) / 160; $y = 318 + 34 * $t * $t + $r(-4, 3);
                $trees .= sprintf('<circle cx="%d" cy="%s" r="%d" fill="%s"/>', $x, lbaN($y), $r(11, 17), $land);
            }
            $s .= $trees;
            // bridge with lamps
            $s .= '<rect x="300" y="' . ($h - 6) . '" width="310" height="5" fill="' . $land . '"/>';
            for ($x = 312; $x < 600; $x += 24) $s .= sprintf('<rect x="%d" y="%d" width="2" height="12" fill="%s"/><circle cx="%d" cy="%d" r="3" fill="%s"/>', $x, $h - 17, $land, $x + 1, $h - 18, $lit ? $p['glow'] : $p['land2']);
            // Sea Candle: slim tower, deck, lantern
            $tx = 842;
            $s .= sprintf('<path d="M%d 318 L%d 196 L%d 196 L%d 318 Z" fill="%s"/>', $tx - 11, $tx - 6, $tx + 6, $tx + 11, $land);
            $s .= sprintf('<path d="M%d 196 L%d 178 L%d 178 L%d 196 Z" fill="%s"/>', $tx - 26, $tx - 30, $tx + 30, $tx + 26, $land);
            $s .= sprintf('<rect x="%d" y="160" width="26" height="18" rx="3" fill="%s"/><path d="M%d 160 L%d 140 L%d 160 Z" fill="%s"/>', $tx - 13, $lit ? $p['glow'] : $land2, $tx - 15, $tx, $tx + 15, $land);
            if ($lit) {
                $s .= sprintf('<circle cx="%d" cy="168" r="110" fill="url(#%shalo)" class="ks-lb-pulse"/>', $tx, $id);
                // strings of light from the deck down to the island (the illumination)
                $strings = '';
                foreach ([-170, -110, -55, 55, 110, 170] as $k => $dx) {
                    $ex = $tx + $dx; $ey = 318 + abs($dx) * .28;
                    $strings .= sprintf('<path d="M%d 186 Q%s %s %s %s" fill="none" stroke="%s" stroke-width="1.2" opacity=".55"/>', $tx, lbaN($tx + $dx * .5), lbaN(222 + abs($dx) * .1), lbaN($ex), lbaN($ey), $p['glow']);
                    for ($j = 1; $j < 9; $j++) {
                        $t = $j / 9;
                        $bx = (1 - $t) * (1 - $t) * $tx + 2 * (1 - $t) * $t * ($tx + $dx * .5) + $t * $t * $ex;
                        $by = (1 - $t) * (1 - $t) * 186 + 2 * (1 - $t) * $t * (222 + abs($dx) * .1) + $t * $t * $ey;
                        $strings .= sprintf('<circle cx="%s" cy="%s" r="2.6" fill="%s"/>', lbaN($bx), lbaN($by), ($j + $k) % 3 ? $p['glow'] : $p['accent']);
                    }
                }
                $s .= '<g class="ks-lb-twinkle">' . $strings . '</g>';
            }
            return [$s, $tx];
        case 'yuigahama': // 鎌倉の山並み, Fuji, yachts
            $s = lbaFuji(860, 300, 312, $land2, '#eef2fa', .55);
            $s .= '<path d="M0 ' . $h . ' L0 330 C80 300 150 318 210 336 C270 300 340 296 400 330 C460 350 520 380 600 ' . $h . ' Z" fill="' . $land2 . '"/>';
            $s .= '<path d="M0 ' . $h . ' L0 372 C90 352 170 362 250 384 C330 370 420 380 480 ' . $h . ' Z" fill="' . $land . '"/>';
            for ($i = 0; $i < 3; $i++) {
                $x = 640 + $i * 140 + $r(-20, 20); $y = $h + 22 + $i * 18; $m = 50 - $i * 8;
                $s .= sprintf('<path d="M%d %d L%d %d L%d %d Z" fill="%s"/><path d="M%d %d L%d %d L%d %d Z" fill="%s" opacity=".85"/><path d="M%d %d L%d %d L%d %d L%d %d Z" fill="%s"/>',
                    $x, $y - $m, $x, $y, $x + (int)($m * .55), $y, $p['line'], $x - 2, $y - (int)($m * .8), $x - 2, $y, $x - (int)($m * .4), $y, $p['line'], $x - 22, $y + 2, $x + 30, $y + 2, $x + 22, $y + 10, $x - 16, $y + 10, $land);
            }
            return [$s, 300];
        case 'oarai-onuki': // 神磯の鳥居 on rocks
            $cx = 780;
            $s = '<path d="M620 ' . ($h + 14) . ' L650 410 L690 402 L720 384 L760 392 L800 378 L846 396 L880 390 L920 412 L950 ' . ($h + 14) . ' Z" fill="' . $land . '"/>';
            $s .= lbaTorii($cx, 384, 150, $lit ? '#d9553f' : $land, $land);
            for ($i = 0; $i < 7; $i++) $s .= sprintf('<path d="M%d %d q14 -18 28 0" fill="none" stroke="%s" stroke-width="3" stroke-linecap="round" opacity=".7"/>', 610 + $i * 50 + $r(-8, 8), $h + 16 + $r(-3, 6), $p['line']);
            return [$s, $cx];
        case 'kashima-hirai': // wind turbines along the coast
            $s = '<path d="M380 ' . $h . ' C520 418 820 414 1200 404 L1200 ' . $h . ' Z" fill="' . $land . '"/>';
            $xs = [520, 660, 800, 930, 1060, 1170];
            foreach ($xs as $i => $x) {
                $ht = 150 + ($i % 3) * 30 + $r(0, 20); $top = 412 - $ht;
                $s .= sprintf('<path d="M%s 414 L%s %d L%s %d L%s 414 Z" fill="%s"/>', lbaN($x - 4), lbaN($x - 1.5), $top, lbaN($x + 1.5), $top, lbaN($x + 4), $land);
                $blades = '';
                foreach ([0, 120, 240] as $a) $blades .= sprintf('<path d="M0 0 L-4 -6 L0 -%d L4 -6 Z" transform="rotate(%d)" fill="%s"/>', (int)($ht * .42), $a + $r(0, 40), $land);
                $s .= sprintf('<g transform="translate(%d %d)"><g class="ks-lb-spin">%s</g><circle r="5" fill="%s"/></g>', $x, $top, $blades, $land);
                if ($lit) $s .= sprintf('<circle cx="%d" cy="%d" r="3.5" fill="#ff5a5a" class="ks-lb-blink"/>', $x, $top - 2);
            }
            return [$s, 300];
        case 'katakai': // long beach, pine line, fishing boats on the sand
            $s = '<path d="M0 ' . ($h - 6) . ' L1200 ' . ($h - 10) . ' L1200 ' . ($h + 34) . ' C900 ' . ($h + 26) . ' 400 ' . ($h + 30) . ' 0 ' . ($h + 38) . ' Z" fill="' . $land2 . '"/>';
            $pines = '';
            for ($x = 0; $x < 1200; $x += 26) { $ht = $r(18, 34); $pines .= sprintf('<path d="M%d %d L%d %d L%d %d Z" fill="%s"/>', $x, $h - 6, $x + 13, $h - 6 - $ht, $x + 26, $h - 6, $land); }
            $s .= $pines;
            foreach ([[700, 1.0], [880, .8]] as [$x, $k]) {
                $s .= sprintf('<g transform="translate(%d %d) scale(%s)"><path d="M-70 0 L70 0 L52 26 L-58 26 Z" fill="%s"/><rect x="-6" y="-38" width="5" height="38" fill="%s"/><rect x="-40" y="-16" width="40" height="16" rx="2" fill="%s"/></g>', $x, $h + 4, lbaN($k), $land, $land, $land);
            }
            return [$s, 980];
        case 'ichinomiya': // torii on the beach + surfers
            $s = '<path d="M520 ' . ($h + 30) . ' C640 ' . ($h - 4) . ' 980 ' . ($h - 10) . ' 1200 ' . ($h - 6) . ' L1200 ' . ($h + 40) . ' Z" fill="' . $land2 . '"/>';
            $s .= lbaTorii(900, $h + 4, 190, $lit ? '#d9553f' : $land, $land);
            foreach ([[250, 1.0], [400, .8]] as [$x, $k]) $s .= lbaSurfer($x, $h + 34, $k, $land);
            return [$s, 900];
        case 'taito': // cliff + 太東埼灯台 with beams
            $s = '<path d="M620 ' . ($h + 4) . ' C660 380 690 344 740 330 L1200 312 L1200 ' . ($h + 4) . ' Z" fill="' . $land . '"/>';
            for ($x = 760; $x < 1200; $x += 30) $s .= sprintf('<circle cx="%d" cy="%d" r="%d" fill="%s"/>', $x, 320 + $r(-6, 2), $r(12, 18), $land);
            $lx = 980;
            if ($lit) $s .= sprintf('<path d="M%d 222 L520 150 L520 230 Z" fill="%s" opacity=".18" class="ks-lb-pulse"/><path d="M%d 222 L1200 170 L1200 250 Z" fill="%s" opacity=".12"/>', $lx, $p['glow'], $lx, $p['glow']);
            $s .= sprintf('<path d="M%d 316 L%d 236 L%d 236 L%d 316 Z" fill="%s"/><rect x="%d" y="226" width="32" height="10" fill="%s"/><rect x="%d" y="210" width="20" height="16" rx="2" fill="%s"/><path d="M%d 210 L%d 196 L%d 210 Z" fill="%s"/>',
                $lx - 16, $lx - 11, $lx + 11, $lx + 16, $scene === 'day' ? '#f4f7fb' : $land2, $lx - 16, $land, $lx - 10, $lit ? $p['glow'] : $land2, $lx - 12, $lx, $lx + 12, $land);
            if ($lit) $s .= sprintf('<circle cx="%d" cy="218" r="70" fill="url(#%shalo)" class="ks-lb-pulse"/>', $lx, $id);
            return [$s, $lx];
        case 'onjuku': // sand dune and the two camels of 月の沙漠
            $s = '<path d="M380 ' . ($h + 40) . ' C560 ' . ($h - 16) . ' 860 ' . ($h - 30) . ' 1200 ' . ($h - 8) . ' L1200 ' . ($h + 60) . ' Z" fill="' . $land2 . '"/>';
            $s .= lbaCamel(760, $h - 8, 1.0, $land) . lbaCamel(930, $h - 14, .92, $land);
            return [$s, 520];
        case 'kamogawa-maruki': // rocky islets with pines + boat
            $s = '';
            foreach ([[720, 150, 70], [900, 110, 52], [1040, 70, 34]] as [$x, $w, $ht]) {
                $s .= sprintf('<path d="M%d %d C%d %d %d %d %d %d C%d %d %d %d %d %d Z" fill="%s"/>', $x - $w, $h + 4, $x - $w * .7, $h - $ht, $x - $w * .2, $h - $ht - 10, $x, $h - $ht - 8, $x + $w * .3, $h - $ht - 6, $x + $w * .8, $h - $ht * .6, $x + $w, $h + 4, $land);
                $s .= lbaPine($x - (int)($w * .1), $h - $ht - 6, $ht / 70, $land);
            }
            $s .= sprintf('<g transform="translate(360 %d)"><path d="M-44 0 L44 0 L32 16 L-36 16 Z" fill="%s"/><rect x="-4" y="-26" width="4" height="26" fill="%s"/><path d="M0 -26 L22 -6 L0 -6 Z" fill="%s" opacity=".9"/></g>', $h + 30, $land, $land, $p['line']);
            return [$s, 600];
        default: // kanto: Fuji + headlands
            $s = lbaFuji(600, 420, 250, $land2, '#eef2fa', .6);
            $s .= '<path d="M0 ' . $h . ' L0 380 C80 366 160 380 230 ' . $h . ' Z" fill="' . $land . '"/><path d="M940 ' . $h . ' C1000 388 1090 372 1200 376 L1200 ' . $h . ' Z" fill="' . $land . '"/>';
            return [$s, 600];
    }
}

function lbaTorii(float $cx, float $base, float $height, string $color, string $dark): string
{
    $w = $height * .9; $top = $base - $height;
    $pw = $height * .07;
    $s = sprintf('<rect x="%s" y="%s" width="%s" height="%s" fill="%s"/><rect x="%s" y="%s" width="%s" height="%s" fill="%s"/>',
        lbaN($cx - $w * .33 - $pw / 2), lbaN($top + $height * .12), lbaN($pw), lbaN($height * .88), $color, lbaN($cx + $w * .33 - $pw / 2), lbaN($top + $height * .12), lbaN($pw), lbaN($height * .88), $color);
    $s .= sprintf('<rect x="%s" y="%s" width="%s" height="%s" fill="%s"/>', lbaN($cx - $w * .42), lbaN($top + $height * .26), lbaN($w * .84), lbaN($height * .06), $color); // nuki
    $s .= sprintf('<path d="M%s %s Q%s %s %s %s L%s %s Q%s %s %s %s Z" fill="%s"/>',
        lbaN($cx - $w * .56), lbaN($top - $height * .03), lbaN($cx), lbaN($top + $height * .06), lbaN($cx + $w * .56), lbaN($top - $height * .03),
        lbaN($cx + $w * .5), lbaN($top + $height * .09), lbaN($cx), lbaN($top + $height * .15), lbaN($cx - $w * .5), lbaN($top + $height * .09), $color); // kasagi
    $s .= sprintf('<rect x="%s" y="%s" width="%s" height="%s" fill="%s"/>', lbaN($cx - $pw * .4), lbaN($top + $height * .12), lbaN($pw * .8), lbaN($height * .14), $color);
    return $s;
}

function lbaSurfer(float $x, float $y, float $k, string $c): string
{
    return sprintf('<g transform="translate(%s %s) scale(%s)" fill="%s"><path d="M-34 0 Q0 -8 36 -2 Q0 6 -34 0 Z"/><path d="M-4 -4 L-10 -26 L-2 -40 L6 -26 L10 -4 L6 -4 L2 -22 L-4 -6 Z"/><circle cx="-1" cy="-46" r="6"/><path d="M-6 -34 L-26 -28 L-24 -25 L-4 -29 Z M4 -34 L22 -42 L23 -38 L6 -30 Z"/></g>', lbaN($x), lbaN($y), lbaN($k), $c);
}

function lbaCamel(float $x, float $y, float $k, string $c): string
{
    // A camel walking left with a rider (the 月の沙漠 statue motif), drawn as one silhouette.
    $body = 'M-60 -60 C-50 -92 -18 -104 0 -86 C14 -104 40 -96 52 -70 C60 -56 58 -44 48 -40 L46 0 L38 0 L36 -36 L14 -36 L10 0 L2 0 L2 -40 L-30 -40 L-34 0 L-42 0 L-44 -42 C-52 -46 -58 -52 -60 -60 Z';
    $neck = 'M-58 -62 C-74 -70 -82 -92 -90 -104 L-104 -104 L-108 -98 L-94 -94 C-90 -80 -86 -66 -66 -52 Z';
    $rider = 'M-8 -98 L-14 -132 C-14 -142 -2 -148 6 -140 L10 -128 L4 -98 Z M-2 -148 m-8 0 a8 8 0 1 0 16 0 a8 8 0 1 0 -16 0';
    return sprintf('<g transform="translate(%s %s) scale(%s)" fill="%s"><path d="%s"/><path d="%s"/><path d="%s"/></g>', lbaN($x), lbaN($y), lbaN($k), $c, $body, $neck, $rider);
}

function lbaPine(float $x, float $y, float $k, string $c): string
{
    return sprintf('<g transform="translate(%s %s) scale(%s)" fill="%s"><path d="M-3 0 C-6 -20 4 -36 -2 -56 L3 -56 C10 -36 2 -18 4 0 Z"/><ellipse cx="-14" cy="-56" rx="26" ry="8"/><ellipse cx="10" cy="-70" rx="22" ry="7"/><ellipse cx="-4" cy="-82" rx="16" ry="6"/></g>', lbaN($x), lbaN($y), lbaN($k), $c);
}

// ------------------------------------------------------------------ category motifs

function lbaMotif(string $motif, string $id, array $p, string $scene, string $date, Closure $r): string
{
    switch ($motif) {
        case 'lights': // garland of bulbs across the top + bokeh sparkles
            $s = '<path d="M-20 40 Q300 118 600 74 T1220 70" fill="none" stroke="' . $p['land'] . '" stroke-width="2" opacity=".8"/>';
            $bulbs = '';
            for ($i = 0; $i <= 24; $i++) {
                $t = $i / 24; $x = -20 + 1240 * $t;
                $y = $t < .5 ? 40 + 2 * (1 - 2 * $t) * (2 * $t) * 78 + (2 * $t) ** 2 * 34 : 74 + 2 * (2 - 2 * $t) * (2 * $t - 1) * (-4) + 0;
                $col = [$p['glow'], $p['accent'], '#9ee6ff', '#b8ffb0'][$i % 4];
                $bulbs .= sprintf('<circle cx="%s" cy="%s" r="20" fill="url(#%shalo)" opacity=".7"/><circle cx="%s" cy="%s" r="4.5" fill="%s"/>', lbaN($x), lbaN($y + 8), $id, lbaN($x), lbaN($y + 8), $col);
            }
            $s .= '<g class="ks-lb-twinkle">' . $bulbs . '</g>';
            $bokeh = '';
            for ($i = 0, $m = lbaCount(22); $i < $m; $i++) {
                $bokeh .= sprintf('<circle cx="%d" cy="%d" r="%d" fill="url(#%s%s)" opacity="%.2f"/>', $r(20, 1180), $r(120, 600), $r(10, 30), $id, $i % 2 ? 'halo' : 'warm', $r(35, 80) / 100);
            }
            for ($i = 0; $i < 8; $i++) {
                $x = $r(40, 1160); $y = $r(110, 580); $m = $r(7, 14);
                $bokeh .= sprintf('<path d="M%d %d L%s %s L%d %d L%s %s L%d %d L%s %s L%d %d L%s %s Z" fill="#fffbe8"/>', $x, $y - $m, lbaN($x + $m * .22), lbaN($y - $m * .22), $x + $m, $y, lbaN($x + $m * .22), lbaN($y + $m * .22), $x, $y + $m, lbaN($x - $m * .22), lbaN($y + $m * .22), $x - $m, $y, lbaN($x - $m * .22), lbaN($y - $m * .22));
            }
            return '<g class="ks-lb-float">' . $bokeh . '</g>' . $s;
        case 'food': // a bowl (e.g. shirasu-don) with steam and chopsticks on a wooden counter
            $s = '<rect y="560" width="1200" height="70" fill="#5a3a24"/><rect y="560" width="1200" height="6" fill="#7a5233"/>';
            $s .= '<g transform="translate(250 560)">'
                . '<ellipse cx="0" cy="-2" rx="150" ry="16" fill="#000" opacity=".25"/>'
                . '<path d="M-140 -78 C-130 -10 -70 0 0 0 C70 0 130 -10 140 -78 Z" fill="#1f3550"/>'
                . '<path d="M-140 -78 C-130 -46 -70 -36 0 -36 C70 -36 130 -46 140 -78 Z" fill="#2c4a70" opacity=".8"/>'
                . '<ellipse cx="0" cy="-78" rx="140" ry="22" fill="#f4efe4"/>';
            $top = '';
            for ($i = 0, $m = lbaCount(70); $i < $m; $i++) {
                $a = $r(0, 628) / 100; $d = $r(0, 120);
                $top .= sprintf('<rect x="%s" y="%s" width="9" height="2.4" rx="1.2" transform="rotate(%d %s %s)" fill="#fffaf0"/>', lbaN(cos($a) * $d), lbaN(-80 + sin($a) * $d * .16), $r(0, 180), lbaN(cos($a) * $d), lbaN(-80 + sin($a) * $d * .16));
            }
            $s .= $top . '<circle cx="-30" cy="-86" r="9" fill="#ffcf3a"/><path d="M20 -90 q16 -8 30 0 q-14 6 -30 0 Z" fill="#6bb36b"/><path d="M40 -86 q14 -10 28 -2 q-12 8 -28 2 Z" fill="#4d9a52"/>';
            $s .= '<rect x="70" y="-150" width="200" height="6" rx="3" transform="rotate(18 70 -150)" fill="#c8915a"/><rect x="80" y="-136" width="200" height="6" rx="3" transform="rotate(14 80 -136)" fill="#b07a45"/>';
            $steam = '';
            foreach ([-60, 0, 60] as $dx) $steam .= sprintf('<path d="M%d -112 c-14 -20 14 -34 0 -54 c-14 -20 14 -34 0 -54" fill="none" stroke="#ffffff" stroke-width="4" stroke-linecap="round" opacity=".55"/>', $dx);
            $s .= '<g class="ks-lb-steam">' . $steam . '</g></g>';
            return $s;
        case 'town': // a row of small seaside shops with lit windows
            $s = '<rect y="548" width="1200" height="82" fill="' . $p['land'] . '"/>';
            $x = 0; $i = 0;
            while ($x < 1200) {
                $w = $r(80, 130); $ht = $r(60, 110); $y = 548 - $ht;
                $roof = $i % 2 ? sprintf('<path d="M%d %d L%d %d L%d %d Z" fill="%s"/>', $x - 6, $y, $x + (int)($w / 2), $y - $r(24, 40), $x + $w + 6, $y, $p['land']) : sprintf('<rect x="%d" y="%d" width="%d" height="8" fill="%s"/>', $x - 4, $y - 8, $w + 8, $p['land']);
                $s .= $roof . sprintf('<rect x="%d" y="%d" width="%d" height="%d" fill="%s"/>', $x, $y, $w, $ht, $p['land2']);
                for ($wx = $x + 14; $wx < $x + $w - 20; $wx += 30) {
                    $s .= sprintf('<rect x="%d" y="%d" width="16" height="18" rx="2" fill="%s" opacity="%.2f"/>', $wx, $y + 14, $p['glow'], $scene === 'day' ? .55 : .9);
                }
                if ($i % 3 === 1) $s .= sprintf('<rect x="%d" y="%d" width="%d" height="16" fill="%s"/>', $x + 10, 548 - 40, $w - 20, $p['accent']); // noren / awning
                $x += $w + $r(6, 18); $i++;
            }
            return $s;
        case 'flowers':
            $month = (int)substr($date, 5, 2);
            if ($month >= 11 || $month <= 2) { // 水仙 (narcissus) - the Boso winter flower
                $s = '';
                foreach ([[90, 600, 1.1], [170, 616, .8], [1080, 604, 1.0], [1150, 620, .75]] as [$x, $y, $k]) {
                    $s .= sprintf('<g transform="translate(%d %d) scale(%s)"><path d="M0 0 C-4 -50 4 -90 0 -120" stroke="#3f7d4a" stroke-width="5" fill="none"/><path d="M-6 0 C-30 -40 -26 -80 -36 -110" stroke="#4f9a5a" stroke-width="4" fill="none"/>', $x, $y, lbaN($k));
                    foreach ([0, 60, 120, 180, 240, 300] as $a) $s .= sprintf('<ellipse cx="0" cy="-16" rx="8" ry="16" transform="translate(0 -128) rotate(%d)" fill="#fffdf2"/>', $a);
                    $s .= '<circle cx="0" cy="-128" r="9" fill="#ffc43a"/><circle cx="0" cy="-128" r="5" fill="#ff9f1a"/></g>';
                }
                return $s;
            }
            $leaves = ''; $isSpring = $month >= 3 && $month <= 5; $isAutumn = $month >= 9;
            for ($i = 0, $m = lbaCount(26); $i < $m; $i++) {
                $x = $r(0, 1200); $y = $r(20, 610); $a = $r(0, 360);
                if ($isSpring) $leaves .= sprintf('<path d="M0 -9 C7 -9 9 0 0 9 C-9 0 -7 -9 0 -9 Z" transform="translate(%d %d) rotate(%d)" fill="#ffc3d5" opacity=".9"/>', $x, $y, $a);
                elseif ($isAutumn) $leaves .= sprintf('<path d="M0 -14 L4 -5 L13 -6 L7 2 L10 11 L0 6 L-10 11 L-7 2 L-13 -6 L-4 -5 Z" transform="translate(%d %d) rotate(%d)" fill="%s" opacity=".9"/>', $x, $y, $a, $i % 2 ? '#e8662f' : '#f2b234');
                else $leaves .= sprintf('<path d="M-8 0 Q-4 -5 0 0 Q4 -5 8 0" transform="translate(%d %d)" fill="none" stroke="%s" stroke-width="2.5" stroke-linecap="round"/>', $x, (int)($y * .5), $p['land']); // gulls in summer
            }
            return '<g class="ks-lb-float">' . $leaves . '</g>';
        case 'lanterns': // paper lanterns (chochin) hanging from a cord
            $s = '<path d="M-20 20 Q600 90 1220 20" fill="none" stroke="' . $p['land'] . '" stroke-width="2.5"/>';
            foreach ([140, 330, 520, 710, 900, 1090] as $i => $x) {
                $t = ($x + 20) / 1240; $cy = 20 + 2 * (1 - $t) * $t * 70 * 2 * .5 + 34;
                $col = $i % 2 ? '#f6efe0' : '#d94a3a';
                $s .= sprintf('<g transform="translate(%d %s)"><line x1="0" y1="-30" x2="0" y2="-20" stroke="%s" stroke-width="2"/><rect x="-14" y="-22" width="28" height="6" rx="2" fill="#1a1a1a"/><ellipse cx="0" cy="12" rx="26" ry="34" fill="%s"/><rect x="-14" y="42" width="28" height="6" rx="2" fill="#1a1a1a"/>', $x, lbaN($cy), $p['land'], $col);
                for ($k = -2; $k <= 2; $k++) $s .= sprintf('<path d="M-26 %d Q0 %d 26 %d" fill="none" stroke="#000" stroke-width="1" opacity=".18"/>', 12 + $k * 11, 18 + $k * 11, 12 + $k * 11);
                $s .= sprintf('<circle cy="12" r="44" fill="url(#%swarm)" opacity="%.2f"/></g>', $id, $scene === 'day' ? .2 : .55);
            }
            return $s;
        default: // waves: a big breaking wave in the foreground with a surfer and gulls
            $s = '<linearGradient id="' . $id . 'wave" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#5fd0e6"/><stop offset=".45" stop-color="#1a9cc0"/><stop offset="1" stop-color="#075a7c"/></linearGradient>';
            $s .= '<path d="M-10 630 L-10 560 C60 540 140 500 220 470 C300 440 380 436 440 456 C496 474 520 512 500 540 C486 520 462 508 438 512 C410 518 402 548 430 570 C500 612 700 600 860 580 C1000 562 1100 570 1210 560 L1210 630 Z" fill="url(#' . $id . 'wave)"/>';
            $s .= '<path d="M150 492 C250 448 360 432 440 456 C496 474 520 512 500 540" fill="none" stroke="#ffffff" stroke-width="10" stroke-linecap="round" opacity=".95"/>';
            $s .= '<path d="M430 570 C520 610 700 598 860 580" fill="none" stroke="#ffffff" stroke-width="4" stroke-linecap="round" opacity=".55"/>';
            $foam = '';
            for ($i = 0, $m = lbaCount(40); $i < $m; $i++) $foam .= sprintf('<circle cx="%d" cy="%d" r="%d" fill="#ffffff" opacity="%.2f"/>', $r(420, 560), $r(430, 580), $r(2, 8), $r(45, 95) / 100);
            $s .= '<g class="ks-lb-twinkle">' . $foam . '</g>' . lbaSurfer(300, 486, 1.25, '#0b2533');
            foreach ([[820, 160], [870, 190], [760, 210]] as [$x, $y]) $s .= sprintf('<path d="M%d %d q10 -9 20 0 q10 -9 20 0" fill="none" stroke="%s" stroke-width="3" stroke-linecap="round"/>', $x, $y, $p['land']);
            return $s;
    }
}

/** The full illustration. $card: smaller, still version for list cards. */
function localBlogArt(array $post, array $config, string $idSuffix = '', bool $animate = true): string
{
    lbaCount(0, $idSuffix !== '');
    [$scene, $motif] = lbaDefaults((string)$post['category'], (string)$post['date']);
    if (isset($post['art']['scene'])) $scene = (string)$post['art']['scene'];
    if (isset($post['art']['motif'])) $motif = LOCAL_BLOG_LEGACY_MOTIFS[$post['art']['motif']] ?? (string)$post['art']['motif'];
    if (!in_array($scene, LOCAL_BLOG_SCENES, true)) $scene = 'day';
    if (!in_array($motif, LOCAL_BLOG_ART_MOTIFS, true)) $motif = 'waves';
    $area = isset(LOCAL_BLOG_LANDMARKS[$post['area']]) ? (string)$post['area'] : 'kanto';
    $r = localBlogRng($post['date'] . $post['slug']);
    $id = 'lb' . substr(hash('sha256', $post['slug'] . $idSuffix), 0, 8);
    $p = lbaPalette($scene);
    [$defs, $sky] = lbaSky($id, $p, $scene, $r);
    [$landmark, $lightX] = lbaLandmark($area, $id, $p, $scene, $r);
    $sea = lbaSea($id, $p, $lightX, $scene, $r);
    $fore = lbaMotif($motif, $id, $p, $scene, (string)$post['date'], $r);
    $label = LOCAL_BLOG_LANDMARKS[$area] . '（' . $config['areas'][$post['area']]['name'] . '）｜' . $config['categories'][$post['category']];
    // Card thumbnails are decorative (the card's own headline says what it is) and carry no
    // <title>: some live pages are parsed by tools that require a single <title> per page.
    $open = '<svg class="ks-lb-art' . ($animate ? ' ks-lb-animate' : '') . '" viewBox="0 0 1200 630" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg"';
    $head = $idSuffix !== ''
        ? $open . ' aria-hidden="true" focusable="false">'
        : $open . ' role="img" aria-labelledby="' . $id . 't"><title id="' . $id . 't">' . localBlogH('イラスト：' . $label) . '</title>';
    return $head
        . '<defs>' . $defs . '</defs>' . $sky . $sea . $landmark . $fore . '</svg>';
}
