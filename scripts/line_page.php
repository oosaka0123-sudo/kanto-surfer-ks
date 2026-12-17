<?php
declare(strict_types=1);

function lineCommunityPage(array $spots): array
{
    $title = '関東のサーフィン仲間募集｜湘南・千葉・茨城のLINEオープンチャット｜関東サーファーKS';
    $description = '関東でサーフィン仲間を探すなら、湘南・千葉北・千葉南・茨城のLINEオープンチャットへ。鵠沼や一宮、御宿、大洗、鹿嶋など海に行くエリアから参加先を選べます。初心者向けの自己紹介例、現地集合や相乗りの注意点も紹介します。';
    $url = 'https://kanto.rss7.net/line/';
    $image = 'https://kanto.rss7.net/media/line-community.jpg';
    $regions = [
        '湘南' => ['SHONAN', 'kugenuma', '朝のひと波を一緒に楽しめる人を探すなら、よく入る海岸と時間帯を添えて。'],
        '千葉北' => ['CHIBA NORTH', 'katakai', '片貝から太東まで、どこで入るか迷ったら、風向きや混雑の様子を聞いてみよう。'],
        '千葉南' => ['CHIBA SOUTH', 'onjuku', '御宿や鴨川へ足を延ばす週末に。出発するエリアや現地集合の希望を伝えよう。'],
        '茨城' => ['IBARAKI', 'oarai_onuki', '大洗や鹿嶋で一緒に海に入る仲間を募集。希望の海岸と集合時間、サーフィン歴を添えてみよう。'],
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
        <p>いつもの海で、次は誰かと。<br>湘南・千葉・茨城の仲間をLINEで探そう。</p>
        <a class="lc-join" href="#areas">エリアから選ぶ<span aria-hidden="true">↓</span></a>
      </section>
      <section id="areas">
        <p class="lc-label">01　/　OPENCHAT</p>
        <h2>よく行く海から選ぶ</h2>
        <p>地名を押すと波情報へ、緑のボタンを押すと各エリアのLINEオープンチャットへ移動します。</p>
        <div class="lc-grid">{$cards}</div>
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
      </section>
      <section class="lc-guide" aria-labelledby="lc-guide-title">
        <p class="lc-label">04　/　LOCAL GUIDE</p>
        <h2 id="lc-guide-title">関東でサーフィン仲間を探すコツ</h2>
        <p>「土曜の朝に一緒に波を見たい」「平日休みの人と月に一度通いたい」。同じ海に通う人でも、誘いやすい時間や海での過ごし方はさまざまです。LINEオープンチャットで仲間を募集するときは、まず次の休みにどんな一日を過ごしたいか、短く書いてみましょう。</p>
        <h3>湘南｜鵠沼・由比ヶ浜で朝の時間を合わせる</h3>
        <p>出勤前や家族との予定の合間に海へ行くなら、何時に上がるかまで書くと、短時間でも合流しやすくなります。電車で向かう人は、駅で待ち合わせるか、着替えを済ませて海岸で会うかも相談しておきましょう。</p>
        <blockquote>「平日の朝、鵠沼で一緒に波を見ませんか？　私は8時には海から上がります。早めに帰る方も歓迎です」</blockquote>
        <h3>千葉北｜片貝・一宮・太東で練習相手を見つける</h3>
        <p>初心者同士で誘い合うときは、サーフィン歴に加えて今練習していることを伝えてみましょう。「足のつく場所で板に立つ練習をしています」「横に滑る練習中です」と書くと、相手も一緒に練習する様子を想像できます。</p>
        <blockquote>「日曜は太東で小さな波に乗る練習をしたいです。初めに岸から海を見て、難しそうなら見学にしませんか？」</blockquote>
        <h3>千葉南｜御宿・鴨川への日帰りを計画する</h3>
        <p>遠方から集まる日は、出発前に連絡を取り合う時刻を決めておくと、移動中に行き先が変わってすれ違う心配が減ります。帰りに食事をしたい人と早く帰りたい人がいる場合は、海から上がったところでいったん解散すると気楽です。</p>
        <blockquote>「土曜は御宿に現地集合の予定です。鴨川・マルキも候補なので、金曜の夜に予報を見ながら行き先を相談できる方はいますか？」</blockquote>
        <h3>茨城｜大洗・大貫と鹿嶋・平井で合流する</h3>
        <p>茨城の海で仲間を探すなら、大洗方面と鹿嶋方面のどちらへ行けるかを最初に伝えましょう。初めて会う日は、日中に人通りのある公共の場所で待ち合わせ、ボードの色などを目印にすると、個人情報を出さずに合流できます。</p>
        <blockquote>「今度の日曜は大洗・大貫に行きます。白いロングボードが目印です。まずは海を見ながら少しお話ししませんか？」</blockquote>
        <h3>返事が来たら、海に入らない条件も相談しよう</h3>
        <p>待ち合わせが決まったら、当日の風や波、警報・注意報をどの時点で確認するか話し合いましょう。現地で流れが強かったり、一人でも不安を感じたりしたら、海に入らず次の機会に。募集を締め切ったら、元の投稿にひと言添えると、あとから読んだ人にも伝わります。</p>
        <a class="lc-return" href="#areas">エリア一覧に戻る ↑</a>
      </section>
    </div>
    HTML;
    return ['title' => $title, 'description' => $description, 'heading' => '関東のサーフィン仲間募集',
        'body' => $body, 'options' => ['extra_head' => $head, 'custom_intro' => true]];
}
