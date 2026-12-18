"""Build the documentation pages from documentation/*.md with pandoc:

- documentation/*.docx       Word files of the user guides, for people who
                             need them;
- documentation/web/*.html   the page content as WordPress block markup. In
                             the block editor open ⋮ → Code editor, replace
                             everything with the file's content and save, or
                             send it with scripts/publish-docs.py. The page
                             title comes from WordPress, so headings start at
                             H2.

documentation/pages.json describes the website pages. For every page listed
there the script also adds:

- the theme's table of contents block (ert/toc) under the first paragraph;
- the contact form shortcode where the source has <!-- ert:contact-form -->;
- a "Related pages" list with the other documentation pages of the language.

Pages marked "handwritten" (the landing pages) are written by hand in
documentation/web/ and are not generated.

The Markdown files are the source; edit them and re-run this script. The
generated files are committed next to them.

Usage:
    python scripts/build-user-guides.py            # this plugin
    python scripts/build-user-guides.py PATH ...    # other plugin folders

Requires pandoc (https://pandoc.org) on PATH.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
META_TEMPLATE = Path(__file__).with_name("guide-meta.template")
FORM_MARKER = "<!-- ert:contact-form -->"


def build(plugin_dir: Path) -> int:
    docs = plugin_dir / "documentation"
    sources = sorted(docs.glob("*.md"))
    if not sources:
        print(f"no Markdown files in {docs}")
        return 0
    config = load_config(docs)
    for md in sources:
        if md.stem.startswith("user-guide"):
            out = md.with_suffix(".docx")
            subprocess.run(
                ["pandoc", str(md), "--from=markdown", "--to=docx",
                 "--toc", "--toc-depth=2", f"--output={out}"],
                check=True,
            )
            print(f"{md.relative_to(plugin_dir)} -> {out.relative_to(plugin_dir)}")
        web = docs / "web" / md.with_suffix(".html").name
        build_web(md, web, config)
        print(f"{md.relative_to(plugin_dir)} -> {web.relative_to(plugin_dir)}")
    return len(sources)


def load_config(docs: Path) -> dict:
    path = docs / "pages.json"
    if not path.exists():
        return {"pages": {}}
    return json.loads(path.read_text(encoding="utf-8"))


def build_web(md: Path, out: Path, config: dict) -> None:
    """Write the page content as block markup, ready for the Code editor."""
    out.parent.mkdir(exist_ok=True)

    def pandoc(*args: str) -> str:
        return subprocess.run(
            ["pandoc", str(md), "--from=markdown", *args],
            check=True, capture_output=True, encoding="utf-8",
        ).stdout

    body = pandoc("--to=html5", "--shift-heading-level-by=1", "--wrap=none")
    meta = pandoc("--to=plain", "--template=" + str(META_TEMPLATE)).splitlines()
    lang = ((meta + [""])[0] or "en").strip()

    page = config.get("pages", {}).get(md.stem, {})
    blocks = to_blocks(body, page.get("contact_form", ""))
    if page:
        blocks.insert(1 if blocks and blocks[0].startswith("<!-- wp:paragraph") else 0,
                      toc_block(config, lang))
        related = related_blocks(config, md.stem, lang)
        if related:
            blocks.extend(related)

    # No header comment: the file is pasted whole, and a comment outside a
    # block would become an empty Classic block. See documentation/web/README.md.
    out.write_text("\n\n".join(blocks) + "\n", encoding="utf-8", newline="\n")


# ── HTML → block markup ──────────────────────────────────────────────────────

def split_top(html: str) -> list[tuple[str, str, str]]:
    """Split HTML into its top-level elements: (tag, attributes, inner HTML).

    Comments come back with the tag "!--" and the whole comment as inner HTML.
    """
    items: list[tuple[str, str, str]] = []
    pos = 0
    while True:
        while pos < len(html) and html[pos].isspace():
            pos += 1
        if pos >= len(html):
            return items
        if html.startswith("<!--", pos):
            end = html.index("-->", pos) + 3
            items.append(("!--", "", html[pos:end]))
            pos = end
            continue
        m = re.compile(r"<([a-z][a-z0-9]*)([^>]*)>").match(html, pos)
        if not m:
            raise ValueError(f"unexpected text at top level: {html[pos:pos + 60]!r}")
        tag, attrs = m.group(1), m.group(2)
        if attrs.rstrip().endswith("/") or tag in ("hr", "br", "img", "col"):
            items.append((tag, attrs, ""))
            pos = m.end()
            continue
        depth, scan = 1, m.end()
        opener = re.compile(rf"<{tag}[\s>]|</{tag}>")
        while depth:
            n = opener.search(html, scan)
            if not n:
                raise ValueError(f"unclosed <{tag}>")
            depth += -1 if n.group(0).startswith("</") else 1
            scan = n.end()
        close = len(f"</{tag}>")
        items.append((tag, attrs, html[m.end():scan - close]))
        pos = scan


def to_blocks(html: str, contact_form: str = "") -> list[str]:
    blocks: list[str] = []
    for tag, attrs, inner in split_top(html):
        if tag == "!--":
            if inner.strip() == FORM_MARKER:
                if contact_form:
                    blocks.append(f"<!-- wp:shortcode -->\n{contact_form}\n<!-- /wp:shortcode -->")
                continue
            raise ValueError(f"unexpected comment: {inner[:60]!r}")
        if tag == "p":
            blocks.append(f"<!-- wp:paragraph -->\n<p>{inner}</p>\n<!-- /wp:paragraph -->")
        elif re.fullmatch(r"h[2-6]", tag):
            level = int(tag[1])
            opts = "" if level == 2 else f' {{"level":{level}}}'
            blocks.append(f'<!-- wp:heading{opts} -->\n<{tag} class="wp-block-heading">{inner}</{tag}>\n<!-- /wp:heading -->')
        elif tag in ("ul", "ol"):
            blocks.append(list_block(tag, inner))
        elif tag == "table":
            blocks.append(table_block(inner))
        elif tag == "blockquote":
            blocks.append('<!-- wp:quote -->\n<blockquote class="wp-block-quote">'
                          + "\n\n".join(to_blocks(inner)) + "</blockquote>\n<!-- /wp:quote -->")
        elif tag == "hr":
            blocks.append('<!-- wp:separator -->\n<hr class="wp-block-separator has-alpha-channel-opacity"/>\n<!-- /wp:separator -->')
        else:
            raise ValueError(f"no block for <{tag}>")
    return blocks


def list_block(tag: str, inner: str) -> str:
    opts = ' {"ordered":true}' if tag == "ol" else ""
    items = []
    for li_tag, _, li in split_top(inner):
        if li_tag != "li":
            raise ValueError(f"<{li_tag}> inside a list")
        nested = ""
        m = re.search(r"<(ul|ol)[\s>]", li)
        if m:
            text, rest = li[:m.start()], li[m.start():]
            nested = "".join(list_block(t, i) for t, _, i in split_top(rest))
        else:
            text = li
        # Loose lists wrap items in <p>; a list item holds inline content only.
        parts = [i for t, _, i in split_top(text)] if text.lstrip().startswith("<p>") else [text]
        text = "<br>".join(p.strip() for p in parts)
        items.append(f"<!-- wp:list-item -->\n<li>{text.strip()}{nested}</li>\n<!-- /wp:list-item -->")
    return (f'<!-- wp:list{opts} -->\n<{tag} class="wp-block-list">' + "\n\n".join(items)
            + f"</{tag}>\n<!-- /wp:list -->")


def table_block(inner: str) -> str:
    inner = re.sub(r"<colgroup>.*?</colgroup>", "", inner, flags=re.S)
    inner = re.sub(r"<(thead|tbody|tr|th|td)\s[^>]*>", r"<\1>", inner)
    inner = re.sub(r">\s+<", "><", inner.strip())
    return ('<!-- wp:table -->\n<figure class="wp-block-table"><table class="has-fixed-layout">'
            + inner + "</table></figure>\n<!-- /wp:table -->")


def toc_block(config: dict, lang: str) -> str:
    toc = config.get("toc", {})
    attrs: dict = {}
    title = toc.get("title", {}).get(lang, "")
    if title:
        attrs["title"] = title
    if toc.get("maxDepth"):
        attrs["maxDepth"] = toc["maxDepth"]
    opts = " " + json.dumps(attrs, ensure_ascii=False, separators=(",", ":")) if attrs else ""
    return f"<!-- wp:ert/toc{opts} /-->"


def related_blocks(config: dict, name: str, lang: str) -> list[str]:
    rel = config.get("related", {})
    pages = config.get("pages", {})
    links = []
    for kind in rel.get("order", []):
        key = f"{kind}-{lang}"
        if key == name or key not in pages:
            continue
        url = config.get("site", "") + pages[key]["path"]
        links.append(f'<!-- wp:list-item -->\n<li><a href="{url}">{pages[key]["label"]}</a></li>\n<!-- /wp:list-item -->')
    if not links:
        return []
    heading = rel.get("heading", {}).get(lang, "Related pages")
    return [
        f'<!-- wp:heading -->\n<h2 class="wp-block-heading">{heading}</h2>\n<!-- /wp:heading -->',
        '<!-- wp:list -->\n<ul class="wp-block-list">' + "\n\n".join(links) + "</ul>\n<!-- /wp:list -->",
    ]


def main() -> None:
    if shutil.which("pandoc") is None:
        sys.exit("pandoc not found on PATH")
    targets = [Path(p).resolve() for p in sys.argv[1:]] or [ROOT]
    for target in targets:
        build(target)


if __name__ == "__main__":
    main()
