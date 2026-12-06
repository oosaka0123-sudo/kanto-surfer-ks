# Kanto Surfer KS - AI Agent Rules

## Purpose
Safely build and maintain the Kanto Surfer KS wave-information project while keeping GitHub as the project source of truth.

## Core rules
1. Follow the global rules in `oosaka0123-sudo/ai-master`.
2. Do not invent surf spots, forecast data, rankings, API results, deployment status, or external-service connections.
3. Never commit passwords, API keys, authentication secrets, private runtime data, logs, or personal information.
4. Treat Kansai Surfer KS as a reference project, not as an automatic copy source. Verify Kanto-specific requirements before reuse.
5. Prefer small, reviewable changes and avoid unrelated edits.
6. Work on a feature/fix branch, review the diff, check for accidental secrets, open a pull request, then merge after review.
7. Do not add automatic production deployment or paid external workflows without explicit approval.
8. One agent should own implementation for a task; other agents may review, test, research, or propose alternatives.
9. Completion claims require evidence appropriate to the task: implementation, test, review, PR/merge, deploy, and live verification when applicable.

## Project knowledge
- Confirmed durable specification belongs in the existing project source-of-truth files.
- Important long-lived design rationale may go in `DECISIONS.md` when such a decision actually exists.
- Reusable operational procedures may go in `RUNBOOK.md` when needed.
- Unfinished restart-critical state may go in `HANDOFF.md` when needed.
- Do not duplicate history that GitHub Issues, Pull Requests, Actions, or commits already preserve.

## Claude Code Projects 自動マージ・デプロイ

この規定は、このリポジトリの Claude Code Projects に限る。この規定を追加する PR はオーナー本人がマージする。プロジェクトの指示や GitHub の権限が未対応・不一致の間は、PR で停止し、オーナーに確認する。ai-master の共通ルールと GitHub の保護設定は維持する。

### マージ条件（すべて必須）
- ai-master の Task Review Level で Lv1〜Lv2。Lv2 は独立した確認を1件行う。
- 対象 PR の最新コミットで、必要なテストと CI がすべて実行され、成功している。未実行・結果不明・失敗の場合はマージしない。
- PR 本文に「変更内容」「テスト結果（コマンド・結果）」「未確認点」を書く。本番の表示・動作に関わる未確認点がないこと。

### PR で止めてオーナーに確認する変更
- 波データの取得・定期更新の仕組み、関連 GitHub Actions、デプロイ用ワークフロー、サーバー設定、.htaccess、DNS。
- 秘密情報・Secrets・認証・権限・課金に関わる変更。
- 複数ページにまたがる大きなテンプレート変更、原因不明の不具合など Lv3 以上、ファイルの大量削除、元に戻しにくい変更。
- 必要なテスト・CI が失敗・未実行、またはマージ条件を満たさない変更。

### マージ後
- 既存の公開経路だけを使い、該当コミットのデプロイ成功と本番トップ・変更箇所の表示／動作を確認する。公開を確認できない場合は完了としない。
- 結果を PR コメントに記録する（デプロイ結果、確認した URL、問題の有無）。
- 公開後に問題があれば速やかに自分の変更だけを戻す revert PR を作る。安全に単独で戻せて必要なテスト・CI が成功した場合はマージし、本番復旧を確認して報告する。それ以外は即報告し、オーナーの判断を待つ。

### 共通
- 1タスク＝1担当。GitHub Actions 版の Claude Code や他の AI と重複実装しない。
- PR 本文・コメントに `@claude` を書かない。
- main への直接プッシュ・強制プッシュは禁止。必ず PR を経由する。
