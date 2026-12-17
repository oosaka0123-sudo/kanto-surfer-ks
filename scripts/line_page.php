<?php
declare(strict_types=1);

function lineCommunityPage(array $spots): array
{
    $title = '関東のサーフィン仲間募集｜湘南・千葉のLINEオープンチャット｜関東サーファーKS';
    $description = '関東でサーフィン仲間を探すなら、湘南・千葉北・千葉南のLINEオープンチャットへ。鵠沼や一宮、御宿など海に行くエリアから参加先を選べます。初心者向けの自己紹介例、現地集合や相乗りの注意点も紹介します。';
    $url = 'https://kanto.rss7.net/line/';
    $image = 'https://kanto.rss7.net/media/line-community.jpg';
    $regions = [
        '湘南' => ['SHONAN', 'kugenuma', '朝のひと波を一緒に楽しめる人を探すなら、よく入る海岸と時間帯を添えて。'],
        '千葉北' => ['CHIBA NORTH', 'katakai', '片貝から太東まで、どこで入るか迷ったら、風向きや混雑の様子を聞いてみよう。'],
        '千葉南' => ['CHIBA SOUTH', 'onjuku', '御宿や鴨川へ足を延ばす週末に。出発するエリアや現地集合の希望を伝えよう。'],
    ];
    $cards = '';
    foreach ($regions as $region => [$en, $photo, $intro]) {
        $links = [];
        foreach ($spots as $spot) {
            if ($spot['region'] === $region) {
                $links[] = '<a href="../spots/' . h($spot['slug']) . '/">' . h($spot['display_name']) . '</a>';
            }
        }
        $points = implode('・', $links);
        $join = h(regionalLineUrl($region));
        $cards .= <<<HTML
        <article class="lc-card">
          <div class="lc-coast"><img src="../media/{$photo}-hero-poster.jpg" alt="" loading="lazy"><h3>{$region}<small>{$en}</small></h3></div>
          <div class="lc-info">
            <p class="lc-places">{$points}</p>
            <p>{$intro}</p>
            <a class="lc-join" href="{$join}" target="_blank" rel="noopener noreferrer">{$region}のLINEを開く<span aria-hidden="true">↗</span></a>
          </div>
        </article>
        HTML;
    }
    $schema = [
        '@context' => 'https://schema.org', '@type' => 'CollectionPage',
        'name' => $title, 'url' => $url, 'description' => $description, 'image' => $image, 'inLanguage' => 'ja',
        'breadcrumb' => ['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => '関東サーファーKS', 'item' => 'https://kanto.rss7.net/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'サーフィン仲間募集', 'item' => $url],
        ]],
    ];
    $head = '<meta property="og:type" content="website"><meta property="og:locale" content="ja_JP">'
        . '<meta property="og:site_name" content="関東サーファーKS"><meta property="og:url" content="' . $url . '">'
        . '<meta property="og:title" content="' . h($title) . '"><meta property="og:description" content="' . h($description) . '">'
        . '<meta property="og:image" content="' . $image . '"><meta property="og:image:alt" content="海辺を歩くサーフィン仲間のイメージ">'
        . '<meta name="twitter:card" content="summary_large_image">'
        . '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) . '</script>'
        . '<style>' . file_get_contents(__DIR__ . '/../prototype/spot-forecast/line-community.css') . '</style>';
    $body = <<<HTML
    <div class="lc-page">
      <nav aria-label="パンくず"><a href="../">ホーム</a>　/　サーフィン仲間募集</nav>
      <section class="lc-hero">
        <p class="lc-label">KANTO SURFER　/　LINE COMMUNITY</p>
        <h1>関東のサーフィン<br>仲間募集</h1>
        <p>いつもの海で、次は誰かと。<br>湘南・千葉の仲間をLINEで探そう。</p>
        <a class="lc-join" href="#areas">エリアから選ぶ<span aria-hidden="true">↓</span></a>
      </section>
      <section id="areas">
        <p class="lc-label">01　/　OPENCHAT</p>
        <h2>よく行く海から選ぶ</h2>
        <p>地名を押すと波情報へ、緑のボタンを押すと各エリアのLINEオープンチャットへ移動します。</p>
        <div class="lc-grid">{$cards}</div>
        <p class="lc-other">茨城へ行く方は、<a href="../spots/oarai-onuki/">大洗・大貫</a>と<a href="../spots/kashima-hirai/">鹿嶋・平井</a>の波情報もチェック。</p>
      </section>
      <section class="lc-start">
        <div><p class="lc-label">02　/　FIRST MESSAGE</p>
          <h2>最初のひと言</h2>
          <p>初心者も、久しぶりに海へ戻る方も、普段のスタイルや希望の曜日を書いてみましょう。募集の前に各ルームの参加条件と投稿ルールを確認してください。</p>
        </div>
        <div class="lc-example"><strong>仲間募集の投稿例</strong>
          <blockquote>はじめまして。土曜の朝に鵠沼で練習している初心者です。普段はひとりなので、現地集合で一緒に入れる方がいたらうれしいです！</blockquote>
        </div>
      </section>
      <section class="lc-faq"><p class="lc-label">03　/　BEFORE YOU JOIN</p>
        <h2>参加前によくある質問</h2>
        <details open><summary>普段のLINEの名前は見えますか？</summary>
          <p>オープンチャットでは、ルームごとにニックネームとアイコンを設定できます。投稿前に表示名を確認し、住所や電話番号、LINE IDは書き込まないでください。</p></details>
        <details><summary>相乗りや遠征の仲間を探すには？</summary>
          <p>募集が認められているルームで、行きたい海と曜日、出発する地域を伝えましょう。初対面では人目のある場所での現地集合がおすすめです。相乗りは交通費の分担や帰りの時間を事前に確認し、不安があれば断りましょう。</p></details>
        <details><summary>波情報を共有するときのマナーは？</summary>
          <p>見た時刻とエリアを添え、予報と現地の様子を区別しましょう。無断撮影や非公開ポイントの拡散、宣伝・勧誘は控えてください。海では現地のルールと最新の警報・注意報を優先してください。</p></details>
        <a class="lc-return" href="#areas">エリア一覧に戻る ↑</a>
      </section>
    </div>
    HTML;
    return ['title' => $title, 'description' => $description, 'heading' => '関東のサーフィン仲間募集',
        'body' => $body, 'options' => ['extra_head' => $head, 'custom_intro' => true]];
}
