#!/usr/bin/env python3
"""Export the keys the app looks up, for the backend.

    python tools/export_i18n_keys.py <out_dir>

Writes `keys.json` in <out_dir>, the file `php artisan i18n:import-app-assets <out_dir>` reads:
  keys.json     {"version": 1, "source": "app", "keys": [...]}: the English
                keys the code looks up, sorted, unique. The key is the English text
                itself, so there is no en.json.

A key is looked up in every form lib writes it in, the forms tools/i18n_coverage.py asks
Arabic for (tools/i18n_key_reads.py): a member of StringManager or of a `<Name>Strings`
class of a feature or component that is translated where it is written, in a branch of a
ternary or `??` that is translated, through a variable, getter, widget parameter, list,
map, record or enum field that is translated, or handed to a text argument; and a literal
that is translated where it is written. What that reading cannot follow is not a key: a
member that no translator receives, a text built at run time
(`python tools/i18n_coverage.py --server-repo <backend> --unproven` lists them).

The app ships no translation file: every language is the server's own
(database/i18n/app/<code>.json and Modules/*/Resources/i18n/app/<code>.json of the
backend), so nothing here reads or writes a language file. To see which of these keys
have no Arabic there, run tools/i18n_coverage.py --server-repo <backend>.

Keys are read the way the translator looks them up: adjacent literals join, a theme
ternary yields both wordings, escapes are decoded, and the brand stays the `{appName}`
token (LocaleKeys swaps it at runtime). Nothing else is normalised: the backend
normalises once, on import.

Exit 1 with nothing written when <out_dir> already holds other .json files (the importer
would read them as languages).
"""
import collections
import json
import os
import re
import sys
from pathlib import Path

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from i18n_key_reads import BRAND_TOKEN, ESCAPES, UNICODE_ESCAPE, KeyReads, blank_comments, brand_tokens, text_like  # noqa: E402

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
STRING_MANAGER = os.path.join(ROOT, 'lib', 'src', 'core', 'constants', 'string_manager.dart')
LIB = os.path.join(ROOT, 'lib')

_CONST_DECL = re.compile(r'static\s+const\s+(?:String\s+)?(\w+)\s*=\s*(.*?);', re.S)
_GETTER_DECL = re.compile(r'static\s+String\s+get\s+(\w+)\s*=>\s*(.*?);', re.S)
_STRINGS_CLASS = re.compile(r'class\s+(\w+Strings)\s*\{')
STRINGS_CLASS_HEAD = re.compile(r'\bclass\s+(\w+Strings|StringManager)\b[^{]*\{')
ALIAS = re.compile(r'static\s+const\s+(?:String\s+)?(\w+)\s*=\s*(\w+)\s*\.\s*(\w+)\s*;')

Declared = collections.namedtuple('Declared', 'members spans aliases')


def literal_runs(raw):
    """The quoted literals in [raw], unescaped; literals separated only by
    whitespace are one run (Dart's adjacent-string concatenation)."""
    runs, out = [], []
    last_end, i = -1, 0
    while i < len(raw):
        quote = raw[i]
        if quote not in ("'", '"'):
            i += 1
            continue
        if last_end >= 0 and raw[last_end:i].strip():
            runs.append(''.join(out))
            out = []
        i += 1
        while i < len(raw) and raw[i] != quote:
            if raw[i] == '\\' and i + 1 < len(raw):
                nxt = raw[i + 1]
                if nxt == 'u':
                    m = UNICODE_ESCAPE.match(raw, i)
                    if m:
                        out.append(chr(int(m.group(1), 16)))
                        i = m.end()
                        continue
                out.append(ESCAPES.get(nxt, nxt))
                i += 2
                continue
            out.append(raw[i])
            i += 1
        i += 1
        last_end = i
    if last_end >= 0:
        runs.append(''.join(out))
    return runs


def string_manager_members(source):
    """Member name -> every lookup key it can produce."""
    out = {}
    for m in _CONST_DECL.finditer(source):
        raw = m.group(2)
        if "'" not in raw and '"' not in raw:
            continue
        if 'String.fromEnvironment' in raw:
            out[m.group(1)] = [BRAND_TOKEN]
            continue
        if raw.lstrip().startswith('{'):
            continue
        out[m.group(1)] = [brand_tokens(''.join(literal_runs(raw)))]
    for m in _GETTER_DECL.finditer(source):
        runs = [brand_tokens(r) for r in literal_runs(m.group(2))]
        if runs:
            out[m.group(1)] = runs
    return out


def strings_spans(text):
    """The (start, end) of every `<Name>Strings` / StringManager class in [text]. Its braces are counted as they are written, so a
    brace in a comment would move the end: pass the text through blank_comments() first."""
    spans = []
    for m in STRINGS_CLASS_HEAD.finditer(text):
        depth, i = 1, m.end()
        while i < len(text) and depth:
            depth += {'{': 1, '}': -1}.get(text[i], 0)
            i += 1
        spans.append((m.start(), i))
    return spans


def declared_members(sources):
    """What the `<Name>Strings` classes and StringManager in [sources] (path -> source text) declare: Declared(members, spans, aliases).
    members {(class, member): [keys]}; spans {path: [(start, end)]} of those classes; aliases {path: [(start, end)]} of the
    declarations that make a member another member's key (`static const x = Other.y;`).
    A declaration inside a comment is none: the declarations are read from the text with its comments blanked (the same length, so
    the spans are offsets in the source as it is written)."""
    members, spans, targets, aliases = {}, {}, {}, {}
    for path, source in sources.items():
        is_manager = Path(path).name == 'string_manager.dart'
        # only a file that can declare something is worth the pass (about 150 of the 2100 files of lib)
        text = blank_comments(source) if is_manager or 'Strings' in source or 'StringManager' in source else source
        if is_manager:
            for member, keys in string_manager_members(text).items():
                members[('StringManager', member)] = keys
        parts = _STRINGS_CLASS.split(text)
        for cls, body in zip(parts[1::2], parts[2::2]):
            for member, keys in string_manager_members(body).items():
                members[(cls, member)] = keys
        spans[path] = strings_spans(text)
        for a, b in spans[path]:
            owner = STRINGS_CLASS_HEAD.match(text, a).group(1)
            for m in ALIAS.finditer(text, a, b):
                targets[(owner, m.group(1))] = (m.group(2), m.group(3))
                aliases.setdefault(path, []).append((m.start(), m.end()))
    for _ in range(len(targets)):
        for me, target in targets.items():
            if me not in members and target in members:
                members[me] = members[target]
    return Declared(members, spans, aliases)


def lib_files(lib_dir=LIB):
    """The .dart files under [lib_dir] that people write (not the generated .g.dart / .freezed.dart), in path order."""
    return sorted(p for p in Path(lib_dir).rglob('*.dart') if not p.name.endswith(('.g.dart', '.freezed.dart')))


def export(out_dir, lib_dir=LIB):
    """Write keys.json into [out_dir]; returns the number of keys."""
    sources = {}
    for p in lib_files(lib_dir):   # as i18n_coverage reads them
        sources[p] = p.read_text(encoding='utf-8', errors='replace')
    declared = declared_members(sources)
    reader = KeyReads(declared.members, sources, texty=text_like, skip=declared.spans, ignore=declared.aliases)
    keys = sorted({read.key for path in sources for read in reader.of(path).reads})
    if os.path.isdir(out_dir):
        stale = sorted(n for n in os.listdir(out_dir) if n.endswith('.json') and n != 'keys.json')
        if stale:
            raise ValueError('%s holds %s; the importer would read them as languages. '
                             'Use an empty folder.' % (out_dir, stale))
    os.makedirs(out_dir, exist_ok=True)
    _write(os.path.join(out_dir, 'keys.json'), {'version': 1, 'source': 'app', 'keys': keys})
    return len(keys)


def _write(path, obj):
    tmp = path + '.tmp'
    with open(tmp, 'w', encoding='utf-8', newline='\n') as f:
        json.dump(obj, f, ensure_ascii=False, indent=2)
        f.write('\n')
    os.replace(tmp, path)


def main(argv):
    if len(argv) == 2 and argv[1] in ('-h', '--help'):
        print(__doc__.strip())
        return 0
    if len(argv) != 2:
        print(__doc__.strip(), file=sys.stderr)
        return 2
    try:
        key_count = export(argv[1])
    except ValueError as e:
        print('export_i18n_keys: %s' % e, file=sys.stderr)
        return 1
    print('keys.json  %d keys' % key_count)
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
