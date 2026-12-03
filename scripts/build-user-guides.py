"""Build the user guides: documentation/*.md -> documentation/*.docx (pandoc).

The Markdown files are the source; edit them and re-run this script. The DOCX
files are generated and committed next to them for people who need Word files.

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
    return len(sources)


def main() -> None:
    if shutil.which("pandoc") is None:
        sys.exit("pandoc not found on PATH")
    targets = [Path(p).resolve() for p in sys.argv[1:]] or [ROOT]
    for target in targets:
        build(target)


if __name__ == "__main__":
    main()
