"""Send the website pages and the store product pages to the site.

Reads documentation/pages.json of a plugin folder and compares everything in
it with the site. Nothing is changed unless --apply is given.

"pages" are WordPress pages: the introduction pages, the user guides, the
changelog and the other documentation pages. Their content is the block markup
in documentation/web/<name>.html (run scripts/build-user-guides.py first).

"products" are products of the store. The texts of a product are in
documentation/store/<name>.json, or in the file its "source" names:

    name                the product name
    short_description   the short description
    description         file with the description (HTML)
    changelog           file with the version history ("## 1.2.3 - 2026-12-25"
                        and one "- " line per change)
    release             "changelog": the version and its date are taken from
                        the first heading of the changelog;
                        "store": the store sets them itself when a release is
                        published, so the changelog is only sent when it
                        starts with the version the store shows
    fields              the fields under the description, by their key
    install_steps       the installation steps (num, title, icon, desc)
    faq                 the questions and answers (q, a)

What the file leaves out is not touched, and neither are prices, variations,
images and license settings.

Authentication uses a WordPress Application Password of an administrator
account (Users → Profile → Application Passwords). Put it in environment
variables, never in a file in the repository:

    ERT_WP_USER          the WordPress user name
    ERT_WP_APP_PASSWORD  the application password

Usage:
    python scripts/publish-docs.py                     # compare everything
    python scripts/publish-docs.py --diff              # also print the differences
    python scripts/publish-docs.py --only support-en   # one or more pages or products
    python scripts/publish-docs.py --apply             # update what differs
    python scripts/publish-docs.py . ../other-plugin   # several plugin folders

Before anything is changed its previous content is saved under
dist/site-backups/ of the plugin folder. WordPress also keeps a revision of
every page update; it keeps none of the product fields.
"""

from __future__ import annotations

import argparse
import base64
import difflib
import json
import os
import re
import sys
import time
import urllib.error
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
USER_AGENT = "ert-docs-publisher/1.1"

PAGE_FIELDS = "id,link,content,modified"
PRODUCT_FIELDS = "id,name,permalink,date_modified,description,short_description,meta_data"

META_CHANGELOG = "_ert_changelog"
META_VERSION = "_ert_product_version"
META_UPDATED = "_ert_last_updated"
META_STEPS = "_ert_install_steps"
META_FAQ = "_ert_product_faqs"
STEP_KEYS = ("num", "title", "desc", "icon")
FAQ_KEYS = ("q", "a")

# Tags the classic editor puts on lines of their own when a product is saved by hand.
BLOCK_TAGS = r"(?:p|ul|ol|li|h[1-6]|div|blockquote|table|thead|tbody|tr|td|th|hr|br|figure|figcaption|pre)"
PARAGRAPH = "\u00b6"


def normalize(text: str) -> str:
    lines = str(text).replace("\r\n", "\n").replace("\r", "\n").strip().split("\n")
    return "\n".join(line.rstrip() for line in lines)


def html_fingerprint(text: str) -> str:
    """The HTML of a description without its layout.

    When a product is saved in the admin, the editor drops the <p> tags, indents
    the list items and removes blank lines. Both forms give the same result here.
    """
    text = str(text).replace("\r\n", "\n").replace("\r", "\n")
    text = re.sub(r"[ \t]*</?p>[ \t]*", "\n\n", text, flags=re.I)
    text = re.sub(r"[ \t]*\n(?:[ \t]*\n)+[ \t]*", PARAGRAPH, text)
    text = re.sub(r"[ \t\n]+", " ", text)
    text = re.sub(rf"[ {PARAGRAPH}]*(</?{BLOCK_TAGS}\b[^>]*>)[ {PARAGRAPH}]*", r"\1", text, flags=re.I)
    return text.strip(" " + PARAGRAPH)


def html_lines(text: str) -> list[str]:
    marked = re.sub(rf"(<(?:h[1-6]|p|ul|ol|li|table|tr)\b)", r"\n\1", html_fingerprint(text))
    return [line for line in marked.replace(PARAGRAPH, "\n").split("\n") if line]


def rows(value: object, keys: tuple[str, ...]) -> list[dict]:
    """A list of steps or questions with the known keys only, as plain text."""
    if not isinstance(value, list):
        return []
    return [{key: normalize(row.get(key, "")) for key in keys} for row in value if isinstance(row, dict)]


def changelog_top(text: str) -> tuple[str, str]:
    """Version and date of the first heading: "## 1.2.3 - 2026-12-25"."""
    m = re.search(r"(?m)^#{1,6}\s*\[?v?(\d+(?:\.\d+)+)\]?(?:\s*[-\u2013\u2014]\s*(\d{4}-\d{2}-\d{2}))?\s*$", text)
    return (m.group(1), m.group(2) or "") if m else ("", "")


def version_key(version: str) -> tuple[int, ...]:
    return tuple(int(part) for part in re.findall(r"\d+", version))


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
            with urllib.request.urlopen(req, timeout=60) as res:
                return json.loads(res.read().decode("utf-8"))
        except urllib.error.HTTPError as err:
            detail = err.read().decode("utf-8", "replace")[:300]
            raise SystemExit(f"{method} {path.split('?')[0]}: HTTP {err.code} {detail}") from None

    def page(self, page_id: int) -> dict:
        return self.request("GET", f"/wp/v2/pages/{page_id}?context=edit&_fields={PAGE_FIELDS}")

    def update_page(self, page_id: int, content: str) -> dict:
        return self.request("POST", f"/wp/v2/pages/{page_id}?context=edit&_fields={PAGE_FIELDS}", {"content": content})

    def product(self, product_id: int) -> dict:
        return self.request("GET", f"/wc/v3/products/{product_id}?context=edit&_fields={PRODUCT_FIELDS}")

    def update_product(self, product_id: int, data: dict) -> dict:
        return self.request("POST", f"/wc/v3/products/{product_id}?context=edit&_fields={PRODUCT_FIELDS}", data)


class Field:
    """One text of a product: what the repository has and what the site has."""

    def __init__(self, label: str, kind: str, key: str, local: object, live: object, hold: str = "") -> None:
        self.label, self.kind, self.key, self.local, self.live, self.hold = label, kind, key, local, live, hold

    @property
    def meta(self) -> bool:
        return self.key.startswith("_")

    def lines(self, value: object) -> list[str]:
        if self.kind == "html":
            return html_lines(value or "")
        if self.kind == "rows":
            return json.dumps(value or [], ensure_ascii=False, indent=1).split("\n")
        return normalize(value or "").split("\n")

    @property
    def same(self) -> bool:
        return self.lines(self.local) == self.lines(self.live)

    def diff(self) -> list[str]:
        return list(difflib.unified_diff(self.lines(self.live), self.lines(self.local),
                                         "site", "repository", lineterm="", n=1))


def read_source(docs: Path, name: str, entry: dict) -> tuple[dict, Path]:
    path = docs / entry.get("source", f"store/{name}.json")
    if not path.exists():
        sys.exit(f"{name}: {path} not found")
    return json.loads(path.read_text(encoding="utf-8")), path.parent


def product_fields(name: str, source: dict, folder: Path, live: dict) -> list[Field]:
    meta = {row.get("key"): row.get("value") for row in live.get("meta_data") or []}
    fields: list[Field] = []

    if "name" in source:
        fields.append(Field("name", "text", "name", source["name"], live.get("name", "")))
    if "short_description" in source:
        fields.append(Field("short description", "html", "short_description",
                            source["short_description"], live.get("short_description", "")))
    if "description" in source:
        text = (folder / source["description"]).read_text(encoding="utf-8").strip() + "\n"
        fields.append(Field("description", "html", "description", text, live.get("description", "")))

    for key, value in (source.get("fields") or {}).items():
        if key in (META_CHANGELOG, META_VERSION, META_UPDATED, META_STEPS, META_FAQ) or not key.startswith("_"):
            sys.exit(f"{name}: \"{key}\" cannot be listed under \"fields\"")
        fields.append(Field(key, "text", key, str(value), meta.get(key) or ""))

    if "changelog" in source:
        text = normalize((folder / source["changelog"]).read_text(encoding="utf-8"))
        version, date = changelog_top(text)
        mode = source.get("release")
        if mode not in ("changelog", "store"):
            sys.exit(f"{name}: \"release\" must be \"changelog\" or \"store\"")
        if not version:
            sys.exit(f"{name}: {source['changelog']} does not start with a version heading")
        hold = ""
        if mode == "store":
            shown = str(meta.get(META_VERSION) or "")
            if version_key(version) > version_key(shown):
                hold = f"it starts at {version} but the store is at {shown or 'no version'}: send it after the release"
            elif version != shown:
                hold = f"the store is at {shown} but the changelog starts at {version}: add the {shown} section first"
        fields.append(Field("changelog", "text", META_CHANGELOG, text, meta.get(META_CHANGELOG) or "", hold))
        if mode == "changelog":
            if not date:
                sys.exit(f"{name}: the first heading of {source['changelog']} needs a date (## {version} - YYYY-MM-DD)")
            fields.append(Field("version", "text", META_VERSION, version, meta.get(META_VERSION) or ""))
            fields.append(Field("last updated", "text", META_UPDATED, date, meta.get(META_UPDATED) or ""))

    if "install_steps" in source:
        fields.append(Field("installation steps", "rows", META_STEPS,
                            rows(source["install_steps"], STEP_KEYS), rows(meta.get(META_STEPS), STEP_KEYS)))
    if "faq" in source:
        fields.append(Field("FAQ", "rows", META_FAQ, rows(source["faq"], FAQ_KEYS), rows(meta.get(META_FAQ), FAQ_KEYS)))

    for field in fields:
        if field.kind == "rows" and any("\\" in text for row in field.local for text in row.values()):
            sys.exit(f"{name}: a backslash in the {field.label} would be lost on the site")
    return fields


def product_payload(fields: list[Field]) -> dict:
    data: dict = {}
    for field in fields:
        if field.meta:
            value = field.local if field.local not in ([], "") else None  # null removes the field
            data.setdefault("meta_data", []).append({"key": field.key, "value": value})
        else:
            data[field.key] = field.local
    return data


def save_backup(plugin_dir: Path, name: str, content: dict) -> Path:
    folder = plugin_dir / "dist" / "site-backups"
    folder.mkdir(parents=True, exist_ok=True)
    path = folder / f"{time.strftime('%Y%m%d-%H%M%S')}-{name}.json"
    path.write_text(json.dumps(content, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    return path


def publish_page(site: Site, plugin_dir: Path, name: str, entry: dict, args: argparse.Namespace) -> bool:
    file = plugin_dir / "documentation" / "web" / f"{name}.html"
    if not file.exists():
        sys.exit(f"{name}: {file} not found (run scripts/build-user-guides.py)")
    text = file.read_text(encoding="utf-8")
    remote = site.page(entry["id"])
    live = remote["content"]["raw"]
    if normalize(text) == normalize(live):
        print(f"{name:14} same      {remote['link']}")
        return False
    diff = list(difflib.unified_diff(normalize(live).split("\n"), normalize(text).split("\n"),
                                     "site", "repository", lineterm="", n=1))
    added = sum(1 for line in diff if line.startswith("+") and not line.startswith("+++"))
    removed = sum(1 for line in diff if line.startswith("-") and not line.startswith("---"))
    print(f"{name:14} differs   +{added} -{removed} lines   (site modified {remote['modified']})")
    if args.diff:
        print("\n".join(diff))
    if not args.apply:
        return True
    backup = save_backup(plugin_dir, name, {"kind": "page", "id": entry["id"], "link": remote["link"],
                                            "modified": remote["modified"], "content": live})
    result = site.update_page(entry["id"], text)
    stored = normalize(result.get("content", {}).get("raw", "")) == normalize(text)
    print(f"{name:14} updated   {result.get('link', '')}   (previous content: {backup.relative_to(plugin_dir)})")
    if not stored:
        print(f"{'':14} the site stored the page differently; run again with --diff")
    return True


def publish_product(site: Site, plugin_dir: Path, name: str, entry: dict, args: argparse.Namespace) -> bool:
    source, folder = read_source(plugin_dir / "documentation", name, entry)
    remote = site.product(entry["id"])
    fields = product_fields(name, source, folder, remote)
    changed = [field for field in fields if not field.same]
    held = [field for field in changed if field.hold]
    ready = [field for field in changed if not field.hold]
    if not changed:
        print(f"{name:14} same      {remote.get('permalink', '')}")
        return False
    labels = ", ".join(field.label for field in ready) or "nothing to send"
    print(f"{name:14} differs   {labels}   (site modified {remote.get('date_modified', '?')})")
    for field in held:
        print(f"{'':14} {field.label} is held back: {field.hold}")
    if args.diff:
        for field in changed:
            print(f"--- {name}: {field.label}")
            print("\n".join(field.diff()[2:]))
    if not args.apply or not ready:
        return True
    backup = save_backup(plugin_dir, name, {
        "kind": "product", "id": entry["id"], "link": remote.get("permalink", ""),
        "modified": remote.get("date_modified", ""),
        "previous": {field.key: field.live for field in ready},
    })
    result = site.update_product(entry["id"], product_payload(ready))
    after = {field.key: field for field in product_fields(name, source, folder, result)}
    wrong = [field.label for field in ready if not after[field.key].same]
    print(f"{name:14} updated   {result.get('permalink', '')}   (previous values: {backup.relative_to(plugin_dir)})")
    if wrong:
        print(f"{'':14} the site stored these differently: {', '.join(wrong)}; run again with --diff")
    return True


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    parser.add_argument("paths", nargs="*", default=[str(ROOT)], metavar="PATH", help="plugin folder(s)")
    parser.add_argument("--only", nargs="+", metavar="NAME", help="page or product names from pages.json")
    parser.add_argument("--diff", action="store_true", help="print the differences")
    parser.add_argument("--apply", action="store_true", help="update what differs")
    parser.add_argument("--site", help="override the site address from pages.json (e.g. a test site)")
    args = parser.parse_args()
    sys.stdout.reconfigure(encoding="utf-8")

    user, password = os.environ.get("ERT_WP_USER"), os.environ.get("ERT_WP_APP_PASSWORD")
    if not user or not password:
        sys.exit("set ERT_WP_USER and ERT_WP_APP_PASSWORD (an Application Password) first")

    jobs = []
    known: set[str] = set()
    for path in args.paths:
        plugin_dir = Path(path).resolve()
        config_file = plugin_dir / "documentation" / "pages.json"
        if not config_file.exists():
            sys.exit(f"{config_file} not found")
        config = json.loads(config_file.read_text(encoding="utf-8"))
        base = args.site or config["site"]
        if not base.startswith("https://") and not base.startswith(("http://localhost", "http://127.0.0.1")):
            sys.exit(f"refusing to send credentials over plain HTTP to {base}")
        pages, products = config.get("pages") or {}, config.get("products") or {}
        both = set(pages) & set(products)
        if both:
            sys.exit(f"{config_file}: {', '.join(sorted(both))} is both a page and a product")
        known |= set(pages) | set(products)
        jobs.append((plugin_dir, Site(base, user, password), pages, products))

    unknown = [name for name in args.only or [] if name not in known]
    if unknown:
        sys.exit(f"unknown page(s) or product(s): {', '.join(unknown)}")

    differing = 0
    for plugin_dir, site, pages, products in jobs:
        if len(jobs) > 1:
            print(f"== {plugin_dir.name}")
        for name, entry in pages.items():
            if not args.only or name in args.only:
                differing += publish_page(site, plugin_dir, name, entry, args)
        for name, entry in products.items():
            if not args.only or name in args.only:
                differing += publish_product(site, plugin_dir, name, entry, args)

    if not differing:
        print("\nEverything matches the repository.")
    elif not args.apply:
        print(f"\n{differing} page(s) or product(s) differ. Run again with --apply to update them.")


if __name__ == "__main__":
    main()
