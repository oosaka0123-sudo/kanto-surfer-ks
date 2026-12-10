# 関東サーファーKS 地域ブログ（/blog/）

波情報とは別に、関東9地点のまわりの「地域密着の話題」（イベント、グルメ、街のニュース、季節、歴史・文化、海と環境）を毎日1本、自動で公開する仕組みです。オーナーの承認はこの仕組みのPR 1回だけで、日々の記事ごとのPR・マージは不要です。

## 部署と流れ

| 部署 | 担当 | 何をするか |
|---|---|---|
| 編集長（企画） | `scripts/local_blog_plan.php` | その日の地域（9地点を順番に）とカテゴリ（曜日ごと）、直近45日の記事と使った出典を出す |
| 話題集め部 | 毎朝のルーティン（Claude、Web検索） | 公式サイト・観光協会・自治体・主要報道から、今日〜30日以内のイベントや14日以内の話題を探す |
| 確認部 | 同上 | 出典ページそのものを開き、日付・時間・料金などをすべて照合。出典にない事実は書かない |
| 執筆部 | 同上 | `kanto-local-blog-post-v1` 形式のJSONで記事を書く（自分の言葉、サーファー目線、誇張なし） |
| デザイン部 | `scripts/local_blog.php` | 地域の色とカテゴリの形から、抽象的なSVGイラストを自動生成（写真・動画・有料APIは使わない） |
| 校閲部 | `scripts/validate_local_blog.php` | 形式、文字数、https出典、リンク・HTML混入、45日以内の出典・題名の重複を検査 |
| 公開部 | GitHub Actions | ルーティンが `kanto-local-blog` ブランチへpush → `local-blog-publish.yml` が検査 → `deploy-pages.yml` を起動して公開 |

詳しい毎朝の手順は [ROUTINE.md](ROUTINE.md)。

## しくみ

- 記事は `content/local-blog/posts/YYYY-MM-DD-slug.json`。main（PRで入れた記事）と、内容専用ブランチ `kanto-local-blog`（毎日の記事）の両方から読む。
- `kanto-local-blog` は記事とその公開用ワークフローだけを持つ独立ブランチ。main へは書かない・強制pushしない。
- 公開はいつもの `deploy-pages.yml`（GitHub Pages）。ビルド時にブランチの記事を取り込み、`/blog/` 一覧、`/blog/YYYY-MM-DD-slug/` 記事、サイトマップ、メニューとフッターの「地域ブログ」リンクを作る。
- 不正な記事は警告を出して飛ばし、波予報のデプロイは止めない。日付が未来の記事はその日まで出さない。
- 文字はすべてエスケープ。本文にリンクやHTMLは入れられない（リンクは出典欄のhttpsだけ、`nofollow`）。
- 検索API・AIのAPIは使わない（課金なし）。調べものと執筆は毎朝のルーティンが行う。

## 止めたいとき・直したいとき

- 全体を止める: `config/local-blog.json` の `"enabled": false`（PR）。
- 1本だけ出さない: `blocked_slugs` にそのslugを追加（PR）。
- 内容の修正: `kanto-local-blog` ブランチ上の該当JSONを書き直してpush（削除はしない）。
