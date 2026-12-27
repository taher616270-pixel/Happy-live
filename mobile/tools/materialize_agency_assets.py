#!/usr/bin/env python3
"""Write agency 1.8.52 mobile assets from base64 (push route is text-only).
Run before `flutter build`: python3 tools/materialize_agency_assets.py"""
import base64, hashlib, json, pathlib
root = pathlib.Path(__file__).resolve().parents[2]
dir_ = root / 'server/app/Support/AgencyBinaries'
for row in json.loads((dir_ / 'manifest.json').read_text()):
    if not row['path'].startswith('mobile/'):
        continue
    target = root / row['path']
    if target.exists() and hashlib.sha256(target.read_bytes()).hexdigest() == row['sha256']:
        continue
    data = base64.b64decode((dir_ / row['b64']).read_text())
    assert hashlib.sha256(data).hexdigest() == row['sha256'], row['path']
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_bytes(data)
print('agency assets materialized')
