# Public Backup Security Policy (`kanto-surfer-ks`)

本リポジトリは Public リポジトリとして運用されているため、GitHub Actions Artifact を通じたサーバー側ファイル・認証情報の露出を再発防止するガードレールを導入しています。

## 禁止事項

1. **本番全量バックアップの公開Artifact化禁止**
   - `/kanto` 等サイトルートを対象とした無制限 `lftp mirror` と `actions/upload-artifact` の組み合わせを禁止します。
2. **危険ファイル・秘密情報の平文アップロード禁止**
   - `.php` / `.env` / `.htaccess` / `.sql` / `.log` / `.bak` / `.key` / `.pem` および `admin/`・`secret/`・`config.php`・`users.php` 等を平文のまま Artifact へ保存することを禁止します。
3. **暗号化キー未設定時のFail-Closed原則**
   - 要保護ファイルのバックアップが必要な変更ワークフローで暗号化キー（32文字以上）が未設定の場合は、変更ごと停止（`exit 1`）します。

## 必須ガードレール

- **CI自動監査**（`.github/workflows/security-backup-guardrails.yml`）
  - PR・`main` push 時に読み取り専用（`permissions: contents: read`）で `scripts/test_backup_guardrails.py` と `scripts/check_public_backup_guardrails.py` を自動実行します。
- **アップロード前検査**（`scripts/backup_artifact_guard.py check-dir`）
  - `seo-monitor.yml` の `technical-audit` アップロード直前に組み込み済みです（`gsc-report-age` は既存の `age` 暗号化を維持）。
- **バックアップの暗号化**（`scripts/backup_artifact_guard.py encrypt-backup` / `decrypt-backup`）
  - 要保護ファイルの退避が必要な場合は AES-256 GPG 暗号化（または既存の `age` 暗号化）を使用します。
