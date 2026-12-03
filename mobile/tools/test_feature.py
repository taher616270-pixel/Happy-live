#!/usr/bin/env python3
"""Run many *_test.dart files as ONE flutter test compile.

Usage:
  python tools/test_feature.py test/features/chats [more folders or files...]
      [--isolate name_test.dart ...] [--no-recheck] [-- <extra flutter test args>]

Why: on Windows almost all of a feature's test time is the per-file compile
(14-87 s each) while the tests themselves take ~0-2 s. This tool writes a
temporary entry file (under .dart_tool/, never in git) that imports every test
file with a prefix and calls its main() inside group('<file name>'), then runs
it with a single `flutter test`.

Isolation (run alone, name printed): files given with --isolate, files that
contain the marker `// test_feature: isolate`, files whose main takes
arguments or is async. Files with a library-level @Skip are skipped and listed.

If the batched run has failures, each failing file is re-run alone. A file that
passes alone but fails batched is reported as "BATCH-ONLY FAILURE" with the
first error line (shared singletons / Places / GetIt state), so the owner can
fix it or mark it with the isolate marker.

Extra args after `--` go to `flutter test` (e.g. --dart-define=KEY=value).
Exit code: 0 all passed, 1 any real failure.
"""
import argparse
import json
import os
import re
import shutil
import subprocess
import sys

ROOT = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..'))
OUT_DIR = os.path.join(ROOT, '.dart_tool', 'test_feature')
MARKER = re.compile(r'//\s*test_feature:\s*isolate')
SKIP_ANN = re.compile(r'^\s*@Skip\b', re.M)
MAIN_OK = re.compile(r'^(?:void|Future<void>)?\s*main\s*\(\s*\)\s*\{', re.M)
MAIN_ASYNC = re.compile(r'\bmain\s*\(\s*[^)]*\)\s*async')


def read(p):
    with open(p, encoding='utf-8', newline='') as f:
        return f.read()


def collect(paths):
    files = []
    for p in paths:
        ap = os.path.abspath(p)
        if os.path.isfile(ap):
            files.append(ap)
        else:
            for d, _, fs in os.walk(ap):
                for n in fs:
                    if n.endswith('_test.dart'):
                        files.append(os.path.join(d, n))
    return sorted(set(files))


def rel(p):
    return os.path.relpath(p, ROOT).replace('\\', '/')


def flutter_cmd():
    return shutil.which('flutter') or shutil.which('flutter.bat') or 'flutter'


def run_json(target, extra):
    """Run flutter test on one target with the json reporter. Returns
    (results, errors, success). results: name -> status."""
    cmd = [flutter_cmd(), 'test', '--reporter', 'json', target] + extra
    p = subprocess.Popen(cmd, cwd=ROOT, stdout=subprocess.PIPE,
                         stderr=subprocess.STDOUT, text=True,
                         encoding='utf-8', errors='replace')
    names, results, errors, groups = {}, {}, {}, {}
    success = None
    other = []
    for line in p.stdout:
        line = line.strip()
        if not line.startswith('{'):
            other.append(line)
            continue
        try:
            e = json.loads(line)
        except ValueError:
            other.append(line)
            continue
        t = e.get('type')
        if t == 'group':
            g = e['group']
            groups[g['id']] = g.get('name') or ''
        elif t == 'testStart':
            tt = e['test']
            names[tt['id']] = tt['name']
        elif t == 'testDone':
            if e.get('hidden'):
                continue
            n = names.get(e['testID'], str(e['testID']))
            results[e['testID']] = 'skipped' if e.get('skipped') else e['result']
        elif t == 'error':
            errors.setdefault(e['testID'], str(e.get('error', '')).strip().splitlines()[0:3])
        elif t == 'done':
            success = e.get('success')
    p.wait()
    out = {}
    for tid, r in results.items():
        out[tid] = (names.get(tid, str(tid)), r, errors.get(tid))
    return out, success, other, p.returncode


def summarize(res):
    ok = sum(1 for _, r, _ in res.values() if r == 'success')
    bad = [(n, e) for n, r, e in res.values() if r in ('failure', 'error')]
    sk = sum(1 for _, r, _ in res.values() if r == 'skipped')
    return ok, bad, sk


def main():
    ap = argparse.ArgumentParser(add_help=True)
    ap.add_argument('paths', nargs='+')
    ap.add_argument('--isolate', action='append', default=[])
    ap.add_argument('--no-recheck', action='store_true')
    argv = sys.argv[1:]
    extra = []
    if '--' in argv:
        i = argv.index('--')
        argv, extra = argv[:i], argv[i + 1:]
    a = ap.parse_args(argv)

    files = collect(a.paths)
    if not files:
        print('no *_test.dart files found')
        return 1

    batch, isolated, skipped = [], [], []
    iso_names = set(a.isolate)
    for f in files:
        src = read(f)
        base = os.path.basename(f)
        head = src[:2000]
        if SKIP_ANN.search(head):
            skipped.append(rel(f))
        elif base in iso_names or rel(f) in iso_names:
            isolated.append((f, 'requested'))
        elif MARKER.search(src):
            isolated.append((f, 'marker'))
        elif MAIN_ASYNC.search(src):
            isolated.append((f, 'async main'))
        elif not MAIN_OK.search(src):
            isolated.append((f, 'main signature'))
        else:
            batch.append(f)

    os.makedirs(OUT_DIR, exist_ok=True)
    entry = os.path.join(OUT_DIR, 'batch_entry_test.dart')
    lines = ['// GENERATED by tools/test_feature.py - not in git.',
             "import 'package:flutter_test/flutter_test.dart';"]
    for i, f in enumerate(batch):
        path = os.path.relpath(f, OUT_DIR).replace('\\', '/')
        lines.append("import '%s' as t%d;" % (path, i))
    lines.append('void main() {')
    for i, f in enumerate(batch):
        lines.append("  group('%s', t%d.main);" % (os.path.basename(f), i))
    lines.append('}')
    with open(entry, 'w', encoding='utf-8', newline='\n') as fh:
        fh.write('\n'.join(lines) + '\n')

    total_ok, total_bad, total_sk = 0, [], 0
    batch_only = []

    if batch:
        print('batch: %d files in one compile' % len(batch))
        res, success, other, rc = run_json(rel(entry), extra)
        ok, bad, sk = summarize(res)
        total_ok += ok
        total_sk += sk
        if not res:
            print('\n'.join(other[-40:]))
            print('batch run produced no results (compile error?), rc=%s' % rc)
            return 1
        if bad:
            failing_files = sorted({os.path.basename(f) for f in batch
                                    for n, _ in bad if n.split(' ', 1)[0] == os.path.basename(f)})
            unattributed = [(n, e) for n, e in bad
                            if n.split(' ', 1)[0] not in {os.path.basename(f) for f in batch}]
            by_file = {fn: [(n, e) for n, e in bad if n.split(' ', 1)[0] == fn] for fn in failing_files}
            if a.no_recheck:
                total_bad += bad
            else:
                for fn in failing_files:
                    f = next(x for x in batch if os.path.basename(x) == fn)
                    print('re-running alone: %s' % fn)
                    r2, _, _, _ = run_json(rel(f), extra)
                    ok2, bad2, _ = summarize(r2)
                    if bad2:
                        total_bad += by_file[fn]
                    else:
                        batch_only.append((fn, by_file[fn]))
                total_bad += unattributed

    for f, why in isolated:
        print('isolated (%s): %s' % (why, rel(f)))
        res, success, other, rc = run_json(rel(f), extra)
        ok, bad, sk = summarize(res)
        if not res:
            print('\n'.join(other[-20:]))
            total_bad.append((rel(f) + ' (no results, compile error?)', None))
        total_ok += ok
        total_sk += sk
        total_bad += bad

    for s in skipped:
        print('skipped (@Skip): %s' % s)
    if batch_only:
        print('\nBATCH-ONLY FAILURES (pass alone, fail when batched):')
        for fn, items in batch_only:
            for n, e in items:
                print('  %s' % n)
                if e:
                    print('    reason: %s' % ' | '.join(e))
    if total_bad:
        print('\nFAILED:')
        for n, e in total_bad:
            print('  %s' % n)
            if e:
                print('    %s' % ' | '.join(e))
    n_bo = sum(len(i) for _, i in batch_only)
    n_fail = len(total_bad) + n_bo
    line = '%d passed, %d failed, %d skipped' % (total_ok, n_fail, total_sk)
    if n_bo:
        line += ' -- BATCH-ONLY FAILURES: %d (pass alone, fail batched)' % n_bo
    print('\n' + line)
    return 1 if n_fail else 0


if __name__ == '__main__':
    sys.exit(main())
