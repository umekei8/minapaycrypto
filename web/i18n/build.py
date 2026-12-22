#!/usr/bin/env python3
"""Builds the English, Chinese and Korean pages of the corporate site from the Japanese ones.

The Japanese pages (web/public/index.html, agent.html) are the source. Each Japanese text (text nodes and
alt / aria-label / title / content attributes) is looked up in web/i18n/<lang>.json, keyed by the exact
Japanese text, and the page is written to web/public/<dir>/. A Japanese text without a translation fails
the build, so a page never goes out half-translated.

Also keeps the stylesheet name in step with its content (styles.<hash>.css), so browsers fetch a new one.

  python3 web/i18n/build.py           write the pages
  python3 web/i18n/build.py --check   fail if the written pages are not up to date (used by web-deploy)
"""
import hashlib
import json
import re
import sys
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PUBLIC = ROOT / 'public'
PAGES = ['index.html', 'merchant.html', 'agent.html', 'agent-guide.html', 'cashback.html']
LANGS = {'en': 'en', 'zh': 'zh', 'ko': 'ko'}   # json file -> output folder
JAPANESE = re.compile(r'[\u3040-\u30ff\u4e00-\u9fff\uff00-\uffef]')
ATTRS = ('alt', 'aria-label', 'title', 'content', 'placeholder')
# Extra fonts for scripts Noto Sans JP does not cover well.
FONTS = {'zh-Hans': ('Noto+Sans+SC', "'Noto Sans SC'"), 'ko': ('Noto+Sans+KR', "'Noto Sans KR'")}
# Proper names kept in Japanese inside translations.
KEEP = ('株式会社GANECCI', '売れるネット広告社')
LABELS = {'ja': '日本語', 'en': 'English', 'zh-Hans': '简体中文', 'ko': '한국어'}


class Texts(HTMLParser):
    """Japanese texts of a page, skipping scripts, styles and [data-i18n-skip] elements."""

    def __init__(self):
        super().__init__(convert_charrefs=False)
        self.found, self.stack, self.skip = [], [], 0

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        skip = tag in ('script', 'style') or 'data-i18n-skip' in a
        if tag not in ('br', 'img', 'meta', 'link', 'input', 'source', 'path', 'circle'):
            self.stack.append(skip)
            self.skip += skip
        if self.skip or skip:
            return
        for k in ATTRS:
            v = a.get(k)
            if v and JAPANESE.search(v):
                self.found.append(v.strip())

    def handle_startendtag(self, tag, attrs):
        a = dict(attrs)
        if self.skip or 'data-i18n-skip' in a:
            return
        for k in ATTRS:
            v = a.get(k)
            if v and JAPANESE.search(v):
                self.found.append(v.strip())

    def handle_endtag(self, tag):
        if tag in ('br', 'img', 'meta', 'link', 'input', 'source', 'path', 'circle'):
            return
        if self.stack:
            self.skip -= self.stack.pop()

    def handle_data(self, d):
        if not self.skip and d.strip() and JAPANESE.search(d):
            self.found.append(d.strip())


def stylesheet() -> str:
    """styles.css copied to styles.<hash>.css (old copies removed); returns the new name."""
    css = (PUBLIC / 'styles.css').read_bytes()
    name = f'styles.{hashlib.sha256(css).hexdigest()[:12]}.css'
    return name


def translate(html: str, strings: dict, page: str, lang: str, note: str, css: str) -> str:
    p = Texts()
    p.feed(html)
    missing = sorted({t for t in p.found if t not in strings})
    if missing:
        sys.exit(f'{lang}: {page}: no translation for:\n  ' + '\n  '.join(missing))
    # Longest first, so a short text inside a longer one is never replaced on its own; placeholders first,
    # so a translation is never matched again by a shorter Japanese text (Chinese shares many characters).
    order = sorted(set(p.found), key=len, reverse=True)
    for i, jp in enumerate(order):
        html = html.replace(jp, f'\x00{i}\x00')
    html = re.sub('\x00(\\d+)\x00', lambda m: strings[order[int(m.group(1))]], html)
    html = html.replace('<html lang="ja">', f'<html lang="{lang}">', 1)
    html = re.sub(r'(href|src)="\./(assets/|styles\.|script\.js|motion\.js)', r'\1="../\2', html)
    html = re.sub(r'styles\.[0-9a-f]{12}\.css', css, html)
    # language switcher: show the current language
    html = html.replace('<summary aria-label="Language">日本語</summary>', f'<summary aria-label="Language">{LABELS[lang]}</summary>', 1)
    html = html.replace('<a aria-current="page" lang="ja"', '<a lang="ja"', 1)
    html = html.replace(f'<a lang="{lang}" hreflang="{lang}"', f'<a aria-current="page" lang="{lang}" hreflang="{lang}"', 1)
    if lang in FONTS:
        family, css_name = FONTS[lang]
        html = html.replace('family=Noto+Sans+JP:', f'family={family}:wght@400;500;600;700;800&family=Noto+Sans+JP:', 1)
        html = html.replace('</head>', f'<style>body{{font-family:{css_name},\'Noto Sans JP\',sans-serif}}</style>\n</head>', 1)
    html = html.replace('</footer>', f'<div class="container"><p class="i18n-note">{note}</p></div></footer>', 1)
    left = Texts()
    left.feed(html)
    kana = re.compile(r'[\u3040-\u30ff]')
    for t in left.found:
        for name in KEEP:
            t = t.replace(name, '')
        if (kana if lang == 'zh-Hans' else JAPANESE).search(t):
            sys.exit(f'{lang}: {page}: Japanese left after translating: {t}')
    return html


def build() -> dict:
    css = stylesheet()
    out = {PUBLIC / css: (PUBLIC / 'styles.css').read_bytes()}
    for page in PAGES:
        src = (PUBLIC / page).read_text(encoding='utf-8')
        src = re.sub(r'styles\.[0-9a-f]{12}\.css', css, src)
        src = src.replace('<a lang="ja" hreflang="ja"', '<a aria-current="page" lang="ja" hreflang="ja"', 1) if 'aria-current="page" lang="ja"' not in src else src
        out[PUBLIC / page] = src.encode()
        for file, folder in LANGS.items():
            d = json.loads((Path(__file__).parent / f'{file}.json').read_text(encoding='utf-8'))
            out[PUBLIC / folder / page] = translate(src, d['strings'], page, d['_lang'], d['_note'], css).encode()
    return out


def main():
    out = build()
    stale = [p for p, b in out.items() if not p.exists() or p.read_bytes() != b]
    old_css = [p for p in PUBLIC.glob('styles.*.css') if p not in out]
    if '--check' in sys.argv:
        if stale or old_css:
            sys.exit('The translated pages are not up to date: run python3 web/i18n/build.py\n  '
                     + '\n  '.join(str(p.relative_to(ROOT)) for p in stale + old_css))
        print('up to date')
        return
    for p, b in out.items():
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_bytes(b)
    for p in old_css:
        p.unlink()
    print('\n'.join(str(p.relative_to(ROOT)) for p in stale + old_css) or 'nothing changed')


if __name__ == '__main__':
    main()
