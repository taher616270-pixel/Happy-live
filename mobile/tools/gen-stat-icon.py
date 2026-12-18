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

usage: python tools/gen-stat-icon.py [name] [--require-own]

--require-own (or env REQUIRE_OWN_STAT_ICON=1; set by the client build): fail instead of
falling back to the default glyph when <name> has no stat-icon.png of its own, or when
its glyph is the default one. A customer app must never ship the App Go glyph in its
status bar.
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


def _tight(glyph):
    """Binarize (alpha > 96) so the faint fringe a resize or re-export leaves does not count as shape, crop to the solid part, pad to a square."""
    glyph = glyph.point(lambda v: 255 if v > 96 else 0)
    bbox = glyph.getbbox()
    if not bbox:
        return glyph
    glyph = glyph.crop(bbox)
    side = max(glyph.size)
    sq = Image.new("L", (side, side), 0)
    sq.paste(glyph, ((side - glyph.width) // 2, (side - glyph.height) // 2))
    return sq


def same_shape(a, b, size=32, threshold=8):
    """True when two glyphs are the same shape: both are scaled to size x size and the mean alpha difference is below
    threshold (0-255), so a re-export, a one-pixel edit or a smaller copy of the default glyph is still caught."""
    pa = list(_tight(a).resize((size, size), Image.LANCZOS).tobytes())
    pb = list(_tight(b).resize((size, size), Image.LANCZOS).tobytes())
    return sum(abs(x - y) for x, y in zip(pa, pb)) / (size * size) < threshold


def check_own(client):
    """Return an error string when `client` would ship the default glyph, else ""."""
    own = os.path.join(ROOT, "tools", "brand", client, "stat-icon.png")
    if not os.path.isfile(own):
        return "no tools/brand/%s/stat-icon.png: the app would ship the default (App Go) notification glyph" % client
    default = os.path.join(ROOT, "tools", "brand", "stat-icon.default.png")
    if os.path.isfile(default) and same_shape(to_glyph(own), to_glyph(default)):
        return "tools/brand/%s/stat-icon.png is the default (App Go) glyph" % client
    return ""


def main():
    args = [a for a in sys.argv[1:] if a != "--require-own"]
    client = args[0] if args else ""
    if "--require-own" in sys.argv[1:] or os.environ.get("REQUIRE_OWN_STAT_ICON") == "1":
        err = check_own(client) if client else "no client name given"
        if err:
            sys.exit("!! gen-stat-icon: " + err)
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
