<?php
declare(strict_types=1);

/**
 * Model profile page (/model/).
 * Content comes only from the profile the site owner supplied (2026-12-08).
 * Photos are the owner-supplied images resized to 1200px JPEG; hashes are pinned in modelMediaAssets().
 * Image colour: sakura pink x navy (owner-specified), scoped to .ks-model.
 */

function modelMediaAssets(): array
{
    return [
        // model-portrait-*.jpg are cropped from the owner-supplied 8-angle cut-out sheet (2027-01-01) onto a pale sakura background.
        'model-portrait-right.jpg' => '0cc227da691f329978a763d4a6f9878df8af1909a547fd199b9b2f5fc8d36c3c',
        'model-portrait-front.jpg' => '37b6b9ee325882efb449cf2418e1706cbc4bcd75a2133fef7fea9427c1438a17',
        'model-portrait-left.jpg' => 'f0262e0685b495602746dcb6028fd12415547ddaa1bebef916a6a9a36049a3f1',
        'model-wax.jpg' => '3c30fa02df065d05198054f65e1dbe6c07796c524dce7091359c82cb16a59ec3',
        'model-cafe.jpg' => '968c5150ea92cfb4622cf191d6135b67dba01403fe61f7e93b16d44e68b71447',
        'model-sea.jpg' => '99fa2e305e03dc3a9abc9a3af6f222f815029be43013e7873cf4509fece82eea',
    ];
}

$modelName = '藤沢 美緒';
$modelKana = 'ふじさわ みお';
$modelNameEn = 'Mio Fujisawa';
// Age is derived from the owner-supplied birth date at build time (JST), so it never goes stale.
$modelAge = (new DateTimeImmutable('1999-04-08', new DateTimeZone('Asia/Tokyo')))
    ->diff(new DateTimeImmutable('now', new DateTimeZone('Asia/Tokyo')))->y;

$modelBody = <<<HTML
<div class="ks-model">
<section class="ks-about-hero ks-model-hero">
  <div class="ks-model-hero__copy">
    <p class="ks-eyebrow">SURF MODEL</p>
    <h2>湘南の波と、<br>自然体で。</h2>
    <p class="ks-model-name">{$modelName}<span lang="en">{$modelNameEn}</span></p>
    <p class="ks-lead">神奈川県藤沢市出身、ホームポイントは鵠沼海岸。サーフィン歴15年の{$modelAge}歳のサーフィンインフルエンサーとして、関東の海と旅、カフェ、写真のある暮らしを発信しています。</p>
  </div>
  <figure class="ks-model-photo ks-model-photo--hero"><img src="/media/model-wax.jpg" width="1200" height="675" alt="江の島を背にビーチでサーフボードにワックスを塗る藤沢美緒" fetchpriority="high"></figure>
</section>

<section class="ks-section" aria-labelledby="model-profile-heading">
  <p class="ks-eyebrow">01 / PROFILE</p>
  <h2 id="model-profile-heading">プロフィール</h2>
  <dl class="ks-profile-list">
    <div><dt>名前</dt><dd>{$modelName}（{$modelKana}）</dd></div>
    <div><dt>英語表記</dt><dd lang="en">{$modelNameEn}</dd></div>
    <div><dt>生年月日</dt><dd>1999年4月8日（{$modelAge}歳）</dd></div>
    <div><dt>出身地</dt><dd>神奈川県藤沢市</dd></div>
    <div><dt>職業</dt><dd>サーフィンインフルエンサー</dd></div>
    <div><dt>身長</dt><dd>163cm</dd></div>
    <div><dt>血液型</dt><dd>O型</dd></div>
    <div><dt>サーフィン歴</dt><dd>15年</dd></div>
    <div><dt>ホームポイント</dt><dd><a href="../spots/kugenuma/">鵠沼海岸</a></dd></div>
    <div><dt>イメージカラー</dt><dd><span class="ks-swatch ks-swatch--sakura" aria-hidden="true"></span>桜ピンク × <span class="ks-swatch ks-swatch--navy" aria-hidden="true"></span>ネイビー</dd></div>
  </dl>
</section>

<section class="ks-section" aria-labelledby="model-education-heading">
  <p class="ks-eyebrow">02 / EDUCATION</p>
  <h2 id="model-education-heading">学歴</h2>
  <ol class="ks-timeline">
    <li><span>高校</span>神奈川県立七里ガ浜高等学校</li>
    <li><span>大学</span>日本大学 生物資源科学部</li>
  </ol>
</section>

<section class="ks-section" aria-labelledby="model-personality-heading">
  <p class="ks-eyebrow">03 / PERSONALITY</p>
  <h2 id="model-personality-heading">人となり</h2>
  <p>明るく自然体、そして芯が強い性格です。</p>
  <div class="ks-facts-grid">
    <article><h3>趣味</h3><p>サーフィン・旅行・カフェ・写真</p></article>
    <article><h3>ホームポイント</h3><p><a href="../spots/kugenuma/">鵠沼海岸の波情報</a>・<a href="../guides/kugenuma/">鵠沼ガイド</a></p></article>
  </div>
</section>

<section class="ks-section" aria-labelledby="model-gallery-heading">
  <p class="ks-eyebrow">04 / GALLERY</p>
  <h2 id="model-gallery-heading">フォトギャラリー</h2>
  <div class="ks-model-gallery">
    <figure class="ks-model-photo"><img src="/media/model-cafe.jpg" width="1200" height="800" loading="lazy" alt="江の島が見える海辺のカフェで食事をする藤沢美緒"></figure>
    <figure class="ks-model-photo"><img src="/media/model-sea.jpg" width="1200" height="800" loading="lazy" alt="海でサーフボードにつかまり沖を見つめる藤沢美緒"></figure>
  </div>
  <div class="ks-model-portraits">
    <figure class="ks-model-photo"><img src="/media/model-portrait-right.jpg" width="306" height="437" loading="lazy" alt="右斜めを向いて微笑む藤沢美緒"></figure>
    <figure class="ks-model-photo"><img src="/media/model-portrait-front.jpg" width="306" height="437" loading="lazy" alt="正面を向いて微笑む藤沢美緒"></figure>
    <figure class="ks-model-photo"><img src="/media/model-portrait-left.jpg" width="300" height="429" loading="lazy" alt="左斜めを向いて微笑む藤沢美緒"></figure>
  </div>
</section>

<section class="ks-end-cta">
  <p class="ks-eyebrow">HOME POINT</p>
  <h2>鵠沼の波を、<br>今日もチェック。</h2>
  <a class="ks-cta" href="../spots/kugenuma/">鵠沼の波情報を見る <span aria-hidden="true">↗</span></a>
</section>
</div>
HTML;

return [
    'title' => 'モデル紹介 藤沢美緒｜関東サーファーKS',
    'description' => '関東サーファーKSのモデル、藤沢美緒（Mio Fujisawa）のプロフィール。藤沢市出身、鵠沼海岸がホームポイントのサーフィン歴15年のサーフィンインフルエンサー。',
    'heading' => 'モデル紹介',
    'body' => $modelBody,
];
