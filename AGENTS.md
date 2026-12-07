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
7. AI may execute the existing site-specific production deployment after verification. New deployment infrastructure or paid external workflows still require explicit approval.
8. One agent should own implementation for a task; other agents may review, test, research, or propose alternatives.
9. Completion claims require evidence appropriate to the task: implementation, test, review, PR/merge, deploy, and live verification when applicable.

## Project knowledge
- Confirmed durable specification belongs in the existing project source-of-truth files.
- Important long-lived design rationale may go in `DECISIONS.md` when such a decision actually exists.
- Reusable operational procedures may go in `RUNBOOK.md` when needed.
- Unfinished restart-critical state may go in `HANDOFF.md` when needed.
- Do not duplicate history that GitHub Issues, Pull Requests, Actions, or commits already preserve.

## 自律マージ・本番配信（2026-12-07 オーナー承認）

- 実装 → PR → 差分確認・テスト・CI・必要な独立レビュー → 修復 → マージ → 既存の当サイト専用配信経路でデプロイ → 本番検証まで、AIが都度オーナー承認なしで実行する。GitHub標準のAuto-mergeが無効でも、検証合格後は通常のマージを使用できる。
- 失敗時は原因修復と再検証、必要に応じて既存の復旧手順に従う。未検証・失敗・権限不足を成功としない。テスト・必要な独立レビュー・配信範囲確認・バックアップ／ロールバックの安全策は維持する。
- 許可は当サイトの通常変更・既存配信経路の実行に限定する。main直接push・force-push、他サイト変更、認証・権限・Secret・DNS・課金設定変更、未承認の追加課金、破壊的操作、新たな配信基盤の変更は対象外。共通マスターの安全ルールを維持する。
- 既存文書の通常マージ・既存経路による配信に関する都度承認待ち記述より本方針を優先する。
