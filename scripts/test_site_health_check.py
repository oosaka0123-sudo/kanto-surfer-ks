#!/usr/bin/env python3
"""Offline tests for scripts/site_health_check.py (no network).

  python3 -I scripts/test_site_health_check.py
"""
from __future__ import annotations

import datetime as dt
import importlib.util
import json
import sys
import tempfile
import unittest
from pathlib import Path

HERE = Path(__file__).resolve().parent
spec = importlib.util.spec_from_file_location("site_health_check", HERE / "site_health_check.py")
shc = importlib.util.module_from_spec(spec)
sys.modules["site_health_check"] = shc
spec.loader.exec_module(shc)

R = shc.Response
NOW = dt.datetime(2026, 12, 11, 0, 0, tzinfo=dt.timezone.utc)
BASE = "https://kanto.rss7.net/"

GOOD_HTML = (b"<!doctype html><html><head><title>KS</title>"
             b"<link rel='stylesheet' href='/assets/site.css'>"
             b"<link rel='icon' href='/favicon.ico'>"
             b"<script src='app.js'></script>"
             b"<script src='https://www.googletagmanager.com/gtag/js'></script>"
             b"</head><body>ok</body></html>")


def index_json(generated_at="2026-12-10T12:00:00+00:00", files=("kugenuma.json",)):
    return json.dumps({"generated_at": generated_at,
                       "spots": [{"id": f[:-5], "path": f} for f in files]}).encode()


def spot_json(rows=48):
    return json.dumps({"hourly": [{}] * rows}).encode()


def site(overrides=None):
    pages = {
        BASE: R(200, "text/html; charset=utf-8", GOOD_HTML),
        BASE + "assets/site.css": R(200, "text/css", b"body{}"),
        BASE + "app.js": R(200, "application/javascript", b"1"),
        BASE + "data/index.json": R(200, "application/json", index_json()),
        BASE + "data/kugenuma.json": R(200, "application/json", spot_json()),
    }
    pages.update(overrides or {})
    calls = []

    def fetch(url):
        calls.append(url)
        return pages.get(url, R(404))
    fetch.calls = calls
    return fetch


def cfg(**kw):
    base = dict(site_name="関東", base_url=BASE, pages=[BASE], data_index=BASE + "data/index.json",
                max_data_age_hours=36, min_hourly_rows=24, retry_delay_seconds=0,
                issue_title="t", issue_label="auto-repair")
    base.update(kw)
    return shc.Config(**base)


class PageTests(unittest.TestCase):
    def test_healthy_site_has_no_problems(self):
        fetch = site()
        self.assertEqual(shc.run_once(cfg(), fetch, NOW), [])
        # only same-host CSS/JS are fetched; the icon and the outside script are not
        self.assertIn(BASE + "assets/site.css", fetch.calls)
        self.assertIn(BASE + "app.js", fetch.calls)
        self.assertNotIn(BASE + "favicon.ico", fetch.calls)
        self.assertFalse(any("googletagmanager" in u for u in fetch.calls))

    def test_page_down(self):
        probs = shc.run_once(cfg(), site({BASE: R(500)}), NOW)
        self.assertEqual([(p.check, p.url) for p in probs], [("page", BASE)])
        self.assertIn("HTTP 500", probs[0].message)

    def test_network_error_is_reported(self):
        probs = shc.run_once(cfg(), site({BASE: R(0, error="URLError: timed out")}), NOW)
        self.assertIn("timed out", probs[0].message)

    def test_php_error_text(self):
        html = GOOD_HTML.replace(b"ok", b"<b>Warning</b>:  Undefined variable $x in <b>/home/site/index.php</b>")
        probs = shc.run_once(cfg(), site({BASE: R(200, "text/html", html)}), NOW)
        self.assertEqual(len(probs), 1)
        self.assertIn("PHP", probs[0].message)

    def test_word_warning_in_normal_text_is_not_an_error(self):
        html = GOOD_HTML.replace(b"ok", b"Warning: strong currents in the afternoon")
        self.assertEqual(shc.run_once(cfg(), site({BASE: R(200, "text/html", html)}), NOW), [])

    def test_empty_title(self):
        html = GOOD_HTML.replace(b"<title>KS</title>", b"<title> </title>")
        probs = shc.run_once(cfg(), site({BASE: R(200, "text/html", html)}), NOW)
        self.assertIn("タイトル", probs[0].message)

    def test_missing_asset(self):
        probs = shc.run_once(cfg(), site({BASE + "app.js": R(404)}), NOW)
        self.assertEqual([(p.check, p.url) for p in probs], [("asset", BASE + "app.js")])


class DataTests(unittest.TestCase):
    def test_stale_data(self):
        old = index_json(generated_at="2026-12-09T00:00:00+00:00")
        probs = shc.run_once(cfg(), site({BASE + "data/index.json": R(200, "application/json", old)}), NOW)
        self.assertEqual([p.check for p in probs], ["data-freshness"])
        self.assertIn("48時間前", probs[0].message)

    def test_bad_index_json(self):
        probs = shc.run_once(cfg(), site({BASE + "data/index.json": R(200, "application/json", b"{")}), NOW)
        self.assertEqual([p.check for p in probs], ["data"])

    def test_missing_spot_file(self):
        idx = index_json(files=("kugenuma.json", "taito.json"))
        probs = shc.run_once(cfg(), site({BASE + "data/index.json": R(200, "application/json", idx)}), NOW)
        self.assertEqual([p.url for p in probs], [BASE + "data/taito.json"])

    def test_too_few_hourly_rows(self):
        probs = shc.run_once(cfg(), site({BASE + "data/kugenuma.json": R(200, "application/json", spot_json(3))}), NOW)
        self.assertIn("3行", probs[0].message)

    def test_spot_file_name_cannot_point_elsewhere(self):
        idx = index_json(files=("../../evil.json",))
        fetch = site({BASE + "data/index.json": R(200, "application/json", idx)})
        probs = shc.run_once(cfg(), fetch, NOW)
        self.assertIn("ファイル名", probs[0].message)
        self.assertFalse(any("evil" in u for u in fetch.calls))


class FlowTests(unittest.TestCase):
    def test_only_problems_seen_twice_count(self):
        a = shc.Problem("page", BASE, "x")
        b = shc.Problem("asset", BASE + "app.js", "y")
        self.assertEqual(shc.confirmed([a, b], [b]), [b])
        self.assertEqual(shc.confirmed([a], []), [])

    def test_fingerprint_ignores_order_and_wording(self):
        a = shc.Problem("page", BASE, "x")
        b = shc.Problem("asset", BASE + "app.js", "y")
        self.assertEqual(shc.fingerprint([a, b]),
                         shc.fingerprint([shc.Problem("asset", BASE + "app.js", "z"), a]))
        self.assertNotEqual(shc.fingerprint([a]), shc.fingerprint([a, b]))

    def test_markdown_escapes_table_pipes_and_has_marker(self):
        md = shc.render_markdown(cfg(), [shc.Problem("page", BASE, "a|b")], 1, NOW)
        self.assertIn("site-health-fingerprint", md)
        self.assertIn("a／b", md)
        self.assertIn("異常はありません", shc.render_markdown(cfg(), [], 3, NOW))

    def test_real_config_loads_and_stays_on_the_site(self):
        root = HERE.parent
        c = shc.load_config("config/site-health.json", root)
        self.assertGreaterEqual(len(c.pages), 20)
        self.assertTrue(all(p.startswith(BASE) for p in c.pages))
        self.assertEqual(c.issue_label, "auto-repair")

    def test_config_rejects_other_hosts(self):
        with tempfile.TemporaryDirectory() as d:
            Path(d, "c.json").write_text(json.dumps({
                "site_name": "x", "base_url": BASE, "extra_pages": ["https://example.com/"],
                "data_index": BASE + "data/index.json", "issue_title": "t", "issue_label": "l"}))
            with self.assertRaises(ValueError):
                shc.load_config("c.json", Path(d))


def research_root_as_of(root: Path, when: dt.datetime) -> Path:
    """Copy the renderer, config and only the research saved by `when`.

    The real content/research keeps growing; a later slot (for example the
    next evening, saved in the afternoon) is "from the future" for a fixed
    test time and the renderer rightly rejects it.
    """
    from shutil import copytree
    copytree(HERE.parent / "config", root / "config")
    (root / "scripts").mkdir()
    (root / "scripts/render_research_v2.cjs").write_bytes((HERE / "render_research_v2.cjs").read_bytes())
    for src in sorted((HERE.parent / "content/research").glob("*/*.json")):
        saved = json.loads(src.read_text(encoding="utf-8")).get("generated_at", "")
        if saved and dt.datetime.fromisoformat(saved) <= when:
            dst = root / "content/research" / src.parent.name / src.name
            dst.parent.mkdir(parents=True, exist_ok=True)
            dst.write_bytes(src.read_bytes())
    (root / "content/research").mkdir(parents=True, exist_ok=True)
    return root


class IndependentResearchTests(unittest.TestCase):
    when = dt.datetime(2026, 12, 16, 12, 0, tzinfo=shc.JST)

    def test_due_slots(self):
        prior = ("evening", "2026-12-16")
        morning = ("morning", "2026-12-16")
        evening = ("evening", "2026-12-17")
        self.assertEqual(shc.research_due(self.when.replace(hour=11)), [prior])
        self.assertEqual(shc.research_due(self.when), [prior, morning])
        self.assertEqual(shc.research_due(self.when.replace(hour=23)), [prior, morning, evening])
        self.assertEqual(shc.research_due(self.when.astimezone(dt.timezone.utc)), [prior, morning])
        self.assertEqual(shc.research_due(self.when + dt.timedelta(hours=12)), [evening])

    def test_saved_held_and_drift(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = research_root_as_of(Path(tmp), self.when)
            blocks = shc.research_pages(root, self.when)
            self.assertEqual(len(blocks), 10)
            pages = {BASE + rel: R(200, "text/html", b"<main>" + body + b"</main>")
                     for rel, body in blocks.items()}
            self.assertEqual(shc.check_research(BASE, pages, self.when, root), [])
            pages[BASE] = R(200, "text/html", blocks[""] * 2)
            rel = "spots/kugenuma/"
            pages[BASE + rel] = R(200, "text/html", blocks[rel].replace(b"2026-12-16", b"2026-12-15"))
            self.assertEqual({p.url for p in shc.check_research(BASE, pages, self.when, root)},
                             {BASE, BASE + rel})

    def test_partial_and_missing(self):
        when = self.when.replace(day=6, hour=15)
        blocks = shc.research_pages(HERE.parent, when)
        pages = {BASE + rel: R(200, "text/html", body) for rel, body in blocks.items()}
        self.assertEqual(shc.check_research(BASE, pages, when), [])
        rel = next(r for r in blocks if r and "出典・確認時刻".encode() in blocks[r])
        pages[BASE + rel] = R(200, "text/html", blocks[rel].replace(b"https://", b"https://changed.invalid/"))
        self.assertEqual([p.url for p in shc.check_research(BASE, pages, when)], [BASE + rel])
        with tempfile.TemporaryDirectory() as tmp:
            from shutil import copytree
            root = Path(tmp)
            copytree(HERE.parent / "config", root / "config")
            (root / "scripts").mkdir()
            (root / "scripts/render_research_v2.cjs").write_bytes((HERE / "render_research_v2.cjs").read_bytes())
            (root / "content/research").mkdir(parents=True)
            problems = shc.check_research(BASE, pages, when, root)
            self.assertEqual(sum(p.check == "research-input" for p in problems), 2)


if __name__ == "__main__":
    unittest.main(verbosity=1)
