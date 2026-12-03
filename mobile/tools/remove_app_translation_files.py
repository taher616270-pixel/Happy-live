#!/usr/bin/env python3
"""Remove the translation files the app still carries. The app ships no translation file: the server is the only source
(LocaleKeys reads the bundle the device downloaded, nothing from the APK), so every `translations/<code>.json` under
lib/ and assets/ is a second copy nobody reads.

    python tools/remove_app_translation_files.py --server-repo <backend>            # dry run: what would go, what would be lost
    python tools/remove_app_translation_files.py --server-repo <backend> --apply    # do it (needs a clean tree)
    python tools/remove_app_translation_files.py --apply --accept-loss --lost-json lost.json   # without the server comparison

Run it once, at the end of the final merge, on top of every branch: those branches still edit the files, and removing them
earlier only makes conflicts. It is safe to run again (nothing left = nothing to do).

What --apply does, in this order
  0. refuses (exit 2) unless git itself says that the tree has no uncommitted change AND that every file the run deletes or
     edits (the language files, the assets.yaml files, the pubspec.yaml) is committed as it is: an untracked or ignored file is
     in no commit, `git checkout` could not bring it back. When git cannot answer at all (not a repository, git not installed,
     a wrong GIT_DIR) that is a refusal too, never a clean tree. --allow-dirty skips these questions;
  1. deletes every `translations/<code>.json` under lib/ and assets/ (only files of that shape, only inside this checkout, never
     a link, never a folder tree; a `translations` folder that is empty afterwards goes too, one that holds code does not);
  2. removes the `translations/` lines from the assets.yaml files that declare them (the file goes when nothing else is left in it)
     and from the static `flutter: assets:` list of pubspec.yaml: those declarations are where the generated pubspec block comes from;
  3. runs tools/apply_features.py, the generator, which rewrites the generated `features assets` block of pubspec.yaml (and
     every other generated region) from what is declared, then `--check` that nothing is stale;
  4. adds test/architecture/no_app_translation_files_test.dart, the guard that fails when a file or a declaration comes back.
Nothing behind a link or a junction is read, edited or deleted: a folder that is one is not entered, and an assets.yaml, the
pubspec.yaml or the place of the guard test that resolves outside this checkout stops the run (exit 2) before anything is touched.

The Arabic those files hold is dropped. With --server-repo the tool first compares each key with the server's own files
(database/i18n/app/ar.json and Modules/*/Resources/i18n/app/ar.json, read the way tools/i18n_coverage.py reads them) and lists
the keys that have Arabic ONLY in the app files. --apply refuses while that list is not empty, unless --accept-loss.
--accept-loss needs --lost-json FILE: before anything is removed the tool writes there every text the run drops that the server
is not known to have, as [{folder, key, ar}] (with --server-repo: the keys that have Arabic only in the app files, plus every key
of a file of another language, written {folder, key, en}; without it: every key of every file, because what the server has is not
known), prints the path and the count, and refuses (exit 1) when it cannot write it. A file that already exists is never
overwritten (it may hold an earlier run's only copy): it is taken when it holds exactly these texts, refused otherwise.
Without --accept-loss --lost-json is the report of a dry run: the same file.

Exit 0 done / nothing to do / dry run; 1 refused or a check failed; 2 bad use (git cannot vouch for the tree or the files, a link,
a file that is not a language file)."""
import argparse
import json
import os
import re
import subprocess
import sys
import zlib
from pathlib import Path

DEFAULT_ROOT = Path(__file__).resolve().parent.parent
SCAN_TOPS = ('lib', 'assets')
LANGUAGE_FILE = re.compile(r'^[A-Za-z]{2,3}(?:[-_][A-Za-z0-9]{2,8})?\.json$')
TRANSLATIONS_PATH = re.compile(r'(?:^|/)translations(?:/|$)')
ARABIC = re.compile(r'[؀-ۿ]')
GUARD_TEST = 'test/architecture/no_app_translation_files_test.dart'
GIT_PATHS_AT_A_TIME = 100      # paths per `git status`: a command line has a length limit

GUARD_SOURCE = r"""import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The app ships no translation file: every language is the server's own (database/i18n/app and Modules/*/Resources/i18n/app
/// of the backend), and LocaleKeys reads only the bundle the device downloaded. A `translations/<code>.json` beside a feature, or
/// a pubspec / assets.yaml line for one, is a second copy nobody reads at run time that people keep editing.
String _posix(String path) => path.replaceAll('\\', '/');

void main() {
  test('no translations/<code>.json file under lib or assets', () {
    final found = <String>[
      for (final top in const ['lib', 'assets'])
        if (Directory(top).existsSync())
          for (final f in Directory(top).listSync(recursive: true).whereType<File>())
            if (_posix(f.path).contains('/translations/') && f.path.endsWith('.json')) _posix(f.path),
    ];
    expect(found, isEmpty, reason: 'the texts live on the server (Modules/<Module>/Resources/i18n/app/ar.json)');
  });

  test('pubspec.yaml and every assets.yaml declare no translations path', () {
    final declared = <String>[];
    final files = <File>[
      File('pubspec.yaml'),
      for (final f in Directory('lib/src').listSync(recursive: true).whereType<File>())
        if (_posix(f.path).endsWith('/assets.yaml')) f,
    ];
    for (final f in files) {
      var n = 0;
      for (final line in f.readAsLinesSync()) {
        n++;
        if (line.trimLeft().startsWith('-') && RegExp(r'(^|[ /])translations/').hasMatch(line)) {
          declared.add('${_posix(f.path)}:$n $line');
        }
      }
    }
    expect(declared, isEmpty);
  });
}
"""


def posix(path):
    return str(path).replace(os.sep, '/')


def is_link(path):
    return os.path.islink(path) or getattr(os.path, 'isjunction', lambda p: False)(path)


def inside(root, path):
    try:
        Path(os.path.realpath(path)).relative_to(Path(os.path.realpath(root)))
    except ValueError:
        return False
    return True


def plain_file_inside(root, path):
    """[path] is a file of this checkout itself: not a link, and every folder on its way is inside too."""
    return not is_link(path) and inside(root, path)


# --------------------------------------------------------------------------- find

def walk_real(base):
    """os.walk(base) as (folder, file names) that never goes into a link or a junction (os.walk goes into a junction)."""
    for dirpath, dirnames, filenames in os.walk(base):
        dirnames[:] = [d for d in dirnames if not is_link(os.path.join(dirpath, d))]
        yield dirpath, filenames


def find_translation_files(root):
    """([files to delete], [paths found in a translations folder that this tool will not delete])."""
    files, odd = [], []
    for top in SCAN_TOPS:
        base = root / top
        if not base.is_dir():
            continue
        for dirpath, filenames in walk_real(base):
            if os.path.basename(dirpath) != 'translations':
                continue
            for name in sorted(filenames):
                p = Path(dirpath) / name
                if not name.endswith('.json'):
                    continue  # code (locale_keys.dart) and any other file stays
                if LANGUAGE_FILE.match(name) and not is_link(p) and inside(root, p):
                    files.append(p)
                else:
                    odd.append(p)
    return sorted(files), sorted(odd)


def find_assets_yaml(root):
    """([the assets.yaml files under lib/src that are plain files of this checkout], [the ones that are a link or lead outside it]).
    A folder that is a link is not entered, as for the language files: what lies behind it is not ours."""
    files, odd = [], []
    base = root / 'lib' / 'src'
    if base.is_dir():
        for dirpath, filenames in walk_real(base):
            if 'assets.yaml' in filenames:
                p = Path(dirpath) / 'assets.yaml'
                (files if plain_file_inside(root, p) else odd).append(p)
    return sorted(files), sorted(odd)


def owner_folder(root, path):
    """lib/src/features/room/translations/ar.json -> features/room."""
    rel = posix(path.relative_to(root))
    m = re.match(r'lib/src/(.+)/translations/[^/]+$', rel)
    return m.group(1) if m else rel


# --------------------------------------------------------------------------- what is lost

def read_language_files(files):
    """({file: its keys and texts}, [the files that are not UTF-8 JSON holding an object])."""
    contents, unreadable = {}, []
    for p in files:
        try:
            data = json.loads(p.read_text(encoding='utf-8'))
        except (OSError, ValueError):
            data = None
        if isinstance(data, dict):
            contents[p] = data
        else:
            unreadable.append(p)
    return contents, unreadable


def lost_records(root, files, contents, lost):
    """Everything --apply drops that is not known to be on the server: [{folder, key, ar}]. [lost] is lost_keys()'s list, None when the
    server was not compared; then it is every key of every file, since what the server has is not known. A text of another language
    than Arabic is not compared either (the server repo keeps Arabic only): it is kept under its language code, {folder, key, en}."""
    out = list(lost or [])
    for p in files:
        if lost is not None and p.stem == 'ar':
            continue
        folder = owner_folder(root, p)
        out.extend({'folder': folder, 'key': key, p.stem: value} for key, value in contents[p].items())
    return out


def write_lost(path, records):
    """Keep [records] in the file [path]: None when they are there, else why not. A file that exists is never overwritten: it is taken
    when it holds exactly these records (the same run again) and refused otherwise, for it may be the only copy of an earlier run's."""
    target = Path(path)
    try:
        if target.exists():
            try:
                held = json.loads(target.read_text(encoding='utf-8'))
            except ValueError:
                return '%s exists and is not a list of texts; name a new file' % path
            return None if held == records else '%s exists and holds other texts; name a new file' % path
        target.write_text(json.dumps(records, ensure_ascii=False, indent=1), encoding='utf-8', newline='\n')
    except OSError as e:
        return str(e)
    return None


# --------------------------------------------------------------------------- the server comparison

def lost_keys(root, server, files, contents):
    """[{folder, key, ar, referenced}]: Arabic in an app file for a key the server has no Arabic for."""
    sys.path.insert(0, str(root / 'tools'))
    import i18n_coverage as ic
    import ui_kit_guard as kit

    ctx = ic.Ctx(server)
    by_key = {}
    for (cls, member), keys in ctx.members.items():
        for k in keys:
            by_key.setdefault(k, set()).add((cls, member))
    code = '\n'.join(ctx.read(p) for p in kit.dart_files(root / 'lib'))

    def referenced(key):
        for cls, member in by_key.get(key, ()):
            if re.search(r'\b%s\s*\.\s*%s\b' % (re.escape(cls), re.escape(member)), code):
                return True
        quoted = re.escape(key)  # a literal key looked up in place: 'Key'.tr() or TextWidget('Key')
        return bool(re.search(r"""(['"])%s\1\s*\.\s*tr\s*\(|TextWidget\s*\(\s*(['"])%s\2""" % (quoted, quoted), code))

    out, other_languages = [], 0
    for p in files:
        if p.stem != 'ar':
            other_languages += 1
            continue
        folder = owner_folder(root, p)
        for key, value in contents[p].items():
            if not isinstance(value, str) or ctx.arabic_ok(key):
                continue
            if ARABIC.search(value) or ctx.only_kept(value):
                out.append({'folder': folder, 'key': key, 'ar': value, 'referenced': referenced(key)})
    return out, other_languages


# --------------------------------------------------------------------------- assets.yaml and pubspec

def declared_path(line):
    """The path an assets.yaml item line declares, or None when the line is not an item."""
    m = re.match(r'^\s+-\s+(.*)$', line.split('  #')[0].rstrip())
    if not m:
        return None
    item = m.group(1).strip()
    d = re.match(r'^\{\s*path:\s*([^,]+?)\s*,', item)
    return (d.group(1) if d else item).strip().strip('\'"')


def strip_assets_yaml(text):
    """(new text or None when nothing is left, [removed paths]). Keeps the file's line endings."""
    eol = '\r\n' if '\r\n' in text else '\n'
    lines = text.replace('\r\n', '\n').split('\n')
    kept, removed, section, in_fonts = [], [], None, False
    for line in lines:
        if re.match(r'^fonts:\s*\|\s*$', line):
            in_fonts, section = True, 'fonts'
            kept.append(line)
            continue
        if in_fonts and (line.startswith('  ') or not line.strip()):
            kept.append(line)
            continue
        in_fonts = False
        top = re.match(r'^(\w+):\s*$', line)
        if top:
            section = top.group(1)
        if section in ('assets', 'dynamic'):
            path = declared_path(line)
            if path is not None and TRANSLATIONS_PATH.search(path):
                removed.append(path)
                continue
        kept.append(line)
    if not removed:
        return text, []
    # an `assets:` / `dynamic:` header left with no item under it goes; the file goes when it declares nothing at all
    final, i = [], 0
    while i < len(kept):
        line = kept[i]
        head = re.match(r'^(assets|dynamic):\s*$', line)
        if head:
            j = i + 1
            while j < len(kept) and (kept[j].startswith('  ') or not kept[j].strip()):
                j += 1
            if not any(declared_path(x) is not None for x in kept[i + 1:j]):
                i = j
                continue
        final.append(line)
        i += 1
    declares = any(re.match(r'^(assets|dynamic|fonts):', l) for l in final)
    if not declares:
        return None, removed
    while final and not final[-1].strip():
        final.pop()
    return eol.join(final) + eol, removed


def strip_pubspec_static(text):
    """The static `flutter: assets:` list outside the generated blocks: drop the translations lines."""
    eol = '\r\n' if '\r\n' in text else '\n'
    lines = text.replace('\r\n', '\n').split('\n')
    out, removed, in_assets, in_gen = [], [], False, False
    for line in lines:
        if line.startswith('flutter:'):
            in_assets = False
        if re.match(r'^  assets:\s*$', line):
            in_assets = True
        elif in_assets and re.match(r'^  \S', line):
            in_assets = False
        if '# >>> features assets' in line:
            in_gen = True
        if '# <<< features assets' in line:
            in_gen = False
        if in_assets and not in_gen and re.match(r'^    -\s+', line) and TRANSLATIONS_PATH.search(line):
            removed.append(line.strip())
            continue
        out.append(line)
    return (eol.join(out), removed) if removed else (text, [])


# --------------------------------------------------------------------------- work

def git_status(root, *args):
    """(the lines of `git status --porcelain <args>`, None), or (None, why) when git does not answer."""
    cmd = ['git', '-C', str(root), 'status', '--porcelain', *args]
    try:
        r = subprocess.run(cmd, capture_output=True, text=True, encoding='utf-8', errors='replace', timeout=120)
    except (OSError, subprocess.SubprocessError) as e:
        return None, 'git could not be run: %s' % e
    if r.returncode != 0:
        return None, 'git status failed with exit %d: %s' % (r.returncode, ' '.join((r.stderr or r.stdout).split())[:300])
    return r.stdout.splitlines(), None


def git_dirty(root):
    """Why the tree cannot be changed: '' when git says nothing in it is uncommitted, else the reason (changes, or git did not answer:
    a tree whose state is not known is not a clean tree)."""
    lines, why = git_status(root, '--untracked-files=no')
    if why:
        return 'git cannot say whether the tree is clean (%s); make it answer, or pass --allow-dirty' % why
    if lines:
        return 'the git tree has uncommitted changes (commit them, or --allow-dirty):\n' + '\n'.join(lines)[:800]
    return ''


def git_uncommitted(root, paths):
    """Why removing or editing [paths] could not be undone: '' when git holds every one of them as it is in the last commit, else
    the reason. An untracked or ignored file is in no commit (`git checkout` cannot bring it back), a modified one is not as committed."""
    names = [posix(p.relative_to(root)) for p in paths]
    stray = []
    for i in range(0, len(names), GIT_PATHS_AT_A_TIME):
        lines, why = git_status(root, '--untracked-files=all', '--ignored', '--', *names[i:i + GIT_PATHS_AT_A_TIME])
        if why:
            return 'git cannot say whether these files are committed (%s); make it answer, or pass --allow-dirty' % why
        stray += lines
    if stray:
        return ('these files are not in the last commit as they are, so removing or editing them could not be undone '
                '(commit them, or --allow-dirty):\n' + '\n'.join(stray)[:800])
    return ''


def estimate(files):
    raw = sum(p.stat().st_size for p in files)
    deflated = sum(len(zlib.compress(p.read_bytes(), 6)) for p in files)
    return raw, deflated


def run_generator(root, args):
    r = subprocess.run([sys.executable, str(root / 'tools' / 'apply_features.py')] + args, cwd=root,
                       capture_output=True, text=True, encoding='utf-8', errors='replace', timeout=600)
    return r.returncode, (r.stdout + r.stderr).strip()


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    ap.add_argument('--root', default=str(DEFAULT_ROOT), help='the app checkout (default: this one)')
    ap.add_argument('--server-repo', default=os.environ.get('I18N_SERVER_REPO'),
                    help='the backend checkout (or env I18N_SERVER_REPO): compare each key with the server before dropping it')
    ap.add_argument('--apply', action='store_true', help='make the change (default: only say what would happen)')
    ap.add_argument('--accept-loss', action='store_true',
                    help='go on although some key has Arabic only in the app files (needs --lost-json: the texts are kept there first)')
    ap.add_argument('--lost-json', metavar='FILE',
                    help='write the texts --apply drops that the server is not known to have, [{folder, key, ar}], before anything is removed '
                         '(a file that exists is not overwritten)')
    ap.add_argument('--allow-dirty', action='store_true',
                    help='do not ask git whether the tree is clean and the files committed (it can then not be undone)')
    ap.add_argument('--no-generate', action='store_true', help='do not run tools/apply_features.py (tests)')
    a = ap.parse_args(argv)
    root = Path(a.root).resolve()
    sys.stdout.reconfigure(encoding='utf-8')

    files, odd = find_translation_files(root)
    if odd:
        print('remove_app_translation_files: in a translations folder, but not a language file; decide these by hand:')
        for p in odd:
            print('  ' + posix(p.relative_to(root)))
        return 2

    yaml_files, yaml_odd = find_assets_yaml(root)
    pubspec = root / 'pubspec.yaml'
    if os.path.lexists(pubspec) and not plain_file_inside(root, pubspec):
        yaml_odd.append(pubspec)
    if yaml_odd:
        print('remove_app_translation_files: an assets.yaml or the pubspec.yaml is a link or lies outside this checkout; decide these by hand:')
        for p in yaml_odd:
            print('  ' + posix(p.relative_to(root)))
        return 2

    contents, unreadable = read_language_files(files)
    if unreadable:
        print('remove_app_translation_files: not a JSON object of texts, so what it holds cannot be kept; decide these by hand:')
        for p in unreadable:
            print('  ' + posix(p.relative_to(root)))
        return 2

    yaml_edits = []  # (path, new text or None, removed)
    for p in yaml_files:
        text = p.read_bytes().decode('utf-8')
        new, removed = strip_assets_yaml(text)
        if removed:
            yaml_edits.append((p, new, removed))
    pub_new, pub_removed = (None, [])
    if pubspec.is_file():
        old = pubspec.read_bytes().decode('utf-8')
        pub_new, pub_removed = strip_pubspec_static(old)

    raw, deflated = estimate(files)
    langs = sorted({p.stem for p in files})
    print('translation files: %d (%s), %d bytes, about %d bytes deflated in the APK' % (len(files), ', '.join(langs) or '-', raw, deflated))
    print('assets.yaml: %d declare them (%d left empty and go); pubspec.yaml static list: %d line(s)' % (
        len(yaml_edits), sum(1 for _, n, _ in yaml_edits if n is None), len(pub_removed)))

    lost, other_languages = None, 0
    if a.server_repo:
        lost, other_languages = lost_keys(root, a.server_repo, files, contents)
        folders = {}
        for x in lost:
            folders.setdefault(x['folder'], []).append(x)
        print('keys with Arabic ONLY in the app files (the server has none): %d in %d folder(s), %d referenced by code' % (
            len(lost), len(folders), sum(1 for x in lost if x['referenced'])))
        for folder in sorted(folders, key=lambda f: -len(folders[f])):
            print('  %-34s %3d (%d referenced)' % (folder, len(folders[folder]), sum(1 for x in folders[folder] if x['referenced'])))
        if other_languages:
            print('  not compared: %d file(s) of a language other than ar (the server repo keeps Arabic only)' % other_languages)
    else:
        print('no --server-repo: the keys that have Arabic only here are not listed')

    nothing = not files and not yaml_edits and not pub_removed and (root / GUARD_TEST).exists()
    if nothing:
        print('nothing to do: the app carries no translation file')
        return 0

    # the texts the run drops are written down before anything is touched (a dry run writes the same file)
    recorded = False
    if a.lost_json:
        records = lost_records(root, files, contents, lost)
        problem = write_lost(a.lost_json, records)
        if problem:
            print('refused: the texts that would be lost could not be kept in %s: %s' % (a.lost_json, problem))
            return 1
        recorded = True
        print('  written: %s (%d text(s) that --apply drops)' % (a.lost_json, len(records)))
    if not a.apply:
        print('dry run: nothing changed (add --apply)')
        return 0

    if lost is None and not a.accept_loss:
        print('refused: give --server-repo to compare the keys first, or --accept-loss to drop the Arabic unchecked')
        return 1
    if lost and not a.accept_loss:
        print('refused: %d key(s) would lose their only Arabic text; move them to the server first or pass --accept-loss' % len(lost))
        return 1
    if a.accept_loss and not recorded:
        print('refused: --accept-loss drops texts nobody can get back; name a file for them first: --lost-json FILE')
        return 1
    # every file the run deletes, edits or adds is checked before the first one is touched: the scan above is one step, this is another
    touched = files + [p for p, _, _ in yaml_edits] + ([pubspec] if pub_removed else [])
    for p in touched:
        if is_link(p) or not inside(root, p):
            print('refused: %s is not a plain file inside this checkout' % p)
            return 2
    guard = root / GUARD_TEST
    if not inside(root, guard):
        print('refused: %s would be written outside this checkout (a link on its way)' % GUARD_TEST)
        return 2
    if not a.allow_dirty:
        dirty = git_dirty(root)
        if dirty:
            print('refused: ' + dirty)
            return 2
        stray = git_uncommitted(root, touched)
        if stray:
            print('refused: ' + stray)
            return 2

    for p in files:
        os.remove(p)
        folder = p.parent
        if not any(folder.iterdir()):
            os.rmdir(folder)
    for p, new, removed in yaml_edits:
        if new is None:
            os.remove(p)
        else:
            p.write_bytes(new.encode('utf-8'))
    if pub_removed:
        pubspec.write_bytes(pub_new.encode('utf-8'))
    if not guard.exists():
        guard.parent.mkdir(parents=True, exist_ok=True)
        guard.write_bytes(GUARD_SOURCE.encode('utf-8'))

    if not a.no_generate:
        code, out = run_generator(root, [])
        print('generator: ' + (out.splitlines()[-1] if out else 'ok'))
        if code != 0:
            print('generator failed:\n' + out)
            print('undo with: git checkout -- . (and delete %s)' % GUARD_TEST)
            return 1
        code, out = run_generator(root, ['--check'])
        if code != 0:
            print('generator --check still sees something stale:\n' + out)
            return 1

    left, _ = find_translation_files(root)
    still = [p for p in [pubspec] + find_assets_yaml(root)[0]
             if p.is_file() and any(TRANSLATIONS_PATH.search(l) and l.lstrip().startswith('-')
                                    for l in p.read_text(encoding='utf-8').splitlines())]
    if left or still:
        print('left behind: ' + ', '.join(posix(p.relative_to(root)) for p in left + still))
        return 1
    print('done: %d file(s) removed, %d assets.yaml edited, pubspec.yaml regenerated' % (len(files), len(yaml_edits)))
    return 0


if __name__ == '__main__':
    sys.exit(main())
