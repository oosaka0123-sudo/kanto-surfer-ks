# Issue #87 関東サーフィンガイド — 作業状況・証跡

- 更新日: 2026-12-01（G/H レビュー反映）
- ブランチ: `feat/guide-87-submit`（PR #88、隔離clone）／HEAD `43e7398`＋本セッションの未コミット修正。基準は `5fa6bf7`（`origin/main` は #80 `37f9cd3`・#81 `0c46268` が先行。§6-1）
- 実行方式: Claude Code（親）が Agent ツールで独立コンテキストの subagent を並列起動（対話型 Agent Teams ではなく subagents）。親は統括・統合・実装・記録。
- 書込範囲: この clone のみ。merge / push / FTP / DNS / Secrets / 関西リポジトリへの書込は一切なし。有料API不使用。

## 1. エージェント実行記録

| 担当 | 役割 | 実行 | 成果物 | 結果・備考 |
|---|---|---|---|---|
| A | 関西ガイド仕様調査（読取専用） | 前セッション | `A-kansai-guide-spec.md` | 保存済み（commit 1d25397）。関西ガイドはGit管理外のため生HTML・CSS未取得、見出し順・導線は公開ページから取得 |
| C | 茨城（大洗・大貫／鹿嶋・平井） | 前セッション | `C-ibaraki.md` | 保存済み。今回は再調査せず、下記 AUDIT で出典を再検証 |
| D | 千葉北（片貝／一宮／太東） | 前セッション | `D-chiba-north.md` | 保存済み。同上 |
| F | 関東生成方式・回帰リスク（読取専用） | 前セッション | `F-kanto-generator.md` | 保存済み。`/guides/{slug}/`・挿入点・CI影響の根拠 |
| B | 神奈川（鵠沼／由比ヶ浜） | 今回・並列 subagent | `B-kanagawa.md` | 完了。31 URL試行／28取得。ツール拒否なし。県条例・藤沢市ルールR8・鎌倉市Q&AのPDFは本文を直接確認 |
| E | 千葉南（御宿／鴨川・マルキ） | 今回・並列 subagent | `E-chiba-south.md` | 完了。26取得／8失敗（町・市の令和8年度海水浴ページ等が404）。ツール拒否なし。「東条海岸（マルキポイント）」を市公式表記で確認 |
| 監査 | C/D の出典再検証 | 今回・並列 subagent | `AUDIT-CD.md` | 完了。優先18 URLを再取得、全件取得成功。主な訂正: 大洗マナー文言（水族館駐車場のサーフィン目的利用禁止）、大洗の海水浴期間が観光協会2ページで不一致、鹿嶋3073は2023-07-07更新、九十九里町営駐車場の供用時間は24時間 |
| 親 | テンプレート・パイロット・9ガイド・テスト・文書 | 今回 | 下記「変更ファイル」 | 実装は親のみが担当（AGENTS.md ルール8） |
| G | 内容・出典・安全・日付・地域ルールレビュー（実装非関与） | 2026-12-01・並列 subagent | `G-review.md` | 完了。BLOCKER 0／MAJOR 1／MINOR 7／NIT 6。約30出典を WebFetch で再取得。PDF 3件は本文読めず未確認、約40の観光系出典は未取得 → §5 |
| H | UI・SEO・アクセシビリティ・セキュリティ・回帰・リンクレビュー（実装非関与） | 2026-12-01・並列 subagent | `H-review.md` | 完了。BLOCKER 0／MAJOR 2／MINOR 5／NIT 6。最初の git 2回以降 PowerShell が権限拒否され、lint・build・smoke・ブラウザ確認は H 自身は未実行（迂回なし）。静的レビュー＋GitHub/本番の WebFetch → §5 |

対象9地点と割当の漏れ確認（`config/representative-spots.json` を正本として照合）:
湘南 kugenuma / yuigahama → B、茨城 oarai-onuki / kashima-hirai → C、千葉北 katakai / ichinomiya / taito → D、千葉南 onjuku / kamogawa-maruki → E。**9/9 割当済み・漏れなし**。新規地点・slugの追加なし。

## 2. 実装概要

- URL: `/guides/{slug}/`（slugはスポットの永久slug。`docs/site-architecture-v1.md` を同時更新）
- 共通テンプレート: `scripts/guide_pages.php`。本文データ: `content/guides/{slug}.json`（9件）。9件揃わない・未知のsection・出典id不整合・未引用の出典があるとビルド失敗。
- 見出し順は関西エディトリアル型（白兎型）: 01 アクセス・地図 → 駐車場・設備 → 波の特徴 → うねり・風向きの目安 → 初心者・中級者向けの入り方 → 混雑・ローカル・注意点 → 観光 →（道の駅：鴨川のみ）→ 周辺グルメ・温泉・宿泊 → モデルコース（PLAN A/B）→ よくある質問 → 掲載募集 → 関東のサーフィンガイド（関西の「関連ブログ」枠の代替。関東にブログがないため）→ 出典・確認日。番号は自動連番（関西磯ノ浦の非連番は再現しない）。
- デザイン: 既存 `info-pages.css`（関西風の信頼ページ）トークンを継承し、ガイド専用 `prototype/spot-forecast/guide-pages.css` をガイドページにのみインライン。共有 `styles.css` は不変。
- 関東既存ヘッダー/フッター/メニュー/SNSは `buildInfoPage` をそのまま再利用。`buildInfoPage` に既定値付き `$options`（eyebrow / lead_nav / extra_head）を追加し、既存4ページの出力は不変。
- SEO: self canonical、固有title（`{名}サーフィンガイド｜{内容語}【関東サーファーKS】`）、固有description、H1、OG（画像なし）、パンくず、JSON-LD（BreadcrumbList＋表示FAQと同一のFAQPage）、sitemapへ9件追記（既存13行の順序不変）、robotsは不変。
- 導線: ガイド→波予報（パンくず＋CTA）、ガイド→9ガイド、スポットページ→ガイド（アクセスマップ直後・`</main>`前に1リンク。ホームには出さない）。
- 共有ボタン: 関東には既存のシェアボタン方式が存在しない（F調査）ため追加していない。
- 画像: 権利確認済み画像なし → 画像・OG画像なし（鴨川市フォトバンクは条件未確認のため不使用）。
- Googleマップ: 無料の検索リンク（`/maps/search/?api=1&query=`）。埋め込みなし。
- 安全: 全ガイドの「注意点」末尾に共通の緊急通報ブロック（118番＝海上保安庁、119番＝救急）。118番の出典は国土交通白書2025「海上交通における安全対策」（2026-12-01 取得）。
- 出典区分: `一次`／`準一次`／`寄稿`（寄稿記事は「寄稿記事・寄稿者の見解」と表示）。
- アフィリエイトID: なし。掲載募集はお問い合わせフォームへの誘導のみ（有料掲載は現在なしと明記）。

## 3. 変更ファイル

| ファイル | 種別 |
|---|---|
| `scripts/build_pages_site.php` | 変更（require、buildInfoPage オプション、ガイド生成、sitemap、スポット→ガイドリンク） |
| `scripts/guide_pages.php` | 新規 |
| `prototype/spot-forecast/guide-pages.css` | 新規 |
| `content/guides/*.json` | 新規 ×9 |
| `tests/guide_pages_smoke.cjs` | 新規 |
| `docs/site-architecture-v1.md` | 変更（URL・sitemap 規則） |
| `docs/guide-research/B-kanagawa.md` `E-chiba-south.md` `AUDIT-CD.md` `G-review.md` `H-review.md` `STATUS.md` | 新規（調査・レビュー・状況） |

`.github/workflows/deploy-pages.yml` は**変更していない**（ワークフロー変更は承認事項のため）。§6 に提案差分を記載。

## 4. テスト・検証の実行状況

**commit `43e7398` 時点（前回実行、オーナー報告）**: PHP lint、smoke 4種（guide / sns / info / thank_you）合格、Chrome 36/36 幅で確認、PR #88 の CI 成功。ただし H-1 のとおり CI は guide smoke を実行していない（CI 成功＝guide smoke 合格ではない）。

**2026-12-01 の G/H 反映後（未コミットの作業ツリー）**: このセッションでは `php` / `node` の実行が権限承認待ちで拒否されたため、**lint・ビルド・smoke・ブラウザ確認はいずれも未実行**。迂回はしていない。目視で PHP 構文と JSON の閉じ括弧を確認しただけ（`isset()` を定数配列に使う箇所は `array_key_exists` に修正済み）。ChatGPT／オーナー環境で下記を再実行すること:

- `php -l scripts/guide_pages.php`、`php -l scripts/build_pages_site.php`、`node --check tests/guide_pages_smoke.cjs`
- ダミー payload でビルド → smoke 4種（guide smoke には 118/119・新しいタブ表記・出典 aria-label の検査を追加済み）
- 320 / 390 / 768 / PC で注意点の緊急通報ブロックの表示を確認
- `origin/main` 統合後のツリーで同じ検査（§6-1）

実行コマンド（ChatGPT / オーナー環境で実行）:

```powershell
# repo root で実行。PHP 8.x と Node 18+ が必要
php -l scripts/build_pages_site.php
php -l scripts/guide_pages.php
node --check tests/guide_pages_smoke.cjs

# ダミー payload で before/after をビルド（ネットワーク不要。fetch_open_meteo.php は実行しない）
$t = Join-Path $env:TEMP 'ks87-build'; New-Item -ItemType Directory -Force "$t\public" | Out-Null
'kugenuma','yuigahama','oarai_onuki','kashima_hirai','katakai','ichinomiya','taito','onjuku','kamogawa_maruki' | % { Set-Content "$t\public\$_.json" '{}' -Encoding utf8 }
git stash list   # 既存作業の確認のみ
git worktree add "$t\base" 1d25397
php "$t\base\scripts\build_pages_site.php" --public-dir="$t\public" --output-dir="$t\site-before"
php scripts/build_pages_site.php --public-dir="$t\public" --output-dir="$t\site-after"

# テスト
node tests/guide_pages_smoke.cjs "$t\site-after"
node tests/sns_links_smoke.cjs "$t\site-after"
node tests/info_pages_smoke.cjs "$t\site-after"
node tests/thank_you_smoke.cjs "$t\site-after"

# 回帰: 差分はスポット9ページのガイドリンク・sitemap追記・guides/ 追加のみであること
git diff --no-index --stat "$t\site-before" "$t\site-after"
git diff --no-index "$t\site-before\about" "$t\site-after\about"          # 差分なしが期待値
git diff --no-index "$t\site-before\spots\ichinomiya" "$t\site-after\spots\ichinomiya"  # spot-guide-link のみ
git worktree remove "$t\base"
```

PR #88 は作成済み。G/H 反映分のコミット手順（ChatGPT が検証後に実行。このセッションでは未実行）:

```powershell
git add scripts/guide_pages.php prototype/spot-forecast/guide-pages.css content/guides tests/guide_pages_smoke.cjs docs/guide-research/G-review.md docs/guide-research/H-review.md docs/guide-research/STATUS.md
git diff --cached --stat
git diff --cached | Select-String -Pattern 'password|api[_-]?key|secret|token|Authorization'
git commit -m "Resolve G/H review findings for Kanto surf guides (#87)"
git fetch origin; git merge origin/main   # H-2。競合なしの見込み。統合後に §4 の検査を再実行
# 統合後、config/seo-monitor.json の other_indexable_pages に /guides/{slug}/ 9件を追加（H-2）
git push origin feat/guide-87-submit
```

PR は **マージしない**。ChatGPT 最終検収と公開承認を待つ。マージすると `scripts/build_pages_site.php` の変更により本番 Pages デプロイが走る点に注意（deploy-pages.yml の paths）。

## 5. 独立レビュー（G / H）と修正

G・H は独立したコンテキストで並列実行し、それぞれ自分のファイルだけに書き込んだ。親が以下のとおり対応した（未コミット）。

| ID | 重大度 | 対応 |
|---|---|---|
| G-1 | MAJOR | **修正**。`renderGuideEmergency()` を追加し、全ガイドの注意点末尾に「118番（海上保安庁の緊急通報用電話番号）／救急は119番」と出典リンクを表示。CSS は `.ks-guide-emergency`。smoke に検査を追加 |
| G-2 | MINOR | **修正**。太東の車アクセスは「県観光サイトの案内では約20分。当サイトでは未検証」とし、PLAN A から所要時間を削除 |
| G-3 | MINOR | **修正**。鴨川の根拠を令和7年度の市PDFから千葉県安房地域振興事務所の令和8年度一覧（G が 2026-12-01 に取得）に差し替え。結論（東条は海水浴場ではない）は不変 |
| G-4 | MINOR | **修正**。2026-12-06 の湘南国際マラソン告知を削除（公開時に古くなるため） |
| G-5 | MINOR | **修正**。由比ヶ浜 FAQ を開設期間・時間（9〜17時）中のソフトボードエリアの規則に限定し、`kk-beach-special` を引用に追加。時間外は未確認と明記 |
| G-6 | MINOR | **修正**。出典区分に `寄稿` を追加（表示「寄稿記事・寄稿者の見解」）。`kamogawa-iju` を `寄稿` に変更 |
| G-7 | MINOR | **修正**。`kashima-surf` の title に「2020年2月25日更新」を追記 |
| G-8 | MINOR | **修正**。「幅広いレベル」を削除し、確認済みの「北側ほど波が小さい遠浅」に言い換え。「初心者向け」との原文分類は目視未確認のため書かない |
| G-9 / G-10 / G-12 / G-13 / G-14 | NIT | **修正**（鹿島ハイツは「鹿嶋市にある施設」、鹿嶋のドローンの「許可のない」を削除、鴨川に「2025年12月」、御宿に「7月上旬〜8月末頃」、大洗に「ボディーボード」を追加） |
| G-11 | NIT | 未対応（条例のゴム製ボード等の除外。要旨は正しく、任意） |
| H-1 | MAJOR | **未対応（承認事項）**。ワークフロー変更は AGENTS.md ルール7によりオーナー承認が必要。§6-3 の提案差分のまま |
| H-2 | MAJOR | **未対応（ChatGPT で実施）**。統合にはコミットが要るため、このセッションでは行わない。#80 の OGP は `buildForecastPage` の `<head>` だけを変え、ガイドが使う `buildInfoPage` は変えないため、統合しても OG の重複や欠落は起きない（`git diff HEAD...origin/main -- scripts/build_pages_site.php` で確認）。#80 の CI メタデータ検査はホーム＋9スポットだけが対象で、ガイドは対象外。§6-1 |
| H-3 | MINOR | **修正**。items/cards/rows/plans/badges/intro/note を空でない文字列として検証し、違反はビルド失敗 |
| H-4 | MINOR | **修正**。ガイド本文の外部リンクに視覚的に隠した「（新しいタブで開きます）」を追加。内部 CTA（波予報・お問い合わせ）の矢印を ↗ から → に変更。共有フッターの YouTube リンクと `.ks-area a:after` は共有部品のため対象外 |
| H-5 | MINOR | **修正**。出典番号リンクに `aria-label="出典N"` |
| H-6 / H-7 | MINOR | 未対応（ガイド一覧ページや `Options -Indexes` は設計判断。CTA のコントラストは既存の共有 CSS のため別PR） |
| H-8 | NIT | **修正**。一宮 `surf-map` URL の二重スラッシュ |
| H-11 | NIT | **修正**。`buildGuidePages` でも slug を正規表現で検証 |
| H-9 / H-10 / H-12 / H-13 | NIT | 未対応（絵文字・FAQPage の効果・カードのリンク文言・インライン style。任意） |

最新の SEO 挙動の維持: 既存の予報ページのタイトル・説明・canonical・OGP（#80）には手を加えていない。ガイドページだけが固有の title/description/canonical/OG（`og:type` article）/JSON-LD を持つ。`43e7398` の smoke 修正（既存ページの `og:type` を回帰とみなさない）はそのまま維持。

## 6. 残課題・ブロッカー

1. **`origin/main` 未統合（H-2）**: #80（予報ページの SEO/OGP）と #81（SEO 監視）が未取込み。統合後に `config/seo-monitor.json` へガイド9 URL を追加しないと、`technical_audit.py` がサイトマップの「設定にないURL」として9件の警告を出す。`config/seo-monitor.json` はこのブランチに存在しないため、統合前には編集していない。
2. **G/H 反映後の検査が未実行**（§4）。lint・ビルド・smoke 4種・320/390/768/PC の表示を再実行し、結果を PR に添付すること。
3. **CI 未組込み**: `scripts/guide_pages.php`・`content/guides/**`・`tests/guide_pages_smoke.cjs` は deploy-pages.yml の `paths` と検証ステップに未登録。ガイド本文だけの変更は push では再ビルドされず、毎時 cron で反映される。提案差分（承認後に適用）:
   - push/pull_request の `paths` に `'scripts/guide_pages.php'`、`'content/guides/**'`、`'tests/guide_pages_smoke.cjs'` を追加
   - Syntax checks に `php -l scripts/guide_pages.php` と `node --check tests/guide_pages_smoke.cjs`
   - Verify Pages artifact に `node tests/guide_pages_smoke.cjs "$RUNNER_TEMP/site"`
4. **本番反映の不確実性**: HANDOFF.md（2026-11-22）に `kanto.rss7.net` は GitHub Pages ではなく別 Apache で配信との記録。デプロイ成功＝本番反映ではないため、公開後の live verification が必要。
5. **内容上の未確認事項**（ガイド本文に「未確認」と明記済み）: 各地の期間外の駐車場・トイレ・シャワー、車中泊可否、片貝新堤・マルキの正確な位置、御宿の海岸駐車場の通年料金と令和8年度海水浴期間（町ページ404）、鵠沼の夏季サーフィン可能エリア、日帰り入浴施設の多く。
6. **関西正本の未取得項目**（A調査）: 関西ガイドの生HTML・CSS・meta/OG/JSON-LD は未取得。デザインは関東既存の関西風信頼ページの意匠で再現しており、関西のクラス名・配色の完全一致は未検証。
7. 駐車料金等は年度で変わる。確認日 2026-11-30 をページに表示しており、定期的な再確認が必要。
8. **G で未確認のまま残る出典**: 条例PDF（神奈川県・御宿町）は G のツールで本文を読めず、B/E 調査の原文引用に頼っている。観光・飲食・宿泊系の約40出典は G では再取得していない（`G-review.md` 末尾の一覧）。大洗特集の「初心者向け」分類（G-8）は目視未確認。118番の出典は国交省白書ページで確認済み。政府広報の118番ページは 403 で取得できなかった。
