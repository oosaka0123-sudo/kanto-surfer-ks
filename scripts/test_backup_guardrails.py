#!/usr/bin/env python3
"""Unit tests for public backup security guardrails (kanto-surfer-ks)."""

from __future__ import annotations

import os
import sys
import tarfile
import tempfile
import unittest
import zipfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

import backup_artifact_guard as guard
import check_public_backup_guardrails as auditor


class TestBackupArtifactGuard(unittest.TestCase):
    def test_allows_clean_static_public_files(self) -> None:
        with tempfile.TemporaryDirectory() as td:
            root = Path(td)
            (root / "index.html").write_text("<html><body>Kanto</body></html>", encoding="utf-8")
            (root / "technical-audit.json").write_text('{"ok": true}', encoding="utf-8")
            (root / "technical-audit.md").write_text("# Audit\nOK\n", encoding="utf-8")
            self.assertEqual(guard.check_directory(root), [])

    def test_blocks_php_env_htaccess_and_sensitive_dirs(self) -> None:
        with tempfile.TemporaryDirectory() as td:
            root = Path(td)
            (root / "admin").mkdir()
            (root / "admin" / "config.php").write_text("<?php // cfg", encoding="utf-8")
            (root / ".htaccess").write_text("Deny from all", encoding="utf-8")
            (root / ".env.production").write_text("FOO=bar", encoding="utf-8")
            joined = "\n".join(guard.check_directory(root))
            self.assertIn("admin/config.php", joined)
            self.assertIn(".htaccess", joined)
            self.assertIn(".env.production", joined)

    def test_blocks_secrets_without_echoing_secret_values(self) -> None:
        fake_anthropic = "sk-" + "ant-" + "api03-" + ("A" * 24)
        fake_google = "AIza" + ("B" * 35)
        with tempfile.TemporaryDirectory() as td:
            root = Path(td)
            (root / "sample.js").write_text(
                f'const a = "{fake_anthropic}";\nconst g = "{fake_google}";\n',
                encoding="utf-8",
            )
            violations = guard.check_directory(root)
            self.assertEqual(len(violations), 2)
            joined = "\n".join(violations)
            self.assertNotIn(fake_anthropic, joined)
            self.assertNotIn(fake_google, joined)

    def test_allows_public_html_maps_embed_key_only(self) -> None:
        fake_maps = "AIza" + ("C" * 35)
        with tempfile.TemporaryDirectory() as td:
            root = Path(td)
            (root / "guide.html").write_text(
                f'<iframe src="https://www.google.com/maps/embed/v1/place?q=kanto&key={fake_maps}"></iframe>\n',
                encoding="utf-8",
            )
            self.assertEqual(guard.check_directory(root), [])

            (root / "config.json").write_text(f'{{"key": "{fake_maps}"}}', encoding="utf-8")
            v = guard.check_directory(root)
            self.assertEqual(len(v), 1)
            self.assertIn("google_api_key", v[0])

    def test_inspects_nested_zip_and_tar_archives(self) -> None:
        with tempfile.TemporaryDirectory() as td:
            root = Path(td)
            zpath = root / "bundle.zip"
            with zipfile.ZipFile(zpath, "w") as zf:
                zf.writestr("index.html", "<h1>ok</h1>")
                zf.writestr("admin/config.php", "<?php echo 'no';")
            self.assertTrue(any("config.php" in v for v in guard.check_directory(root)))

            zpath.unlink()
            tpath = root / "bundle.tar.gz"
            inner = Path(td) / "_inner.txt"
            inner.write_text("data", encoding="utf-8")
            with tarfile.open(tpath, "w:gz") as tf:
                tf.add(inner, arcname="secret/users.php")
            inner.unlink()
            self.assertTrue(any("users.php" in v for v in guard.check_directory(root)))

    def test_blocks_oversized_full_site_dump(self) -> None:
        with tempfile.TemporaryDirectory() as td:
            root = Path(td)
            (root / "big.html").write_bytes(b"a" * 2048)
            self.assertTrue(any("exceeds limit" in v for v in guard.check_directory(root, max_total_bytes=1024)))

    def test_encrypt_and_decrypt_round_trip(self) -> None:
        env_var = "KANTO_TEST_BACKUP_ENC_KEY"
        os.environ[env_var] = "unit-test-passphrase-at-least-32-chars-long-012345"
        try:
            with tempfile.TemporaryDirectory() as td:
                src = Path(td) / "src"
                src.mkdir()
                (src / "sample.txt").write_text("protected-content\n", encoding="utf-8")
                out_gpg = Path(td) / "out" / "backup.tar.gpg"
                guard.encrypt_backup(src, out_gpg, env_var=env_var)
                self.assertNotIn(b"protected-content", out_gpg.read_bytes())

                restored = Path(td) / "restored"
                guard.decrypt_backup(out_gpg, restored, env_var=env_var)
                self.assertEqual((restored / "sample.txt").read_text(encoding="utf-8"), "protected-content\n")
        finally:
            os.environ.pop(env_var, None)


class TestWorkflowAuditor(unittest.TestCase):
    def test_blocks_full_site_mirror_with_upload_artifact(self) -> None:
        with tempfile.TemporaryDirectory() as td:
            repo = Path(td)
            wf_dir = repo / ".github" / "workflows"
            wf_dir.mkdir(parents=True)
            (wf_dir / "bad.yml").write_text(
                """name: Bad full backup
jobs:
  backup:
    steps:
      - run: lftp -e 'mirror /kanto /tmp/snap; bye'
      - uses: actions/upload-artifact@v4
        with:
          name: kanto-full
          path: /tmp/snap
""",
                encoding="utf-8",
            )
            self.assertTrue(any("FULL_SITE_PUBLIC_BACKUP" in v for v in auditor.audit_repository(repo)))

    def test_blocks_unencrypted_php_upload_artifact(self) -> None:
        with tempfile.TemporaryDirectory() as td:
            repo = Path(td)
            wf_dir = repo / ".github" / "workflows"
            wf_dir.mkdir(parents=True)
            (wf_dir / "bad-php.yml").write_text(
                """name: Bad php
jobs:
  backup:
    steps:
      - uses: actions/upload-artifact@v4
        with:
          name: php-orig
          path: ${{ runner.temp }}/original.php
""",
                encoding="utf-8",
            )
            self.assertTrue(any("UNENCRYPTED_SENSITIVE_ARTIFACT" in v for v in auditor.audit_repository(repo)))

    def test_current_repository_passes_guardrails_and_wiring(self) -> None:
        repo_root = Path(__file__).resolve().parent.parent
        self.assertEqual(auditor.audit_repository(repo_root), [])

        seo_wf = (repo_root / ".github/workflows/seo-monitor.yml").read_text(encoding="utf-8")
        self.assertIn("backup_artifact_guard.py check-dir", seo_wf)
        self.assertLess(seo_wf.index("backup_artifact_guard.py check-dir"), seo_wf.index("actions/upload-artifact@"))


if __name__ == "__main__":
    unittest.main()
