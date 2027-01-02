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
# The web build runs this script; vip 1.1.174's mobile asset travels the
# same base64 route, so write it here too (see materialize_vip_assets.py).
vip_dir = root / 'server/app/Support/VipBinaries'
for row in json.loads((vip_dir / 'manifest.json').read_text()):
    if not row['path'].startswith('mobile/'):
        continue
    target = root / row['path']
    if target.exists() and hashlib.sha256(target.read_bytes()).hexdigest() == row['sha256']:
        continue
    data = base64.b64decode((vip_dir / row['b64']).read_text())
    assert hashlib.sha256(data).hexdigest() == row['sha256'], row['path']
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_bytes(data)
print('vip assets materialized')

# The web build runs this script; invite-code 1.4.4's mobile asset travels
# the same base64 route, so write it here too (see materialize_invite_assets.py).
invite_dir = root / 'server/app/Support/InviteBinaries'
for row in json.loads((invite_dir / 'manifest.json').read_text()):
    if not row['path'].startswith('mobile/'):
        continue
    target = root / row['path']
    if target.exists() and hashlib.sha256(target.read_bytes()).hexdigest() == row['sha256']:
        continue
    data = base64.b64decode((invite_dir / row['b64']).read_text())
    assert hashlib.sha256(data).hexdigest() == row['sha256'], row['path']
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_bytes(data)
print('invite assets materialized')

# The web build runs this script; families 1.1.128's mobile assets travel
# the same base64 route, so write them here too (see materialize_family_assets.py).
family_dir = root / 'server/app/Support/FamilyBinaries'
for row in json.loads((family_dir / 'manifest.json').read_text()):
    if not row['path'].startswith('mobile/'):
        continue
    target = root / row['path']
    if target.exists() and hashlib.sha256(target.read_bytes()).hexdigest() == row['sha256']:
        continue
    data = base64.b64decode((family_dir / row['b64']).read_text())
    assert hashlib.sha256(data).hexdigest() == row['sha256'], row['path']
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_bytes(data)
print('family assets materialized')
