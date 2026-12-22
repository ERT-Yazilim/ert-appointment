"""Keep local translations in step with translate.wordpress.org without ever overwriting it.

Approved translations on translate.wordpress.org always win. For every locale the
script downloads them and compares them with the local files:

    languages/ert-appointment-<locale>.po          plugin strings ("Stable" project)
    documentation/translations/readme-<locale>.po  readme strings ("Stable Readme" project)

Then it writes, for each locale and project, an import file that holds ONLY the
strings that are still untranslated on translate.wordpress.org:

    dist/translations-import/<project>-<wporg locale>-import.po

Upload only these import files with "Import Translations". Never upload a full
.po file: it would replace translations the locale team has corrected.

Usage:
    python scripts/sync-translations.py            # report and write the import files
    python scripts/sync-translations.py --apply    # also copy approved translations into
                                                   # the local .po files and rebuild .mo/.json
    python scripts/sync-translations.py --only tr_TR

Nothing in the repository changes without --apply. Needs Python 3.9+ and, for
--apply, msgfmt (gettext) on the PATH.
"""

from __future__ import annotations

import argparse
import json
import re
import shutil
import subprocess
import sys
import urllib.parse
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SLUG = "ert-appointment"
OUT_DIR = ROOT / "dist" / "translations-import"

# Local file suffix -> locale slug on translate.wordpress.org.
LOCALES = {
    "ar": "ar",
    "de_DE": "de",
    "es_ES": "es",
    "fr_FR": "fr",
    "ru_RU": "ru",
    "tr_TR": "tr",
}

PROJECTS = {
    "stable": lambda loc: ROOT / "languages" / f"{SLUG}-{loc}.po",
    "stable-readme": lambda loc: ROOT / "documentation" / "translations" / f"readme-{loc}.po",
}

EXPORT_URL = (
    "https://translate.wordpress.org/projects/wp-plugins/{slug}/{project}/{locale}/default/"
    "export-translations/?{query}"
)


# ── PO parsing ────────────────────────────────────────────────────────────────

def _unquote(lines: list[str]) -> str:
    out = []
    for line in lines:
        m = re.match(r'^(?:msg\w+(?:\[\d+\])?\s+)?"(.*)"\s*$', line)
        if m:
            out.append(m.group(1))
    return "".join(out)


def _decode(s: str) -> str:
    return re.sub(r'\\(.)', lambda m: {"n": "\n", "t": "\t", '"': '"', "\\": "\\"}.get(m.group(1), m.group(0)), s)


def _encode(s: str) -> str:
    return s.replace("\\", "\\\\").replace('"', '\\"').replace("\n", "\\n").replace("\t", "\\t")


class Entry:
    def __init__(self, block: str):
        self.block = block
        self.lines = block.split("\n")
        self.fields: dict[str, list[str]] = {}
        self.msgstr_lines: set[int] = set()
        current = None
        for i, line in enumerate(self.lines):
            m = re.match(r'^(msgctxt|msgid_plural|msgid|msgstr(?:\[\d+\])?)\s', line)
            if m:
                current = m.group(1)
                self.fields[current] = [line]
            elif line.startswith('"') and current:
                self.fields[current].append(line)
            else:
                current = None
                continue
            if current.startswith("msgstr"):
                self.msgstr_lines.add(i)
        self.fuzzy = any(line.startswith("#,") and "fuzzy" in line for line in self.lines)

    def get(self, name: str) -> str | None:
        return _decode(_unquote(self.fields[name])) if name in self.fields else None

    @property
    def key(self) -> tuple:
        return (self.get("msgctxt"), self.get("msgid"), self.get("msgid_plural"))

    @property
    def is_header(self) -> bool:
        return self.get("msgid") == "" and "msgid" in self.fields

    @property
    def msgstrs(self) -> list[str]:
        names = sorted(n for n in self.fields if n.startswith("msgstr"))
        return [self.get(n) or "" for n in names]

    @property
    def translated(self) -> bool:
        return not self.fuzzy and any(self.msgstrs) and all(self.msgstrs)

    def with_msgstrs(self, values: list[str]) -> str:
        """Same block with only the msgstr lines replaced."""
        kept = [ln for i, ln in enumerate(self.lines) if i not in self.msgstr_lines]
        plural = "msgid_plural" in self.fields
        new = ([f'msgstr[{i}] "{_encode(v)}"' for i, v in enumerate(values)]
               if plural else [f'msgstr "{_encode(values[0])}"'])
        return "\n".join(kept + new)


def parse(text: str) -> tuple[list[str], list[Entry]]:
    blocks = re.split(r"\n\s*\n", text.replace("\r\n", "\n").strip("\n"))
    entries = [Entry(b) for b in blocks]
    return blocks, entries


# ── translate.wordpress.org ───────────────────────────────────────────────────

def fetch(project: str, locale: str, status: str | None = None) -> str:
    query = {"format": "po"}
    if status:
        query["filters[status]"] = status
    url = EXPORT_URL.format(slug=SLUG, project=project, locale=locale,
                            query=urllib.parse.urlencode(query))
    req = urllib.request.Request(url, headers={"User-Agent": "translation-sync-script"})
    with urllib.request.urlopen(req, timeout=60) as resp:
        return resp.read().decode("utf-8")


def remote_map(text: str) -> dict[tuple, list[str]]:
    _, entries = parse(text)
    return {e.key: e.msgstrs for e in entries if not e.is_header and e.translated}


def remote_keys(text: str) -> set[tuple]:
    _, entries = parse(text)
    return {e.key for e in entries if not e.is_header}


# ── Main ──────────────────────────────────────────────────────────────────────

def rebuild_binaries(po: Path) -> None:
    if not shutil.which("msgfmt"):
        sys.exit("msgfmt not found: install gettext to rebuild the .mo file.")
    subprocess.run(["msgfmt", "-c", "-o", str(po.with_suffix(".mo")), str(po)], check=True)
    _, entries = parse(po.read_text(encoding="utf-8"))
    translations = {e.get("msgid"): e.msgstrs for e in entries if not e.is_header and e.translated}
    for js in po.parent.glob(f"{po.stem}-*.json"):
        data = json.loads(js.read_text(encoding="utf-8"))
        messages = data["locale_data"]["messages"]
        changed = False
        for msgid in list(messages):
            if msgid and msgid in translations and messages[msgid] != translations[msgid]:
                messages[msgid] = translations[msgid]
                changed = True
        if changed:
            # Same shape as WP-CLI's make-json output, which escapes slashes.
            body = json.dumps(data, separators=(",", ":")).replace("/", "\\/")
            js.write_bytes(body.encode("utf-8"))
            print(f"    updated {js.relative_to(ROOT)}")


def sync(project: str, local_loc: str, apply: bool) -> None:
    path = PROJECTS[project](local_loc)
    wp_loc = LOCALES[local_loc]
    label = f"{project} {local_loc}"
    if not path.exists():
        print(f"{label}: no local file ({path.relative_to(ROOT)}), skipped")
        return

    approved = remote_map(fetch(project, wp_loc))
    untranslated_export = fetch(project, wp_loc, "untranslated")
    untranslated = remote_keys(untranslated_export)

    raw = path.read_bytes().decode("utf-8")
    eol = "\r\n" if "\r\n" in raw else "\n"
    blocks, entries = parse(raw)

    differs = [e for e in entries if not e.is_header and e.key in approved and e.msgstrs != approved[e.key]]
    to_import = [e for e in entries if not e.is_header and e.key in untranslated and e.translated]

    print(f"{label}: {len(approved)} approved on translate.wordpress.org, "
          f"{len(differs)} differ locally, {len(untranslated)} untranslated there, "
          f"{len(to_import)} of those translated locally")

    # Import file: header of the export + only the strings still untranslated there.
    OUT_DIR.mkdir(parents=True, exist_ok=True)
    out = OUT_DIR / f"{project}-{wp_loc}-import.po"
    if to_import:
        head = untranslated_export.replace("\r\n", "\n").split("\n\n")[0]
        out.write_text("\n\n".join([head] + [e.block for e in to_import]) + "\n", encoding="utf-8", newline="\n")
        print(f"    import file: {out.relative_to(ROOT)}")
    elif out.exists():
        out.unlink()

    if apply and differs:
        new_blocks = []
        for block, entry in zip(blocks, entries):
            if not entry.is_header and entry.key in approved and entry.msgstrs != approved[entry.key]:
                new_blocks.append(entry.with_msgstrs(approved[entry.key]))
            else:
                new_blocks.append(block)
        body = "\n\n".join(new_blocks) + "\n"
        path.write_bytes(body.replace("\n", eol).encode("utf-8"))
        print(f"    applied {len(differs)} approved translations to {path.relative_to(ROOT)}")
        if project == "stable":
            rebuild_binaries(path)


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--apply", action="store_true", help="copy approved translations into the local files")
    parser.add_argument("--only", nargs="+", metavar="LOCALE", choices=sorted(LOCALES), help="local locale codes")
    args = parser.parse_args()

    for local_loc in args.only or sorted(LOCALES):
        for project in PROJECTS:
            sync(project, local_loc, args.apply)


if __name__ == "__main__":
    main()
