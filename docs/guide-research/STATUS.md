# Issue #87 関東サーフィンガイド — 作業状況・証跡

- 更新日: 2026-11-30
- ブランチ: `feat/guide-87`（隔離clone）／基準commit: `1d25397`（main `abc7dd6` 統合済み + 調査A/C/D/F保存）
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
| G | 内容・出典・安全・誤認レビュー（実装非関与） | 今回・並列 subagent | `G-review.md` | → §5 |
| H | UI・SEO・リンク・回帰レビュー（実装非関与） | 今回・並列 subagent | `H-review.md` | → §5 |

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

**このセッションでは PowerShell（php / node / git）の実行が権限確認待ちで実行できなかった。** Desktop Commander 等での迂回はしていない。したがって以下はすべて**未実行**:

- `php -l`、ダミーデータでのビルド、既存 smoke（sns / info / thank_you）、新規 `guide_pages_smoke.cjs`
- before/after のバイト比較（既存13ルート・thanks・404・robots・styles.css 等）
- 320 / 390 / 768 / PC のスクリーンショット、HTTP・リンク切れ検査、CI 実行
- 外部出典URLの最終HTTP確認（調査・監査・G で WebFetch 取得したもののみ確認済み）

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

PR 作成コマンド（未実行）:

```powershell
git add scripts/build_pages_site.php scripts/guide_pages.php prototype/spot-forecast/guide-pages.css content/guides tests/guide_pages_smoke.cjs docs/site-architecture-v1.md docs/guide-research
git diff --cached --stat
git diff --cached | Select-String -Pattern 'password|api[_-]?key|secret|token|Authorization' # 秘密情報の混入確認（content の "token" は contact form 既存語のみのはず）
git commit -m "Add nine Kanto surf guide pages with Kansai-style sections (#87)"
git push -u origin feat/guide-87
gh pr create --base main --head feat/guide-87 --title "Add nine Kanto surf guide pages (#87)" --body-file docs/guide-research/STATUS.md
```

PR は **マージしない**。ChatGPT 最終検収と公開承認を待つ。マージすると `scripts/build_pages_site.php` の変更により本番 Pages デプロイが走る点に注意（deploy-pages.yml の paths）。

## 5. 独立レビュー（G / H）と修正

（レビュー完了後に追記）

## 6. 残課題・ブロッカー

1. **テスト未実行**（§4）。PR 前に必ず実行し、結果を PR に添付すること。
2. **スクリーンショット未取得**（320/390/768/PC）。ブラウザ自動化も未使用。
3. **CI 未組込み**: `scripts/guide_pages.php`・`content/guides/**`・`tests/guide_pages_smoke.cjs` は deploy-pages.yml の `paths` と検証ステップに未登録。ガイド本文だけの変更は push では再ビルドされず、毎時 cron で反映される。提案差分（承認後に適用）:
   - push/pull_request の `paths` に `'scripts/guide_pages.php'`、`'content/guides/**'`、`'tests/guide_pages_smoke.cjs'` を追加
   - Syntax checks に `php -l scripts/guide_pages.php` と `node --check tests/guide_pages_smoke.cjs`
   - Verify Pages artifact に `node tests/guide_pages_smoke.cjs "$RUNNER_TEMP/site"`
4. **本番反映の不確実性**: HANDOFF.md（2026-11-22）に `kanto.rss7.net` は GitHub Pages ではなく別 Apache で配信との記録。デプロイ成功＝本番反映ではないため、公開後の live verification が必要。
5. **内容上の未確認事項**（ガイド本文に「未確認」と明記済み）: 各地の期間外の駐車場・トイレ・シャワー、車中泊可否、片貝新堤・マルキの正確な位置、御宿の海岸駐車場の通年料金と令和8年度海水浴期間（町ページ404）、鵠沼の夏季サーフィン可能エリア、日帰り入浴施設の多く。
6. **関西正本の未取得項目**（A調査）: 関西ガイドの生HTML・CSS・meta/OG/JSON-LD は未取得。デザインは関東既存の関西風信頼ページの意匠で再現しており、関西のクラス名・配色の完全一致は未検証。
7. 駐車料金等は年度で変わる。確認日 2026-11-30 をページに表示しており、定期的な再確認が必要。
