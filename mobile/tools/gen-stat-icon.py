#!/usr/bin/env python3
"""Generate the monochrome status-bar notification icon (ic_stat_notification).

Android draws a notification small icon from its ALPHA channel only, so the
full-colour launcher icon shows up as a white square. This resizes a
white-on-transparent glyph to mdpi..xxxhdpi (24dp base, 2dp safe padding).

Identity path (same place as logo.png / icon.png, re-applied by
tools/apply-identity.sh):
  tools/brand/<name>/stat-icon.png   your own glyph (any size, alpha = shape)
  tools/brand/stat-icon.default.png    the neutral default glyph (a cube with an A), used when there is none
Output: android/app/src/main/res/drawable-<dpi>/ic_stat_notification.png

usage: python tools/gen-stat-icon.py [name]
"""
import os
import sys

from PIL import Image

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SIZES = {"mdpi": 24, "hdpi": 36, "xhdpi": 48, "xxhdpi": 72, "xxxhdpi": 96}


def pick_source(client):
    if client:
        p = os.path.join(ROOT, "tools", "brand", client, "stat-icon.png")
        if os.path.isfile(p):
            return p
    return os.path.join(ROOT, "tools", "brand", "stat-icon.default.png")


def to_glyph(path):
    mask = Image.open(path).convert("RGBA").split()[3]
    bbox = mask.getbbox()
    if not bbox:
        sys.exit("empty glyph: " + path)
    mask = mask.crop(bbox)
    side = max(mask.size)
    sq = Image.new("L", (side, side), 0)
    sq.paste(mask, ((side - mask.width) // 2, (side - mask.height) // 2))
    return sq


def main():
    client = sys.argv[1] if len(sys.argv) > 1 else ""
    src = pick_source(client)
    glyph = to_glyph(src)
    for dpi, px in SIZES.items():
        inner = round(px * 20 / 24)  # 2dp safe padding each side
        a = glyph.resize((inner, inner), Image.LANCZOS)
        canvas = Image.new("L", (px, px), 0)
        canvas.paste(a, ((px - inner) // 2, (px - inner) // 2))
        rgba = Image.new("RGBA", (px, px), (255, 255, 255, 0))
        rgba.putalpha(canvas)
        d = os.path.join(ROOT, "android", "app", "src", "main", "res", "drawable-" + dpi)
        os.makedirs(d, exist_ok=True)
        rgba.save(os.path.join(d, "ic_stat_notification.png"), optimize=True)
    print(">> ic_stat_notification generated from", os.path.relpath(src, ROOT))


if __name__ == "__main__":
    main()
