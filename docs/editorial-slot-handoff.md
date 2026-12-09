# 朝夕記事の保存ゲート（関東）

既存の朝7:30／夜19:30のGPTタスクが、v2（独立調査）とv3（モデル解説）の候補を用意する。両方を用意できない場合は、有効な方だけを進め、欠けた方と理由を通知する。調査未実施を `held` で隠さない。波の2系統確認が足りない場合は仕様どおりに `held` または `partial` とし、順位を作らない。モデル参照用JSONは同一スナップショット9地点を別フォルダに置く。

1. リポジトリの最新 main で以下を実行する。既定は一時ディレクトリだけで検査し、GitHubへ書かない。

   ```sh
   node scripts/check_editorial_slot.cjs --slot morning --research /path/v2.json --editorial /path/v3.json --data-dir /path/snapshot
   ```

2. `staged_not_saved` ではまだ保存されていない。許可済みのGitHub接続で、同じ引数に `--open-pr yes` を付ける。朝は当日、夕は翌日（JST）。同じ対象のmain既存ファイルや専用ブランチがあれば上書きしない。他のPRも事前に検索し、既存作業があれば引き継ぐ。既存ファイルを含めず、未保存の有効な候補のみ渡す。
3. `draft_pr_readback_verified` とPR URL・各ファイルのcommit/blobを確認する。書き込みは専用作業ブランチへの1コミット、保存後にバイト一致を確認してからドラフトPRまで。途中失敗は同じブランチを先に確認し、自動削除や再実行をしない。既存承認手順でCIと内容を確認してから公開へ進む。このツールはマージ・公開しない。
4. `BLOCKED` またはPR証跡がない場合はその実行を失敗として扱い、GitHubの状況・不足入力と原因を報告する。このツール自身は通知やスケジュール設定を作成しない。

既存PRなどの正確なコミットに対し、同じ引数に `--ref <40文字のSHA>` を付ければ読み取りだけで保存済みのバイト一致を確認できる。書き込みを伴う経路には `gh` の認証済み環境が必要で、新しいSecretsや有料APIは不要。ツール権限のない環境では成功扱いにせず、候補JSONを引き継ぐ。

検査: `node tests/editorial_slot_writer_smoke.cjs`。JSON仕様は [独立調査v2](daily-research-v2.md) と [モデル解説v3](model-editorial-v3.md)。
