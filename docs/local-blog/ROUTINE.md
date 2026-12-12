# 地域ブログ 毎朝のルーティン手順

毎朝1回、Claude のスケジュール実行（リポジトリ `oosaka0123-sudo/kanto-surfer-ks`、Web検索あり）がこの手順を上から順に行う。人の確認は待たない。迷ったら「書かない」を選ぶ。

## 守ること

- 書いてよいのは、出典ページを自分で開いて確かめた事実だけ。推測・記憶・検索結果の見出しだけで書かない。
- 出典は公式（自治体、観光協会、施設・主催者の公式サイト、県）を最優先。できれば2つ。個人ブログ・まとめサイト・SNSの噂は出典にしない。
- 波・うねり・ポイントのコンディションは書かない（このブログは波情報ではない）。
- 私人の名前、未発表の情報、事件・事故の被害者の詳細、政治的な主張、広告の約束は書かない。
- 出典の文章を丸写ししない。自分の言葉で、短く、サーファー目線（海上がりに寄れる、朝イチの前後など）で。
- 書くのは `kanto-local-blog` ブランチの `content/local-blog/posts/` だけ。main へのpush、強制push、ファイル・ブランチの削除、他の場所の変更はしない。有料のサービスやAPIは使わない。
- 該当する話題が見つからない日は、記事を出さずに終える（作り話で埋めない）。

## 手順

1. 準備
   ```bash
   git clone --depth 1 https://github.com/oosaka0123-sudo/kanto-surfer-ks main
   git clone --depth 1 --branch kanto-local-blog https://github.com/oosaka0123-sudo/kanto-surfer-ks blog
   cd main
   php scripts/local_blog_plan.php --dir=content/local-blog/posts --dir=../blog/content/local-blog/posts
   ```
   `already_posted_today` が空でなければ、今日はもう公開済みなので終える。

2. 企画（編集長）: `first_choice` の地域とカテゴリから始める。`towns` がその地域の範囲。

3. 話題集め部: その地域×カテゴリで、次のどれかに当たる話題をWeb検索で探す。
   - イベント: 今日から30日以内に開かれる、または開催中のもの
   - 街のニュース・海と環境: 公表から14日以内のもの
   - グルメ・歴史・文化・季節: 公式の情報が今も載っている店・名物・名所・季節の見どころ
   `recent_posts_45_days` の題名と `source_urls_used_45_days` の出典は使わない。
   見つからなければ `category_fallback_order` の順にカテゴリを変え、それでもなければ `area_fallback_order` の順に地域を変える。

4. 確認部: 使う出典ページを1つずつ開き（WebFetch など）、記事に書く日付・曜日・時間・料金・場所・名称を全部照合する。年度が今年か確認する。合わないもの、確認できないものは書かない。

5. 執筆部: 次の形のJSONを `../blog/content/local-blog/posts/YYYY-MM-DD-slug.json` に書く（日付は今日のJST、slugは英小文字とハイフン）。
   ```json
   {
     "schema_version": "kanto-local-blog-post-v1",
     "date": "YYYY-MM-DD",
     "slug": "english-words-with-hyphens",
     "area": "（configのareaのキー）",
     "category": "event | gourmet | town | season | culture | ocean",
     "title": "8〜60文字",
     "description": "40〜140文字。検索結果に出る要約",
     "lead": "40〜300文字。記事の書き出し",
     "facts": [{"label": "期間", "value": "出典どおりの値"}],
     "sections": [{"heading": "見出し", "paragraphs": ["20〜420文字の段落"]}],
     "sources": [{"title": "ページ名", "publisher": "発行元", "url": "https://...", "checked": "YYYY-MM-DD"}]
   }
   ```
   - 見出しは2〜6個。リードと本文の合計は800〜1800文字を目安（検査は600〜4000）。
   - `facts` は日時・場所・料金など、出典で確かめた要点だけ（最大8、なくてもよい）。
   - 本文にURL・HTMLは書かない。最後の一文は「お出かけ前に公式情報を確認」のような案内でよい。
   - 地域タグ（湘南・茨城・千葉北・千葉南）は `area` から自動で付く。湘南の話題なら kugenuma か yuigahama のように、話題の場所に一番近い地点を選ぶ（関東全体の話題だけ kanto）。
   - 画像は自動のSVGイラスト（地点の目印＋話題の種類で決まる）。合わないときだけ `"art": {"scene": "night|sunset|day|dawn", "motif": "lights|food|town|flowers|lanterns|waves"}` のどちらか一方か両方を付ける（例: 夜のイルミネーションなら scene night・motif lights）。
   - 公開後、`local-blog-image.yml` がその日の記事に1枚だけイメージイラストを自動で作る（Google gemini-2.5-flash-image・Flex、1日1枚まで、失敗時はSVGのまま）。ルーティンは画像について何もしない。記事JSONに画像の指定を書かない。

6. 校閲部:
   ```bash
   php scripts/validate_local_blog.php --dir=content/local-blog/posts --dir=../blog/content/local-blog/posts --new=../blog/content/local-blog/posts/ファイル名.json
   ```
   `LOCAL_BLOG_OK` が出るまで直す。出典と本文をもう一度読み比べ、出典にない事実が残っていないか確かめる。

7. 公開部:
   ```bash
   cd ../blog
   git add content/local-blog/posts/ファイル名.json
   git commit -m "local-blog: YYYY-MM-DD 地域名 題名"
   git push origin kanto-local-blog
   ```
   pushで `Publish local blog post` が動き、検査に通ると `Deploy Kanto Surfer` が公開する。
   数分後に Actions の両方が success か確認する（`gh api repos/oosaka0123-sudo/kanto-surfer-ks/actions/runs?per_page=5`）。
   失敗していたら原因を直して同じブランチに追加のコミットでpushする。

8. 終わりに、公開した記事の題名・URL（`https://kanto.rss7.net/blog/YYYY-MM-DD-slug/`）・出典、または「今日は該当なしで見送り」とその理由を短く報告する。

## 過去の記事の誤りに気づいたら

`kanto-local-blog` 上の該当JSONを正しい内容に書き直し、確認日（`checked`）を更新してpushする。削除はしない。出したくない記事はオーナーに伝え、`config/local-blog.json` の `blocked_slugs` に入れるPRを作る。

## 1週間分をまとめて承認するとき（2026-12-12 オーナー指示）
- 7日分までの記事を先に書き、検査（`validate_local_blog.php`）に通しておく。全文をオーナーに見せ、1回の「はい」で予約公開する。
- 「はい」のあとで、7本を `kanto-local-blog` にpushする。日付が先の記事は、ビルドがその日（JST）まで出さない。
- 画像は同じときに `local-blog-image.yml` を手で `batch_posts`（記事ID、カンマ区切り、7本まで）を付けて動かし、1本1枚ずつ作る（約3円×本数）。台帳は `post:記事ID` で、同じ記事に二度払わない。日付当日の自動の画像は、まとめて作った記事には作らない。
- 公開は、その日の最初のPagesビルドと、chat-homepage のロリポップ同期が動いた時点。両方に早朝の予定を足してあるが、GitHubの予定実行は遅れたり飛んだりする。
- まとめて承認した日付の朝の定時実行は、新しい記事を書かない。その日の記事が出ているかを確かめるだけにする。
