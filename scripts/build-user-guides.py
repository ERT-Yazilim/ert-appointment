"""Build the user guides from documentation/*.md with pandoc:

- documentation/*.docx       Word files, for people who need them;
- documentation/web/*.html   the guide's body for the website. Open the file in
                             a browser, select all, copy and paste it into an
                             empty WordPress page: the block editor turns it
                             into headings, lists and tables. The page title
                             comes from WordPress, so headings start at H2.

The Markdown files are the source; edit them and re-run this script. The
generated files are committed next to them.

Usage:
    python scripts/build-user-guides.py            # this plugin
    python scripts/build-user-guides.py PATH ...    # other plugin folders

Requires pandoc (https://pandoc.org) on PATH.
"""

from __future__ import annotations

import shutil
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]


def build(plugin_dir: Path) -> int:
    docs = plugin_dir / "documentation"
    sources = sorted(docs.glob("*.md"))
    if not sources:
        print(f"no Markdown files in {docs}")
        return 0
    for md in sources:
        out = md.with_suffix(".docx")
        subprocess.run(
            [
                "pandoc",
                str(md),
                "--from=markdown",
                "--to=docx",
                "--toc",
                "--toc-depth=2",
                f"--output={out}",
            ],
            check=True,
        )
        print(f"{md.relative_to(plugin_dir)} -> {out.relative_to(plugin_dir)}")
        web = docs / "web" / md.with_suffix(".html").name
        build_web(md, web)
        print(f"{md.relative_to(plugin_dir)} -> {web.relative_to(plugin_dir)}")
    return len(sources)


WEB_PAGE = """<!DOCTYPE html>
<html lang="{lang}">
<head>
<meta charset="utf-8">
<title>{title}</title>
<style>
body {{ max-width: 46rem; margin: 2rem auto; padding: 0 1rem;
       font: 16px/1.6 system-ui, sans-serif; color: #1e1e1e; }}
table {{ border-collapse: collapse; width: 100%; }}
th, td {{ border: 1px solid #ccc; padding: .4rem .6rem; text-align: left;
         vertical-align: top; }}
code {{ background: #f2f2f2; padding: 0 .2em; }}
</style>
</head>
<body>
{body}
</body>
</html>
"""


def build_web(md: Path, out: Path) -> None:
    """Write the guide's body as a page that only holds the content to copy."""
    out.parent.mkdir(exist_ok=True)

    def pandoc(*args: str) -> str:
        return subprocess.run(
            ["pandoc", str(md), "--from=markdown", *args],
            check=True, capture_output=True, encoding="utf-8",
        ).stdout

    body = pandoc("--to=html5", "--shift-heading-level-by=1", "--wrap=none")
    meta = pandoc("--to=plain", "--template=" + str(META_TEMPLATE)).splitlines()
    lang, title = (meta + ["", ""])[:2]
    out.write_text(
        WEB_PAGE.format(lang=lang or "en", title=title, body=body.strip()),
        encoding="utf-8", newline="\n",
    )


META_TEMPLATE = Path(__file__).with_name("guide-meta.template")


def main() -> None:
    if shutil.which("pandoc") is None:
        sys.exit("pandoc not found on PATH")
    targets = [Path(p).resolve() for p in sys.argv[1:]] or [ROOT]
    for target in targets:
        build(target)


if __name__ == "__main__":
    main()
