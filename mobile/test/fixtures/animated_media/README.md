# Animated Media test fixtures (11-11)

Content: the Blender gift icon (`gifts` from `art/icons-3d/make_icons.py`), 360 degree spin, 24 frames, 24 fps = 1 second, 256 px. Each file is under 200 KB.

| format | file | size | how |
|---|---|---|---|
| mp4 | `mp4/sample.mp4` | 36 KB | frames over a solid `#1B1F3A`, x264 yuv420p, 256x256 |
| Alpha | `alpha/sample.mp4` | 48 KB | 512x256: RGB (premultiplied on black) LEFT, alpha as grey RIGHT |
| VAP | `vap/sample.mp4` + `sample.vapc.json` | 43 KB | 384x256: RGB 256x256 at (0,0), alpha at half size (128x128) at (256,0); the config JSON is a `vapc` box inside the `avc1` sample entry (chunk offsets re-based) |
| Lottie | `lottie/sample.json` | 5 KB | one embedded PNG asset, rotation 0..360 + scale pulse over 24 frames, 256x256 |
| SVGA | not generated | | use the sample already in the repository |
| PAG | `pag/sample.pag` | 11 KB | NOT ours: the official sample `assets/PAG_LOGO.pag` from https://github.com/Tencent/libpag (downloaded from `media.githubusercontent.com/media/Tencent/libpag/main/assets/PAG_LOGO.pag`, git LFS; magic `PAG`). Not the gift icon. We cannot author a .pag here (needs the After Effects PAGExporter plugin). Licence: Apache-2.0 (repo LICENSE.txt, third-party components excepted) |

## Regenerate
1. Frames: for i in 0..23: `SPIN=$((i*15)) blender.exe --background --python art/icons-3d/make_spin.py -- --dir A --only gifts --res 400 --samples 48 --out _frames/r$i` (make_spin.py = make_icons.py with `SPIN` added to the group rotation).
2. `python build.py` (Pillow + ffmpeg; set `FFMPEG` to the ffmpeg path).

## What is verified and what is not
- Verified: ffprobe/ffmpeg decode all 24 frames of the three mp4 files with no errors; the Alpha and VAP frames show the colour half and the matte half in the expected places; the Lottie file is valid JSON.
- NOT verified: that the real VAP player in the app accepts the `vapc` box in this place (inside `avc1`, after `avcC`), and that the Lottie renderer in the app handles the embedded PNG. The VAP config keys follow the Tencent VAP format (`info.v/f/w/h/fps/videoW/videoH/aFrame/rgbFrame/isVapX/orien`). The test that plays each format on a device is the real check.
