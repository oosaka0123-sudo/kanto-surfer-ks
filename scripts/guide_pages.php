<?php
declare(strict_types=1);

/**
 * Surf guides /guides/{slug}/ (issue #87).
 *
 * Section order follows the Kansai KS editorial guide (白兎型): アクセス・地図 → 駐車場・設備 →
 * 波の特徴 → うねり・風向き → 入り方 → 注意点 → 観光 → (道の駅) → グルメ・温泉・宿泊 →
 * モデルコース → FAQ → 掲載募集. Kansai's 関連ブログ is replaced by the nine Kanto guides,
 * and every page ends with a numbered source list because Kanto requires 出典・確認日.
 *
 * Content lives in content/guides/{slug}.json. Every fact carries source ids; unknown facts are
 * written as 未確認 in the JSON itself. Nothing here invents prices, hours or shops.
 * All text is HTML-escaped; the JSON cannot inject markup.
 */

const GUIDE_SITE = 'https://kanto.rss7.net/';
/** 118番 is the Japan Coast Guard emergency number (国土交通白書2025 第4節「海上交通における安全対策」, checked 2026-12-01). */
const GUIDE_EMERGENCY_SOURCE = 'https://www.mlit.go.jp/hakusyo/mlit/r06/hakusho/r07/html/n2643000.html';
/** Source kind => label shown in the source list. 寄稿 marks contributed articles (the author's view, not an official statement). */
const GUIDE_SOURCE_KINDS = ['一次' => '一次情報', '準一次' => '準一次情報', '寄稿' => '寄稿記事・寄稿者の見解'];
const GUIDE_NEW_TAB = '<span class="ks-guide-sr">（新しいタブで開きます）</span>';

/** key => [English label, Japanese heading ({name} is replaced), TOC label, required] */
function guideSectionDefinitions(): array
{
    return [
        'access' => ['ACCESS &amp; MAP', 'アクセス・地図', 'アクセス', true],
        'parking' => ['PARKING &amp; FACILITIES', '駐車場・設備', '駐車場', true],
        'wave' => ['WAVE INFO', '{name}の波の特徴', '波の特徴', true],
        'swell' => ['SWELL &amp; WIND', 'うねり・風向きの目安', 'うねり目安', true],
        'level' => ['HOW TO ENTER', '初心者・中級者向けの入り方', '入り方', true],
        'caution' => ['CAUTION', '混雑・ローカル・注意点', '注意点', true],
        'sightseeing' => ['SIGHTSEEING', '観光', '観光', true],
        'roadside' => ['ROADSIDE STATION', '道の駅', '道の駅', false],
        'food_stay' => ['FOOD · ONSEN · STAY', '周辺グルメ・温泉・宿泊', 'グルメ・宿泊', true],
        'course' => ['RECOMMENDED COURSE', 'モデルコース', 'コース', true],
        'faq' => ['FAQ', 'よくある質問', 'FAQ', true],
    ];
}

function buildGuidePages(array $spots, string $contentDir): array
{
    $pages = [];
    foreach ($spots as $spot) {
        $slug = (string)$spot['slug'];
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) guideFail('Invalid guide slug: ' . $slug);
        $path = $contentDir . '/' . $slug . '.json';
        if (!is_file($path)) guideFail('Guide content missing for spot ' . $slug . ': ' . $path);
        $raw = file_get_contents($path);
        if ($raw === false) guideFail('Unable to read guide ' . $path);
        try { $guide = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (JsonException $e) { guideFail('Invalid guide JSON ' . $slug . ': ' . $e->getMessage()); }
        if (!is_array($guide)) guideFail('Guide root must be an object: ' . $slug);
        validateGuide($guide, $spot);
        $pages[$slug] = renderGuidePage($guide, $spot, $spots);
    }
    $extra = glob($contentDir . '/*.json') ?: [];
    if (count($extra) !== count($pages)) guideFail('content/guides has files that match no representative spot');
    return $pages;
}

function validateGuide(array $guide, array $spot): void
{
    $slug = (string)$spot['slug'];
    if (($guide['slug'] ?? null) !== $slug) guideFail('Guide slug mismatch: ' . $slug);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($guide['checked_at'] ?? ''))) guideFail('checked_at required: ' . $slug);
    foreach (['title_keywords', 'description', 'lead'] as $key) {
        if (!is_string($guide[$key] ?? null) || trim($guide[$key]) === '') guideFail($key . ' required: ' . $slug);
    }
    $map = $guide['map'] ?? null;
    if (!is_array($map) || !is_string($map['query'] ?? null) || $map['query'] === '') guideFail('map.query required: ' . $slug);

    $sources = $guide['sources'] ?? null;
    if (!is_array($sources) || $sources === []) guideFail('sources required: ' . $slug);
    $ids = [];
    foreach ($sources as $source) {
        $id = (string)($source['id'] ?? '');
        if ($id === '' || isset($ids[$id])) guideFail('Duplicate or empty source id in ' . $slug . ': ' . $id);
        if (!preg_match('~^https://[^\s"<>]+$~', (string)($source['url'] ?? ''))) guideFail('Source url must be https: ' . $slug . '/' . $id);
        if (!array_key_exists((string)($source['kind'] ?? ''), GUIDE_SOURCE_KINDS)) guideFail('Source kind must be 一次, 準一次 or 寄稿: ' . $slug . '/' . $id);
        if (!is_string($source['title'] ?? null) || !is_string($source['publisher'] ?? null)) guideFail('Source title/publisher required: ' . $slug . '/' . $id);
        $ids[$id] = 0;
    }

    $sections = $guide['sections'] ?? null;
    if (!is_array($sections)) guideFail('sections required: ' . $slug);
    foreach ($sections as $key => $_) {
        if (!isset(guideSectionDefinitions()[$key])) guideFail('Unknown section ' . $key . ' in ' . $slug);
    }
    foreach (guideSectionDefinitions() as $key => [, , , $required]) {
        if ($required && !isset($sections[$key])) guideFail('Required section ' . $key . ' missing in ' . $slug);
    }
    $faq = $sections['faq']['items'] ?? [];
    if (!is_array($faq) || $faq === []) guideFail('FAQ items required: ' . $slug);
    foreach ($faq as $item) {
        if (!is_string($item['q'] ?? null) || !is_string($item['a'] ?? null)) guideFail('FAQ q/a required: ' . $slug);
    }
    // Every rendered text field must be a non-empty string, so a JSON typo fails the build instead of printing blanks.
    $text = static function ($value, string $where) use ($slug): void {
        if (!is_string($value) || trim($value) === '') guideFail('Non-empty string required at ' . $where . ' in ' . $slug);
    };
    foreach ($guide['badges'] ?? [] as $i => $badge) $text($badge, 'badges[' . $i . ']');
    foreach ($sections as $key => $section) {
        if (!is_array($section)) guideFail('Section ' . $key . ' must be an object in ' . $slug);
        foreach (['intro', 'note'] as $field) if (isset($section[$field])) $text($section[$field], $key . '.' . $field);
        foreach ($section['items'] ?? [] as $i => $item) {
            if ($key !== 'faq') $text($item['text'] ?? null, $key . '.items[' . $i . '].text');
            if (isset($item['label'])) $text($item['label'], $key . '.items[' . $i . '].label');
        }
        foreach ($section['cards'] ?? [] as $i => $card) {
            $text($card['name'] ?? null, $key . '.cards[' . $i . '].name');
            if (isset($card['note'])) $text($card['note'], $key . '.cards[' . $i . '].note');
            guideCardLink($card);
        }
        foreach ($section['rows'] ?? [] as $i => $row) {
            $text($row['condition'] ?? null, $key . '.rows[' . $i . '].condition');
            $text($row['note'] ?? null, $key . '.rows[' . $i . '].note');
        }
        foreach ($section['plans'] ?? [] as $i => $plan) {
            $text($plan['name'] ?? null, $key . '.plans[' . $i . '].name');
            foreach ($plan['steps'] ?? [] as $j => $step) $text($step['text'] ?? null, $key . '.plans[' . $i . '].steps[' . $j . '].text');
        }
    }
    // Every cited id must exist, and every listed source must be cited at least once.
    $collect = static function ($node) use (&$collect, &$ids, $slug): void {
        if (!is_array($node)) return;
        if (isset($node['src'])) {
            if (!is_array($node['src'])) guideFail('src must be a list in ' . $slug);
            foreach ($node['src'] as $id) {
                if (!array_key_exists((string)$id, $ids)) guideFail('Unknown source id ' . $id . ' in ' . $slug);
                $ids[(string)$id]++;
            }
        }
        foreach ($node as $key => $child) if ($key !== 'src') $collect($child);
    };
    $collect($sections);
    foreach ($ids as $id => $count) if ($count === 0) guideFail('Source listed but never cited: ' . $slug . '/' . $id);
}

function renderGuidePage(array $guide, array $spot, array $spots): array
{
    $slug = (string)$spot['slug'];
    $name = (string)$spot['display_name'];
    $prefix = '../../';
    $sourceNumbers = [];
    foreach ($guide['sources'] as $i => $source) $sourceNumbers[(string)$source['id']] = $i + 1;
    $refs = static function (array $node) use ($sourceNumbers): string {
        $out = '';
        foreach ($node['src'] ?? [] as $id) {
            $n = $sourceNumbers[(string)$id];
            $out .= '<sup class="ks-guide-ref">[<a href="#src-' . $n . '" aria-label="出典' . $n . '">' . $n . '</a>]</sup>';
        }
        return $out;
    };

    $title = $name . 'サーフィンガイド｜' . $guide['title_keywords'] . '【関東サーファーKS】';
    $heading = $name . 'サーフィンガイド';
    $spotUrl = $prefix . 'spots/' . rawurlencode($slug) . '/';
    $canonical = GUIDE_SITE . 'guides/' . rawurlencode($slug) . '/';

    $body = '<div class="ks-guide">';
    $body .= '<p class="ks-lead">' . h($guide['lead']) . '</p>';
    if (!empty($guide['badges'])) {
        $body .= '<ul class="ks-guide-badges" aria-label="' . h($name) . 'の特徴">';
        foreach ($guide['badges'] as $badge) $body .= '<li>' . h((string)$badge) . '</li>';
        $body .= '</ul>';
    }
    $body .= '<p class="ks-guide-checked">情報確認日：' . h(guideDateJa((string)$guide['checked_at']))
        . '。料金・期間・設備は年度や季節で変わります。出かける前に<a href="#sources">出典</a>の公式ページと現地の掲示を確認してください。「未確認」は公式情報で確かめられなかった項目です。</p>';

    $defs = guideSectionDefinitions();
    $present = array_values(array_filter(array_keys($defs), static fn($k) => isset($guide['sections'][$k])));
    $body .= '<nav class="ks-guide-toc" aria-label="このページの目次"><strong>目次</strong>';
    foreach ($present as $key) $body .= '<a href="#' . h($key) . '">' . h($defs[$key][2]) . '</a>';
    $body .= '</nav>';

    $number = 0;
    $open = static function (string $id, string $english, string $headingText) use (&$number): string {
        $number++;
        return '<section class="ks-guide-section" id="' . h($id) . '" aria-labelledby="' . h($id) . '-title">'
            . '<p class="ks-guide-num"><span>' . sprintf('%02d', $number) . '</span>' . $english . '</p>'
            . '<h2 id="' . h($id) . '-title">' . h($headingText) . '</h2>';
    };

    foreach ($present as $key) {
        $section = $guide['sections'][$key];
        [$english, $jp] = $defs[$key];
        $body .= $open($key, $english, str_replace('{name}', $name, $jp));
        if (!empty($section['intro'])) $body .= '<p>' . h((string)$section['intro']) . '</p>';
        switch ($key) {
            case 'swell':
                $body .= renderGuideSwell($section, $spot, $refs);
                break;
            case 'sightseeing':
            case 'roadside':
            case 'food_stay':
                $body .= renderGuideCards($section['cards'] ?? [], $refs);
                break;
            case 'course':
                $body .= renderGuideCourse($section['plans'] ?? [], $refs);
                break;
            case 'faq':
                $body .= renderGuideFaq($section['items'] ?? [], $refs);
                break;
            default:
                $body .= renderGuideFacts($section['items'] ?? [], $refs);
        }
        if ($key === 'access') {
            $mapUrl = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode((string)$guide['map']['query']);
            $body .= '<div class="ks-guide-actions">'
                . '<a class="ks-cta" href="' . h($spotUrl) . '">' . h($name) . 'の最新波予報を見る <span aria-hidden="true">→</span></a>'
                . '<a class="ks-guide-map" href="' . h($mapUrl) . '" target="_blank" rel="noopener noreferrer">Googleマップで「' . h((string)$guide['map']['query']) . '」を検索 <span aria-hidden="true">↗</span>' . GUIDE_NEW_TAB . '</a>'
                . '</div>';
            if (!empty($guide['map']['note'])) $body .= '<p class="ks-guide-small">' . h((string)$guide['map']['note']) . '</p>';
        }
        if (!empty($section['note'])) $body .= '<p class="ks-note">' . h((string)$section['note']) . '</p>';
        if ($key === 'caution') $body .= renderGuideEmergency();
        $body .= '</section>';
    }

    $body .= $open('advertise', 'ADVERTISE WITH US', '掲載募集')
        . '<div class="ks-guide-advertise"><p>' . h($name) . '周辺のサーフショップ、飲食店、宿泊施設などの掲載・スポンサーのご相談をお問い合わせフォームで受け付けています。掲載の可否や条件はご相談のうえでご案内します。現在、このページに有料掲載はありません。</p>'
        . '<a class="ks-cta" href="' . h($prefix . 'contact/') . '">お問い合わせフォームへ <span aria-hidden="true">→</span></a></div></section>';

    $body .= $open('guides', 'KANTO SURF GUIDES', '関東のサーフィンガイド') . renderGuideIndex($spots, $slug, $prefix) . '</section>';

    $body .= $open('sources', 'SOURCES', '出典・確認日') . '<ol class="ks-guide-sources">';
    foreach ($guide['sources'] as $i => $source) {
        $body .= '<li id="src-' . ($i + 1) . '"><a href="' . h((string)$source['url']) . '" target="_blank" rel="noopener noreferrer">' . h((string)$source['title']) . GUIDE_NEW_TAB . '</a>'
            . '<span>' . h((string)$source['publisher']) . '（' . h(GUIDE_SOURCE_KINDS[(string)$source['kind']]) . '）／確認日 ' . h((string)($source['checked_at'] ?? $guide['checked_at'])) . '</span></li>';
    }
    $body .= '</ol><p class="ks-guide-small">波の向き・うねり・風の目安は関東サーファーKSの基準設定で、実波との照合を続けています。モデル波高は実際のブレイクサイズではありません。</p></section>';
    $body .= '</div>';

    $leadNav = '<nav class="ks-guide-crumbs" aria-label="パンくずリスト"><ol>'
        . '<li><a href="' . h($prefix) . '">ホーム</a></li>'
        . '<li><a href="' . h($spotUrl) . '">' . h($name) . 'の波予報</a></li>'
        . '<li aria-current="page">' . h($name) . 'ガイド</li></ol></nav>';

    $css = file_get_contents(dirname(__DIR__) . '/prototype/spot-forecast/guide-pages.css');
    if ($css === false) guideFail('Guide CSS could not be loaded');
    $jsonLd = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'ホーム', 'item' => GUIDE_SITE],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $name . 'の波予報', 'item' => GUIDE_SITE . 'spots/' . rawurlencode($slug) . '/'],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $heading, 'item' => $canonical],
                ],
            ],
            [
                '@type' => 'FAQPage',
                'mainEntity' => array_map(static fn(array $item): array => [
                    '@type' => 'Question',
                    'name' => (string)$item['q'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => (string)$item['a']],
                ], $guide['sections']['faq']['items']),
            ],
        ],
    ];
    $extraHead = "\n" . '  <meta property="og:type" content="article">'
        . "\n" . '  <meta property="og:site_name" content="関東サーファーKS">'
        . "\n" . '  <meta property="og:locale" content="ja_JP">'
        . "\n" . '  <meta property="og:title" content="' . h($title) . '">'
        . "\n" . '  <meta property="og:description" content="' . h((string)$guide['description']) . '">'
        . "\n" . '  <meta property="og:url" content="' . h($canonical) . '">'
        . "\n" . '  <meta name="twitter:card" content="summary">'
        . "\n" . '  <style id="ks-guide-styles">' . $css . '</style>'
        . "\n" . '  <script type="application/ld+json">'
        . json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR)
        . '</script>';

    return [
        'title' => $title,
        'description' => (string)$guide['description'],
        'heading' => $heading,
        'body' => $body,
        'lead_nav' => $leadNav,
        'extra_head' => $extraHead,
    ];
}

function renderGuideFacts(array $items, callable $refs): string
{
    if ($items === []) return '';
    $labelled = array_filter($items, static fn($i) => isset($i['label']));
    if (count($labelled) === count($items)) {
        $out = '<dl class="ks-guide-facts">';
        foreach ($items as $item) {
            $out .= '<div><dt>' . h((string)$item['label']) . '</dt><dd>' . h((string)$item['text']) . $refs($item) . '</dd></div>';
        }
        return $out . '</dl>';
    }
    $out = '<ul class="ks-guide-list">';
    foreach ($items as $item) {
        $out .= '<li>' . (isset($item['label']) ? '<strong>' . h((string)$item['label']) . '</strong>' : '') . h((string)$item['text']) . $refs($item) . '</li>';
    }
    return $out . '</ul>';
}

function renderGuideSwell(array $section, array $spot, callable $refs): string
{
    $rows = [
        ['海岸の向き', (string)($spot['coast_facing'] ?? '確認中'), 'KS基準'],
        ['反応しやすいうねり', (string)($spot['effective_swell'] ?? '確認中'), 'KS基準'],
        ['オフショア（岸から沖への風）の目安', (string)($spot['offshore'] ?? '確認中'), 'KS基準'],
    ];
    $out = '<div class="ks-guide-table-wrap"><table class="ks-guide-table"><thead><tr><th scope="col">うねり・風向き</th><th scope="col">状況の目安</th></tr></thead><tbody>';
    foreach ($rows as [$label, $value, $tag]) {
        $out .= '<tr><th scope="row">' . h($label) . '</th><td>' . h($value) . ' <span class="ks-guide-tag">' . h($tag) . '</span></td></tr>';
    }
    foreach ($section['rows'] ?? [] as $row) {
        $out .= '<tr><th scope="row">' . h((string)$row['condition']) . '</th><td>' . h((string)$row['note']) . $refs($row) . '</td></tr>';
    }
    $out .= '</tbody></table></div>';
    return $out . '<p class="ks-guide-small">「KS基準」は関東サーファーKSが予報の比較に使う設定値です。実波との照合は継続中で、良い波を保証するものではありません。</p>';
}

/**
 * Card links follow the Kansai KS guide (2026-12-09 owner request): no official-site links on cards.
 * go     => Googleマップの経路「{name}へ行く」
 * search => Googleマップ検索（「{ポイント名}周辺のグルメ」など）
 * yahoo  => Yahoo!トラベルの安い順（si1）一覧（「{ポイント名}周辺の宿泊施設」）
 * Citations stay as numbered refs; the card itself never links to a source page.
 */
function guideCardLink(array $card): array
{
    $kinds = array_values(array_filter(['go', 'search', 'yahoo'], static fn($k) => isset($card[$k])));
    if (count($kinds) !== 1) guideFail('Card needs exactly one of go/search/yahoo: ' . (string)($card['name'] ?? ''));
    $kind = $kinds[0];
    $value = $card[$kind];
    if (!is_string($value) || trim($value) === '') guideFail('Card ' . $kind . ' must be a non-empty string: ' . (string)($card['name'] ?? ''));
    $name = (string)$card['name'];
    switch ($kind) {
        case 'go':
            return ['https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($value), $name . 'へ行く'];
        case 'search':
            return ['https://www.google.com/maps/search/?api=1&query=' . rawurlencode($value), 'Googleマップで探す'];
        default:
            if (!preg_match('~^https://travel\.yahoo\.co\.jp/[A-Za-z0-9/._-]+/si1/$~', $value)) guideFail('yahoo must be a Yahoo!トラベル 安い順 (si1) URL: ' . $name);
            return [$value, 'Yahoo!トラベルで安い順に見る'];
    }
}

function renderGuideCards(array $cards, callable $refs): string
{
    if ($cards === []) return '';
    $out = '<ul class="ks-guide-cards">';
    foreach ($cards as $card) {
        [$url, $label] = guideCardLink($card);
        $sr = $label === (string)$card['name'] . 'へ行く' ? '' : '<span class="ks-guide-sr">' . h((string)$card['name']) . '：</span>';
        $link = '<a href="' . h($url) . '" class="ks-guide-card-link" target="_blank" rel="noopener noreferrer">' . $sr . h($label) . ' <span aria-hidden="true">→</span>' . GUIDE_NEW_TAB . '</a>';
        $out .= '<li class="ks-guide-card-tappable"><strong>' . h((string)$card['name']) . '</strong>'
            . (isset($card['note']) ? '<span>' . h((string)$card['note']) . $refs($card) . '</span>' : '')
            . $link . '</li>';
    }
    return $out . '</ul>';
}

/** Emergency numbers shown at the end of every caution section. 119 is the national fire/ambulance number. */
function renderGuideEmergency(): string
{
    return '<div class="ks-guide-emergency" role="note"><strong>緊急時の通報先</strong>'
        . '<p>海の事故や人が流されたときは<b>118番</b>（海上保安庁の緊急通報用電話番号）、けが・急病などの救急は<b>119番</b>に通報してください。'
        . '<a href="' . h(GUIDE_EMERGENCY_SOURCE) . '" target="_blank" rel="noopener noreferrer">国土交通省：海上交通における安全対策' . GUIDE_NEW_TAB . '</a></p></div>';
}

function renderGuideCourse(array $plans, callable $refs): string
{
    $out = '<div class="ks-guide-plans">';
    foreach ($plans as $plan) {
        $out .= '<article class="ks-guide-plan"><h3>' . h((string)$plan['name']) . '</h3><ol>';
        foreach ($plan['steps'] ?? [] as $step) $out .= '<li>' . h((string)$step['text']) . $refs($step) . '</li>';
        $out .= '</ol></article>';
    }
    return $out . '</div>';
}

function renderGuideFaq(array $items, callable $refs): string
{
    $out = '<div class="ks-guide-faq">';
    foreach ($items as $item) {
        $out .= '<details><summary>' . h((string)$item['q']) . '</summary><p>' . h((string)$item['a']) . $refs($item) . '</p></details>';
    }
    return $out . '</div>';
}

/** Nine guides grouped like the about page (fixed geographic order, no quality ranking). */
function renderGuideIndex(array $spots, string $currentSlug, string $prefix): string
{
    $groups = [];
    foreach ($spots as $spot) {
        $region = (string)($spot['region'] ?? '');
        $area = $region === '湘南' ? 'SHONAN / 湘南' : ($region === '茨城' ? 'IBARAKI / 茨城' : 'CHIBA / 千葉');
        $current = (string)$spot['slug'] === $currentSlug ? ' aria-current="page"' : '';
        $groups[$area][] = '<a href="' . h($prefix . 'guides/' . rawurlencode((string)$spot['slug']) . '/') . '"' . $current . '>' . h((string)$spot['display_name']) . 'ガイド</a>';
    }
    $out = '<div class="ks-area-grid ks-guide-index">';
    foreach ($groups as $area => $links) {
        $out .= '<div class="ks-area"><p class="ks-area-label">' . h($area) . '</p>' . implode('', $links) . '</div>';
    }
    return $out . '</div>';
}

/** Small neutral link from each spot forecast page to its guide (placed after the access map). */
function buildSpotGuideLink(array $spot, string $prefix): string
{
    $name = (string)$spot['display_name'];
    $href = $prefix . 'guides/' . rawurlencode((string)$spot['slug']) . '/';
    return '<nav class="spot-guide-link" aria-label="' . h($name . 'サーフィンガイド') . '" style="width:min(calc(100% - 16px),var(--max));margin:28px auto 0">'
        . '<a class="ks-guide-entry-card" href="' . h($href) . '" style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 18px;border:1px solid var(--line);border-radius:8px;color:var(--text);text-decoration:none;background:rgba(5,29,40,.28);font:700 15px/1.5 &quot;Yu Gothic&quot;,sans-serif">'
        . '<span><small style="display:block;color:var(--muted);font:700 10px/1.5 system-ui,sans-serif;letter-spacing:.14em">SURF GUIDE</small>' . h($name) . 'サーフィンガイド（駐車場・アクセス・周辺情報）</span><span aria-hidden="true">→</span></a></nav>';
}

function guideDateJa(string $date): string
{
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    return $y . '年' . $m . '月' . $d . '日';
}

function guideFail(string $message): void
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}
