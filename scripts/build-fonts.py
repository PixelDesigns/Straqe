"""
Cuts the Straqe variable fonts into parts by script: a page loads only what its
text needs (a Hungarian page one file of a family, not the whole font).

Needs fonttools and brotli (pip install fonttools brotli), only on the machine
of the one who updates the fonts: nothing of it runs on a site.

    python scripts/build-fonts.py <folder of the font sources> public/assets/fonts resources/builder/fonts.json public/assets/fonts/straqe.css

Writes the woff2 parts, the catalogue the design compilers read (PHP and
TypeScript), and the stylesheet of the admin (linked from app.blade.php). A new version of a font
gets a new number in FAMILIES, so its files get new names (they are cached
for a year).
"""
import json, os, sys
from fontTools import subset
from fontTools.ttLib import TTFont

SRC = sys.argv[1]; OUT = sys.argv[2]; CATALOGUE = sys.argv[3]; ADMIN_CSS = sys.argv[4]
# In the order of the CSS: where two parts share a character, the later one is used.
RANGES = [
    ('symbols', 'U+0300-036F,U+1DC0-1DFF,U+2070-209F,U+2100-21FF,U+2200-22FF,U+2300-23FF,U+2460-24FF,U+25A0-27BF,U+2900-2BFF,U+FB00-FB06,U+1F100-1F1FF,U+1F800-1F8FF'),
    ('cyrillic', 'U+0301,U+0400-052F,U+1C80-1C8A,U+20B4,U+2116,U+2DE0-2DFF,U+A640-A69F,U+FE2E-FE2F'),
    ('greek', 'U+0370-0377,U+037A-037F,U+0384-038A,U+038C,U+038E-03A1,U+03A3-03FF,U+1F00-1FFF'),
    ('vietnamese', 'U+0102-0103,U+0110-0111,U+0128-0129,U+0168-0169,U+01A0-01A1,U+01AF-01B0,U+0300-0301,U+0303-0304,U+0308-0309,U+0323,U+0329,U+1EA0-1EF9,U+20AB'),
    ('latin-ext', 'U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF'),
    # With the Hungarian ő and ű, so a Hungarian page needs this one file.
    ('latin', 'U+0000-00FF,U+0131,U+0150-0153,U+0170-0171,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD'),
]
FAMILIES = [
    ('straqe-sans', 'Straqe Sans', '0301', 'Straqe-Sans/variable/StraqeSans-Variable.ttf', 'Straqe-Sans/variable/StraqeSans-Italic-Variable.ttf'),
    ('straqe-text', 'Straqe Text', '0101', 'Straqe-Text/variable/StraqeText-Variable.ttf', 'Straqe-Text/variable/StraqeText-Italic-Variable.ttf'),
]

def points(ranges):
    found = set()
    for part in ranges.split(','):
        ends = part[2:].split('-'); found |= set(range(int(ends[0], 16), int(ends[-1], 16) + 1))
    return found

os.makedirs(OUT, exist_ok=True)
catalogue = {}; total = 0
for key, family, version, upright, italic in FAMILIES:
    faces = []
    for style, source in (('normal', upright), ('italic', italic)):
        have = set(TTFont(os.path.join(SRC, source)).getBestCmap().keys())
        for name, ranges in RANGES:
            wanted = sorted(points(ranges) & have)
            if not wanted:
                continue
            file = f"{key}-{version}-{'italic-' if style == 'italic' else ''}{name}.woff2"
            options = subset.Options()
            options.flavor = 'woff2'; options.layout_features = subset.Options().layout_features + ['tnum', 'case', 'zero']; options.name_IDs = [0, 1, 2, 3, 4, 5, 6, 13, 14, 16, 17, 25]
            options.notdef_outline = True; options.glyph_names = False; options.symbol_cmap = False; options.legacy_cmap = False; options.hinting = False
            font = subset.load_font(os.path.join(SRC, source), options)
            cutter = subset.Subsetter(options); cutter.populate(unicodes=wanted); cutter.subset(font)
            subset.save_font(font, os.path.join(OUT, file), options)
            size = os.path.getsize(os.path.join(OUT, file)); total += size
            faces.append({'style': style, 'file': file, 'range': ranges})
            print(f'{file}: {len(wanted)} characters, {size // 1024} KB')
    catalogue[key] = {'family': family, 'fallback': 'system-ui, sans-serif', 'weight': '100 900', 'faces': faces}
with open(CATALOGUE, 'w') as handle:
    json.dump(catalogue, handle, indent=4); handle.write('\n')
with open(ADMIN_CSS, 'w') as handle:
    handle.write('/* Written by scripts/build-fonts.py from resources/builder/fonts.json: do not edit by hand. */\n')
    for font in catalogue.values():
        for face in font['faces']:
            handle.write(f"@font-face {{\n    font-family: '{font['family']}';\n    src: url('{face['file']}') format('woff2');\n    font-weight: {font['weight']};\n    font-style: {face['style']};\n    font-display: swap;\n    unicode-range: {face['range'].replace(',', ', ')};\n}}\n")
print('total', total // 1024, 'KB')
