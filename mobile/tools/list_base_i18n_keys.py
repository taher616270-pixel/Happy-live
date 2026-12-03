#!/usr/bin/env python3
"""List the translation keys the base's own code uses.

    python tools/list_base_i18n_keys.py [out.json]

The base is `base:` in tools/features.yaml. A key is the English source text (the app has no
translation file; the server holds every language). Collected from the base folders only:
  - every `StringManager.<member>` the code mentions (a member can reach `tr()` through a
    widget parameter, so a mention counts, not only `.tr(`),
  - every `<Name>Strings.<member>` of a strings class declared inside the base folders,
  - every literal handed to `TextWidget('...')` (it translates by itself) or `'...'.tr(`.
`{appName}` stays the token the loader swaps for the brand. Prints
{"version": 1, "source": "app-base", "keys": [...]} (sorted, unique) to out.json or stdout.
"""
import json
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, os.path.join(ROOT, 'tools'))
import export_i18n_keys as ex  # noqa: E402

_SM_REF = re.compile(r'StringManager\s*\.\s*(\w+)')
_TEXTW = re.compile(r'''TextWidget\(\s*((?:'(?:[^'\\n]|\.)*'|"(?:[^"\\n]|\.)*")(?:\s*(?:'(?:[^'\\n]|\.)*'|"(?:[^"\\n]|\.)*"))*)''')
_LIT_DOT_TR = re.compile(r'''((?:'(?:[^'\\n]|\.)*'|"(?:[^"\\n]|\.)*")(?:\s*(?:'(?:[^'\\n]|\.)*'|"(?:[^"\\n]|\.)*"))*)\s*\.tr\(''')


def base_dirs():
    with open(os.path.join(ROOT, 'tools', 'features.yaml'), encoding='utf-8') as f:
        text = f.read()
    m = re.search(r'^base:\s*\[(.*?)\]', text, re.M)
    return [os.path.join(ROOT, 'lib', 'src', d.strip()) for d in m.group(1).split(',')]


def dart_files(dirs):
    for d in dirs:
        if os.path.isfile(d):
            yield d
            continue
        for root, _, files in os.walk(d):
            for name in files:
                if name.endswith('.dart'):
                    yield os.path.join(root, name)


def keys():
    with open(ex.STRING_MANAGER, encoding='utf-8') as f:
        members = ex.string_manager_members(f.read())
    out, owned = set(), {}
    sources = []
    for path in dart_files(base_dirs()):
        with open(path, encoding='utf-8') as f:
            src = '\n'.join(l for l in f.read().split('\n') if not l.lstrip().startswith('//'))
        sources.append(src)
        parts = re.split(r'class\s+(\w+Strings)\s*\{', src)
        for cls, body in zip(parts[1::2], parts[2::2]):
            for member, ks in ex.string_manager_members(body).items():
                owned[(cls, member)] = ks
    for src in sources:
        for name in _SM_REF.findall(src):
            out.update(members.get(name, []))
        for cls, member in re.findall(r'\b(\w+Strings)\s*\.\s*(\w+)', src):
            out.update(owned.get((cls, member), []))
        for rx in (_TEXTW, _LIT_DOT_TR):
            for m in rx.finditer(src):
                v = ex.brand_tokens(''.join(ex.literal_runs(m.group(1))))
                if '$' not in v and re.search(r'[A-Za-z]{2}', v):
                    out.add(v)
    return sorted(out)


def main():
    doc = json.dumps({'version': 1, 'source': 'app-base', 'keys': keys()},
                     ensure_ascii=False, indent=2)
    if len(sys.argv) > 1:
        with open(sys.argv[1], 'w', encoding='utf-8') as f:
            f.write(doc + '\n')
    else:
        sys.stdout.write(doc + '\n')


if __name__ == '__main__':
    main()
