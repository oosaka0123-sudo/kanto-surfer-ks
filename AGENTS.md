# Kanto Surfer KS - AI Agent Rules

## Purpose
Safely build and maintain the Kanto Surfer KS wave-information project while keeping GitHub as the project source of truth.

## Core rules
1. Follow the global rules in `oosaka0123-sudo/ai-master`.
2. Do not invent surf spots, forecast data, rankings, API results, deployment status, or external-service connections.
3. Never commit passwords, API keys, authentication secrets, private runtime data, logs, or personal information.
4. Treat Kansai Surfer KS as a reference project, not as an automatic copy source. Verify Kanto-specific requirements before reuse.
5. Prefer small, reviewable changes and avoid unrelated edits.
6. Work on a feature/fix branch, review the diff, check for accidental secrets, open a pull request, then merge only after the owner approves that PR (see "PR・Merge・Deploy Rule — Owner Approval per PR").
7. After an owner-approved merge, AI may execute the existing site-specific production deployment after verification. New deployment infrastructure or paid external workflows still require explicit approval.
8. One agent should own implementation for a task; other agents may review, test, research, or propose alternatives.
9. Completion claims require evidence appropriate to the task: implementation, test, review, PR/merge, deploy, and live verification when applicable.

## Project knowledge
- Confirmed durable specification belongs in the existing project source-of-truth files.
- Important long-lived design rationale may go in `DECISIONS.md` when such a decision actually exists.
- Reusable operational procedures may go in `RUNBOOK.md` when needed.
- Unfinished restart-critical state may go in `HANDOFF.md` when needed.
- Do not duplicate history that GitHub Issues, Pull Requests, Actions, or commits already preserve.

## 自律マージ・本番配信（2026-12-07 オーナー承認）

> ※ 本節は下記「PR・Merge・Deploy Rule — Owner Approval per PR」（2026-12-09）により上書きされている。マージは常にPRごとのオーナー承認が必要で、本節の「都度オーナー承認なしでのマージ・配信」および最終項の優先規定は適用しない。履歴として残す。

- 実装 → PR → 差分確認・テスト・CI・必要な独立レビュー → 修復 → マージ → 既存の当サイト専用配信経路でデプロイ → 本番検証まで、AIが都度オーナー承認なしで実行する。GitHub標準のAuto-mergeが無効でも、検証合格後は通常のマージを使用できる。
- 失敗時は原因修復と再検証、必要に応じて既存の復旧手順に従う。未検証・失敗・権限不足を成功としない。テスト・必要な独立レビュー・配信範囲確認・バックアップ／ロールバックの安全策は維持する。
- 許可は当サイトの通常変更・既存配信経路の実行に限定する。main直接push・force-push、他サイト変更、認証・権限・Secret・DNS・課金設定変更、未承認の追加課金、破壊的操作、新たな配信基盤の変更は対象外。共通マスターの安全ルールを維持する。
- 既存文書の通常マージ・既存経路による配信に関する都度承認待ち記述より本方針を優先する。

## PR・Merge・Deploy Rule — Owner Approval per PR
本ルールは従来の自動マージ許可（Project側ルールやユーザー方針による、PRごとのオーナー承認なしのMerge / Deploy許可）より優先する。

### PR・マージ・デプロイ共通ルール
1. 作業ブランチで実装・テストを行い、PRを作成する。
2. PR番号・URL・変更内容・テスト結果をオーナーに報告し、承認を待つ。
3. オーナーが特定のPRのマージを承認した場合のみ、マージを実行する。
4. 承認はPR単位とする。承認後に内容を変更した場合は再承認を得る。
5. マージ前に全テスト・CI・必須チェックの成功を確認する。失敗や未確認があればマージしない。
6. マージ後は既存のデプロイ経路で公開し、本番URLの表示・動作を確認する。
7. PR番号・デプロイ結果・本番確認結果を報告する。
8. ファイル削除・ブランチ削除・課金操作は別途承認を得る。
9. mainへの直接プッシュ・強制プッシュは禁止。
10. 1 Task = 1 Active Ownerを厳守し、重複作業を防止する。

### 作業停止を防ぐルール
- 調査、実装、テスト、PR作成までは承認不要。
- マージ承認待ちのPRだけを保留し、次の独立したタスクへ進む。
- 承認済みPRは再確認不要で、テスト確認→マージ→デプロイ→本番検証まで完遂する。
- 障害が発生した場合も、安全に進められる他の作業を継続する。
- 承認待ちのPRは一覧にまとめて報告する。
- 同一タスクの重複作業は禁止する。

## 関東の独立調査記事に限る保存確認
- 朝夕の独立調査を保存するタスクと、見回りで独立記事の欠落が報告されたときは、作業前に既存PR・保存ブランチと `docs/editorial-slot-handoff.md` を確認する。復旧ブランチに保存済みの単独原稿は、正本の `scripts/research_handoff.cjs` で保存SHAを照合し、PR作成まで許可されたタスクでは `--open-pr` で既存作業を引き継ぐ。二重投稿、未実施の調査を held とすること、承認なしのマージは禁止。モデル記事・予報値には適用しない。

## 朝夕データPRの例外（このPRのマージをもってオーナー決定とする）
- `scripts/check_editorial_slot.cjs --open-pr yes` が作ったPRで、`content/research/{morning,evening}/YYYY-MM-DD.json` と `content/model-editorial/{morning,evening}/YYYY-MM-DD.json` のその回の分の新規追加だけを含むもの（朝夕データPR）は、PRごとのオーナー承認なしでマージしてよい。
- 条件：1コミットで、対象日がまだ掲載期間内（朝は当日、夜は翌日）、PR の Pages ビルド `build` が成功していること。それ以外のファイルを1つでも含むPRは、上の「Owner Approval per PR」に従う。
- 作成とマージは Claude の定時実行が `docs/claude-slot-routine.md` の手順で行う。架空の調査結果やダミーの順位は保存しない。上の「関東の独立調査記事に限る保存確認」のうち「承認なしのマージは禁止」は、この例外に当てはまるPRには適用しない。
