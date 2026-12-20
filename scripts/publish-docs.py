"""Send the documentation pages to the website through the WordPress REST API.

Reads documentation/pages.json (page IDs and addresses) and the block markup
in documentation/web/<name>.html, and compares each page with the content on
the site. Nothing is changed unless --apply is given.

Authentication uses a WordPress Application Password of an editor or
administrator account (Users → Profile → Application Passwords). Put it in
environment variables, never in a file in the repository:

    ERT_WP_USER          the WordPress user name
    ERT_WP_APP_PASSWORD  the application password

Usage:
    python scripts/publish-docs.py                     # compare all pages
    python scripts/publish-docs.py --diff              # also print the differences
    python scripts/publish-docs.py --only support-en   # one or more pages
    python scripts/publish-docs.py --apply             # update the pages that differ
    python scripts/publish-docs.py PATH                # another plugin folder

WordPress keeps a revision of every update, so a page can be restored from
its Revisions screen. Run scripts/build-user-guides.py first.
"""

from __future__ import annotations

import argparse
import base64
import difflib
import json
import os
import sys
import urllib.error
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
USER_AGENT = "ert-docs-publisher/1.0"


def normalize(text: str) -> str:
    lines = text.replace("\r\n", "\n").strip().split("\n")
    return "\n".join(line.rstrip() for line in lines)


class Site:
    def __init__(self, base: str, user: str, password: str) -> None:
        self.base = base.rstrip("/")
        token = base64.b64encode(f"{user}:{password}".encode()).decode()
        self.auth = f"Basic {token}"

    def request(self, method: str, path: str, data: dict | None = None) -> dict:
        body = json.dumps(data).encode() if data is not None else None
        req = urllib.request.Request(
            self.base + "/wp-json" + path, data=body, method=method,
            headers={"Authorization": self.auth, "User-Agent": USER_AGENT,
                     "Content-Type": "application/json", "Accept": "application/json"},
        )
        try:
            with urllib.request.urlopen(req, timeout=30) as res:
                return json.loads(res.read().decode("utf-8"))
        except urllib.error.HTTPError as err:
            detail = err.read().decode("utf-8", "replace")[:300]
            raise SystemExit(f"{method} {path}: HTTP {err.code} {detail}") from None

    def page(self, page_id: int) -> dict:
        return self.request("GET", f"/wp/v2/pages/{page_id}?context=edit&_fields=id,link,content,modified")

    def update(self, page_id: int, content: str) -> dict:
        return self.request("POST", f"/wp/v2/pages/{page_id}", {"content": content})


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    parser.add_argument("path", nargs="?", default=str(ROOT), help="plugin folder")
    parser.add_argument("--only", nargs="+", metavar="NAME", help="page names from pages.json")
    parser.add_argument("--diff", action="store_true", help="print the differences")
    parser.add_argument("--apply", action="store_true", help="update the pages that differ")
    parser.add_argument("--site", help="override the site address from pages.json (e.g. a test site)")
    args = parser.parse_args()
    sys.stdout.reconfigure(encoding="utf-8")

    docs = Path(args.path).resolve() / "documentation"
    config = json.loads((docs / "pages.json").read_text(encoding="utf-8"))
    base = args.site or config["site"]
    if not base.startswith("https://") and not base.startswith(("http://localhost", "http://127.0.0.1")):
        sys.exit(f"refusing to send credentials over plain HTTP to {base}")

    user, password = os.environ.get("ERT_WP_USER"), os.environ.get("ERT_WP_APP_PASSWORD")
    if not user or not password:
        sys.exit("set ERT_WP_USER and ERT_WP_APP_PASSWORD (an Application Password) first")
    site = Site(base, user, password)

    pages = config["pages"]
    names = args.only or list(pages)
    unknown = [n for n in names if n not in pages]
    if unknown:
        sys.exit(f"unknown page(s): {', '.join(unknown)}")

    changed = []
    for name in names:
        local = normalize((docs / "web" / f"{name}.html").read_text(encoding="utf-8"))
        remote = site.page(pages[name]["id"])
        live = normalize(remote["content"]["raw"])
        if local == live:
            print(f"{name:14} same      {remote['link']}")
            continue
        diff = list(difflib.unified_diff(live.split("\n"), local.split("\n"),
                                         "site", "repository", lineterm="", n=1))
        added = sum(1 for l in diff if l.startswith("+") and not l.startswith("+++"))
        removed = sum(1 for l in diff if l.startswith("-") and not l.startswith("---"))
        print(f"{name:14} differs   +{added} -{removed} lines   (site modified {remote['modified']})")
        if args.diff:
            print("\n".join(diff))
        changed.append(name)

    if not changed:
        print("\nAll pages match the repository.")
        return
    if not args.apply:
        print(f"\n{len(changed)} page(s) differ. Run again with --apply to update them.")
        return
    for name in changed:
        local = (docs / "web" / f"{name}.html").read_text(encoding="utf-8")
        result = site.update(pages[name]["id"], local)
        print(f"{name:14} updated   {result.get('link', '')}")


if __name__ == "__main__":
    main()
