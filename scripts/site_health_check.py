#!/usr/bin/env python3
"""Read-only health check of the production site, for the auto-repair pipeline.

It only sends HTTP GET requests to public pages and public data files. It never
writes to the site, to the repository or to any deploy setting, and it calls no
paid or AI API. The result is a Markdown report and a small JSON file that the
workflow uses to open, update or close one GitHub Issue. See docs/auto-repair/.

What it checks (all public, so the report is safe for a public repository):
  - each page returns 200 with HTML, a non-empty <title> and no PHP error text
  - the page's own CSS and JS files (same host) return 200
  - independent research HTML matches the local v2 renderer on all ten routes
  - data/index.json parses, is fresh enough, and every spot file it lists parses
    and has enough hourly rows

A problem counts only if it shows up twice, with a pause in between, so a
single network blip does not open an Issue.

  python3 -I scripts/site_health_check.py --config config/site-health.json \
      --md-out report.md --json-out result.json
Exit code: 0 = the check ran (problems or not), 2 = bad config.
"""
from __future__ import annotations

import argparse
import datetime as dt
import hashlib
import json
import re
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.request
from dataclasses import dataclass, field
from html.parser import HTMLParser
from pathlib import Path
from typing import Callable
from urllib.parse import urljoin, urlsplit

JST = dt.timezone(dt.timedelta(hours=9))
UA = "KS-site-health-check/1.0 (read-only; GET only)"
MAX_BODY = 5 * 1024 * 1024
FETCH_DELAY = 0.3  # seconds between requests

# PHP prints errors like "Warning: something in /path/file.php on line 3".
PHP_ERROR_RE = re.compile(
    r"\b(Fatal error|Parse error|Warning|Notice|Deprecated)(?:</b>)?:\s[^<\n]{0,300}? in (?:<b>)?/"
)
BROKEN_TEXT = ("[object Object]",)


@dataclass
class Response:
    status: int
    content_type: str = ""
    body: bytes = b""
    error: str = ""


Fetch = Callable[[str], Response]


@dataclass
class Problem:
    check: str
    url: str
    message: str

    @property
    def key(self) -> tuple[str, str]:
        return (self.check, self.url)


@dataclass
class Config:
    site_name: str
    base_url: str
    pages: list[str]
    data_index: str
    max_data_age_hours: float
    min_hourly_rows: int
    retry_delay_seconds: float
    issue_title: str
    issue_label: str
    check_independent_research: bool = False
    host: str = field(init=False)

    def __post_init__(self) -> None:
        self.host = urlsplit(self.base_url).hostname or ""


# ---------------------------------------------------------------- config
def load_config(path: str, root: Path | None = None) -> Config:
    root = root or Path.cwd()
    raw = json.loads((root / path).read_text(encoding="utf-8"))
    pages: list[str] = []
    if raw.get("pages_from"):
        src = json.loads((root / raw["pages_from"]).read_text(encoding="utf-8"))
        pages += [p["url"] for p in src.get("spot_pages", [])]
        pages += list(src.get("other_indexable_pages", []))
    pages += list(raw.get("extra_pages", []))
    seen: set[str] = set()
    pages = [p for p in pages if not (p in seen or seen.add(p))]
    cfg = Config(
        check_independent_research=raw.get("site_id") == "kanto",
        site_name=raw["site_name"],
        base_url=raw["base_url"],
        pages=pages,
        data_index=raw["data_index"],
        max_data_age_hours=float(raw.get("max_data_age_hours", 36)),
        min_hourly_rows=int(raw.get("min_hourly_rows", 24)),
        retry_delay_seconds=float(raw.get("retry_delay_seconds", 90)),
        issue_title=raw["issue_title"],
        issue_label=raw["issue_label"],
    )
    for url in cfg.pages + [cfg.data_index, cfg.base_url]:
        parts = urlsplit(url)
        if parts.scheme != "https" or parts.hostname != cfg.host:
            raise ValueError(f"URL must be https on {cfg.host}: {url}")
    if not cfg.pages:
        raise ValueError("no pages to check")
    return cfg


# ---------------------------------------------------------------- fetching
def http_get(url: str, timeout: int = 25) -> Response:
    req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "*/*"})
    try:
        with urllib.request.urlopen(req, timeout=timeout) as resp:
            return Response(resp.status, resp.headers.get("Content-Type", ""), resp.read(MAX_BODY))
    except urllib.error.HTTPError as e:
        return Response(e.code, e.headers.get("Content-Type", "") if e.headers else "", b"")
    except Exception as e:  # network error, timeout, TLS error
        return Response(0, "", b"", f"{type(e).__name__}: {e}"[:200])


def polite(fetch: Fetch, delay: float) -> Fetch:
    def run(url: str) -> Response:
        time.sleep(delay)
        return fetch(url)
    return run


# ---------------------------------------------------------------- page checks
class _PageParser(HTMLParser):
    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.title = ""
        self._in_title = False
        self.assets: list[str] = []

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "title":
            self._in_title = True
        elif tag == "link" and "stylesheet" in (a.get("rel") or "").lower().split() and a.get("href"):
            self.assets.append(a["href"])
        elif tag == "script" and a.get("src"):
            self.assets.append(a["src"])

    def handle_endtag(self, tag):
        if tag == "title":
            self._in_title = False

    def handle_data(self, data):
        if self._in_title:
            self.title += data


def describe(resp: Response) -> str:
    return resp.error or f"HTTP {resp.status}"


def check_page(url: str, resp: Response, host: str) -> tuple[list[Problem], list[str]]:
    """Return the page's problems and the same-host CSS/JS URLs it uses."""
    if resp.status != 200:
        return [Problem("page", url, f"ページが開けません（{describe(resp)}）")], []
    if "html" not in resp.content_type.lower():
        return [Problem("page", url, f"HTMLではない応答です（{resp.content_type or '種類不明'}）")], []
    text = resp.body.decode("utf-8", errors="replace")
    problems: list[Problem] = []
    parser = _PageParser()
    try:
        parser.feed(text)
    except Exception as e:  # HTMLParser is lenient, but be safe
        problems.append(Problem("page", url, f"HTMLを読めません（{type(e).__name__}）"))
    if not parser.title.strip():
        problems.append(Problem("page", url, "タイトルが空です（ページが途中で切れている可能性）"))
    m = PHP_ERROR_RE.search(text)
    if m:
        problems.append(Problem("page", url, f"PHPのエラー表示があります（{m.group(1)}）"))
    for marker in BROKEN_TEXT:
        if marker in text:
            problems.append(Problem("page", url, f"壊れた表示の文字列があります（{marker}）"))
    assets = []
    for ref in parser.assets:
        full = urljoin(url, ref)
        parts = urlsplit(full)
        if parts.scheme in ("http", "https") and parts.hostname == host:
            assets.append(full)
    return problems, assets


def check_asset(url: str, resp: Response) -> list[Problem]:
    if resp.status != 200:
        return [Problem("asset", url, f"CSS/JSファイルが読めません（{describe(resp)}）")]
    if not resp.body.strip():
        return [Problem("asset", url, "CSS/JSファイルが空です")]
    return []


# ---------------------------------------------------------------- data checks
def _parse_time(value) -> dt.datetime | None:
    if not isinstance(value, str):
        return None
    try:
        t = dt.datetime.fromisoformat(value.replace("Z", "+00:00"))
    except ValueError:
        return None
    return t if t.tzinfo else None


def check_data(cfg: Config, fetch: Fetch, now: dt.datetime) -> list[Problem]:
    url = cfg.data_index
    resp = fetch(url)
    if resp.status != 200:
        return [Problem("data", url, f"予報データの一覧が読めません（{describe(resp)}）")]
    try:
        index = json.loads(resp.body.decode("utf-8"))
    except Exception:
        return [Problem("data", url, "予報データの一覧がJSONとして読めません")]
    problems: list[Problem] = []
    gen = _parse_time(index.get("generated_at"))
    if gen is None:
        problems.append(Problem("data", url, "予報データの生成時刻がありません"))
    else:
        age_h = (now - gen).total_seconds() / 3600
        if age_h > cfg.max_data_age_hours:
            problems.append(Problem(
                "data-freshness", url,
                f"予報データが古いままです（生成 {gen.astimezone(JST):%Y-%m-%d %H:%M} JST、"
                f"約{age_h:.0f}時間前。基準は{cfg.max_data_age_hours:.0f}時間以内）"))
    spots = index.get("spots")
    if not isinstance(spots, list) or not spots:
        problems.append(Problem("data", url, "予報データの一覧にスポットがありません"))
        return problems
    for spot in spots:
        # build_public_forecast.php writes the file name as "path" (e.g. "kugenuma.json")
        name = spot.get("path") if isinstance(spot, dict) else None
        if not isinstance(name, str) or not re.fullmatch(r"[a-z0-9_-]+\.json", name):
            problems.append(Problem("data", url, "スポットのファイル名が不正です"))
            continue
        spot_url = urljoin(url, name)
        sresp = fetch(spot_url)
        if sresp.status != 200:
            problems.append(Problem("data", spot_url, f"スポットの予報データが読めません（{describe(sresp)}）"))
            continue
        try:
            data = json.loads(sresp.body.decode("utf-8"))
        except Exception:
            problems.append(Problem("data", spot_url, "スポットの予報データがJSONとして読めません"))
            continue
        hourly = data.get("hourly")
        if not isinstance(hourly, list) or len(hourly) < cfg.min_hourly_rows:
            n = len(hourly) if isinstance(hourly, list) else 0
            problems.append(Problem("data", spot_url,
                                    f"時間ごとの予報が足りません（{n}行、基準は{cfg.min_hourly_rows}行以上）"))
    return problems


def research_due(now: dt.datetime) -> list[tuple[str, str]]:
    # Allow the existing publisher's retries through 11:15 and 22:15 JST.
    local = now.astimezone(JST)
    today = local.date()
    due = [("evening", today.isoformat())]
    if local.hour >= 12:
        due.append(("morning", today.isoformat()))
    if local.hour >= 23:
        due.append(("evening", (today + dt.timedelta(days=1)).isoformat()))
    return due


def research_pages(root: Path, now: dt.datetime) -> dict[str, bytes]:
    """Render only independent article blocks, never modify the checkout or live HTML."""
    config = root / "config/representative-spots.json"
    spots = json.loads(config.read_text(encoding="utf-8"))["spots"]
    paths = {"": "ranking", **{f"spots/{s['slug']}/": s["id"] for s in spots}}
    if len(paths) != 10 or not all(re.fullmatch(r"spots/[a-z0-9-]+/", p) for p in paths if p):
        raise ValueError("Invalid research routes")
    with tempfile.TemporaryDirectory() as tmp:
        for rel in paths:
            page = Path(tmp) / rel / "index.html"
            page.parent.mkdir(parents=True, exist_ok=True)
            page.write_text('<main><section class="forecast-section" data-forecast></section></main>', encoding="utf-8")
        proc = subprocess.run(["node", str(root / "scripts/render_research_v2.cjs"),
                               "--root", tmp, "--config", str(config),
                               "--research-dir", str(root / "content/research"),
                               "--now", now.isoformat()], check=True, timeout=30, capture_output=True)
        print(proc.stdout.decode().strip())
        blocks = {}
        for rel, key in paths.items():
            data = (Path(tmp) / rel / "index.html").read_bytes()
            start = f"<!-- KS-RESEARCH:{key}:START -->".encode()
            end = f"<!-- KS-RESEARCH:{key}:END -->".encode()
            blocks[rel] = data[data.index(start):data.index(end) + len(end)]
        return blocks


def check_research(base: str, pages: dict[str, Response], now: dt.datetime,
                   root: Path = Path(__file__).resolve().parents[1]) -> list[Problem]:
    issues = []
    for slot, date in research_due(now):
        target = f"content/research/{slot}/{date}.json"
        if not (root / target).is_file():
            issues.append(Problem("research-input", base + "#" + slot + "-" + date,
                                  f"main に {target} なし。既存PRと保存ブランチを確認。"
                                  "docs/editorial-slot-handoff.md に従い全文を照合。未調査を held にしない。"))
    try:
        expected = research_pages(root, now)
    except (OSError, ValueError, KeyError, subprocess.SubprocessError):
        return issues + [Problem("research-render", base, "独立記事の正本を検証できません")]
    matched = 0
    differences = []
    for rel, block in expected.items():
        url = urljoin(base, rel)
        response = pages.get(url)
        if response is None:
            issues.append(Problem("research-route", url, "独立記事の監視対象URLが設定にありません"))
            continue
        if response.status != 200:
            continue  # HTTP failures are already reported by check_page.
        body = response.body
        if body.count(b"<!-- KS-RESEARCH:") != 2 or block not in body:
            differences.append((url, block, body))
            issues.append(Problem("research-html", url,
                                  "独立調査欄が正本と不一致。対象日、本文、出典、保留理由と配信履歴を確認。"))
        else:
            matched += 1
    summary = (f"{now.astimezone(JST):%Y-%m-%d %H:%M} JST independent research HTML "
               f"matched {matched}/10, overdue inputs {sum(p.check == 'research-input' for p in issues)}")
    # Compare a fresh public response separately; do not suppress a mismatch
    # on the ordinary URL. Only emit counts, never the response body.
    if __name__ == "__main__" and differences:
        fresh = dated = markers = unavailable = 0
        day = now.astimezone(JST).date().isoformat().encode()
        for url, block, body in differences:
            markers += int(body.count(b"<!-- KS-RESEARCH:") == 2)
            dated += int(day + " 対象".encode() in body)
            check = http_get(url + "?best9_check=monitor-" + str(time.time_ns()), timeout=10)
            unavailable += int(check.status != 200)
            fresh += int(check.status == 200 and block in check.body and check.body.count(b"<!-- KS-RESEARCH:") == 2)
        summary += (f", mismatches with markers {markers}, dated today {dated}, "
                    f"fresh URL matches {fresh}/{len(differences)}, fetch failures {unavailable}")
    # Keep offline test output distinct from the production check annotation.
    print(("::notice title=Kanto research HTML::" if __name__ == "__main__" else "") + summary)
    return issues


# ---------------------------------------------------------------- run
def run_once(cfg: Config, fetch: Fetch, now: dt.datetime) -> list[Problem]:
    problems: list[Problem] = []
    assets: list[str] = []
    pages = {}
    for url in cfg.pages:
        response = fetch(url)
        if url == cfg.base_url or url.startswith(cfg.base_url + "spots/"):
            pages[url] = response
        page_problems, page_assets = check_page(url, response, cfg.host)
        problems += page_problems
        assets += [a for a in page_assets if a not in assets]
    for url in assets:
        problems += check_asset(url, fetch(url))
    problems += check_data(cfg, fetch, now)
    if cfg.check_independent_research:
        problems += check_research(cfg.base_url, pages, now)
    return problems


def confirmed(first: list[Problem], second: list[Problem]) -> list[Problem]:
    """Keep only problems seen in both runs; report the second run's wording."""
    keys = {p.key for p in first}
    out, seen = [], set()
    for p in second:
        if p.key in keys and p.key not in seen:
            seen.add(p.key)
            out.append(p)
    return out


def fingerprint(problems: list[Problem]) -> str:
    keys = sorted(f"{p.check}|{p.url}" for p in problems)
    return hashlib.sha256("\n".join(keys).encode()).hexdigest()[:16]


def render_markdown(cfg: Config, problems: list[Problem], checked_pages: int, now: dt.datetime) -> str:
    stamp = now.astimezone(JST).strftime("%Y-%m-%d %H:%M")
    lines = [f"<!-- site-health-fingerprint: {fingerprint(problems)} -->",
             f"## {cfg.site_name} 本番の見回り（{stamp} JST）", ""]
    if not problems:
        lines += [f"異常はありません（ページ {checked_pages} 件と予報データを確認）。"]
        return "\n".join(lines) + "\n"
    lines += [f"異常 {len(problems)} 件（2回続けて見つかったものだけ）。", "",
              "| 種類 | URL | 内容 |", "|---|---|---|"]
    label = {"page": "ページ", "asset": "CSS/JS", "data": "予報データ", "data-freshness": "データ鮮度"}
    for p in problems:
        msg = p.message.replace("|", "／")
        lines.append(f"| {label.get(p.check, p.check)} | {p.url} | {msg} |")
    lines += ["", "このIssueは見回りのワークフローが自動で作り、直ると自動で閉じます。",
              "書かれているのは公開ページから読んだ事実だけです。"]
    return "\n".join(lines) + "\n"


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.split("\n")[0])
    ap.add_argument("--config", default="config/site-health.json")
    ap.add_argument("--md-out", required=True)
    ap.add_argument("--json-out", required=True)
    ap.add_argument("--retry-delay", type=float, default=None,
                    help="seconds between the two runs (default: from config)")
    args = ap.parse_args(argv)
    try:
        cfg = load_config(args.config)
    except Exception as e:
        print(f"bad config: {e}", file=sys.stderr)
        return 2
    fetch = polite(http_get, FETCH_DELAY)
    first = run_once(cfg, fetch, dt.datetime.now(dt.timezone.utc))
    problems: list[Problem] = []
    if first:
        delay = cfg.retry_delay_seconds if args.retry_delay is None else args.retry_delay
        print(f"{len(first)} problem(s) on the first run; checking again in {delay:.0f}s")
        for p in first:
            print(f"  first run: {p.check} {p.url} {p.message}")
        time.sleep(delay)
        problems = confirmed(first, run_once(cfg, fetch, dt.datetime.now(dt.timezone.utc)))
    now = dt.datetime.now(dt.timezone.utc)
    Path(args.md_out).write_text(render_markdown(cfg, problems, len(cfg.pages), now), encoding="utf-8")
    Path(args.json_out).write_text(json.dumps({
        "ok": not problems,
        "fingerprint": fingerprint(problems),
        "issue_title": cfg.issue_title,
        "issue_label": cfg.issue_label,
        "problems": [p.__dict__ for p in problems],
    }, ensure_ascii=False, indent=2), encoding="utf-8")
    print(f"{len(problems)} confirmed problem(s)")
    for p in problems:
        print(f"  confirmed: {p.check} {p.url} {p.message}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
