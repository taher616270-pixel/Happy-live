#!/usr/bin/env python3
"""Restore Targets golden PNGs shipped base64 (push route is UTF-8 only)."""
import base64, pathlib
root = pathlib.Path(__file__).resolve().parents[1] / 'test/features/targets/goldens'
for src in root.glob('*.png.b64'):
    src.with_suffix('').write_bytes(base64.b64decode(src.read_text()))
