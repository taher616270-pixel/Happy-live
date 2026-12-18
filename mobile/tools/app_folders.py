#!/usr/bin/env python3
"""tools/app_folders.json: which app folders each feature repo of APP-GO holds, read from GitHub and kept here.

  python3 tools/app_folders.py            # exit 1 and a diff when the file is not what GitHub says today
  python3 tools/app_folders.py --write    # rewrite it (after a feature is added, removed, or gets or loses an app folder)

The base repo holds no feature, so a test here cannot look for a feature's folder on the disk: tools/test_ui_kit_guard.py
compares BACKEND_SLUGS with this file instead. Needs a logged-in gh; the tests do not call it.

{slug: {"repo": the repo's name, "folders": the folders of app/lib/src/features, "requires": the features it needs}}"""
import difflib
import json
import subprocess
import sys
from pathlib import Path

FILE = Path(__file__).resolve().parent / 'app_folders.json'
ORG = 'APP-GO'
QUERY = '''query($org: String!, $endCursor: String) { organization(login: $org) { repositories(first: 40, after: $endCursor) {
  pageInfo { hasNextPage endCursor }
  nodes { name isArchived
    repo: object(expression: "HEAD:repo.json") { ... on Blob { text } }
    features: object(expression: "HEAD:app/lib/src/features") { ... on Tree { entries { name type } } } } } } }'''


def folders_of(nodes):
    """The map from the repos GitHub lists: an archived repo, and one without a repo.json (the base, the client builds), is left out."""
    out = {}
    for n in nodes:
        if n['isArchived'] or not n['repo']:
            continue
        meta = json.loads(n['repo']['text'])
        slug = meta['slug']
        if slug in out:
            raise SystemExit(f"app_folders: {slug} is the slug of two repos: {out[slug]['repo']} and {n['name']}")
        needs = [r.split('@')[0] for r in meta.get('requires') or []]
        out[slug] = {'repo': n['name'],
                     'folders': sorted(e['name'] for e in (n['features'] or {}).get('entries', []) if e['type'] == 'tree'),
                     'requires': sorted(r for r in needs if not r.startswith('base:'))}
    return out


def as_text(folders):
    rows = [f'  {json.dumps(s)}: {json.dumps(folders[s])}' for s in sorted(folders)]
    return '{\n' + ',\n'.join(rows) + '\n}\n'


def from_github():
    run = subprocess.run(['gh', 'api', 'graphql', '--paginate', '--slurp', '-F', 'org=' + ORG, '-f', 'query=' + QUERY],
                         capture_output=True, text=True, encoding='utf-8')
    if run.returncode != 0:
        raise SystemExit('app_folders: gh failed: ' + run.stderr.strip())
    return folders_of([n for page in json.loads(run.stdout) for n in page['data']['organization']['repositories']['nodes']])


def main():
    new = as_text(from_github())
    if '--write' in sys.argv[1:]:
        FILE.write_text(new, encoding='utf-8', newline='\n')
        return 0
    old = FILE.read_text(encoding='utf-8') if FILE.exists() else ''
    sys.stdout.writelines(difflib.unified_diff(old.splitlines(True), new.splitlines(True), 'tools/app_folders.json', 'GitHub'))
    return 0 if old == new else 1


if __name__ == '__main__':
    sys.exit(main())
