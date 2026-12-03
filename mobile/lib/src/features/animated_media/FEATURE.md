# animated_media (1.1.0)

The one place that plays animated assets: SVGA, VAP, alpha video, PAG, plain mp4 and Lottie. The server side is
`Modules/AnimatedMedia` (slug `animated_media`, `kind: feature`, requires `base:users@1`). A format added later is an
update of this feature; there are no addons.

## What the base gives and what this feature gives
- **Base** (`core/base/animated_asset_renderers.dart`): the port. `AnimatedAsset.auto(...)` asks the installed renderers
  which one claims the asset (`matches(request)`); when none does, or the feature is not installed, it draws the still
  image (`ImageViewWidget`). The base names no format (the `guard:` line of `feature.yaml` enforces it).
- **This feature:** the renderers, the caches (svga, video, vap, alpha) and their clearers, the trusted-origin rule,
  `AssetKind` (what a file is: by the backend's `anim_type` / `image_type`, then a PAG header, then the extension),
  `AnimatedKind` (renderer names), `profileFrameMedia` (the frame behind a profile card), `EntranceBannerView`
  (the entrance banner with the user's name and avatar).

## For a feature that uses it (the kit)
- Draw anything with `AnimatedAsset.auto(url | file | assetPath | bytes, type: <backend name>, size, fit, loop,
  onFinished, onError, pauseWhenHidden, muted)`. Do not build a player widget yourself: the architecture test
  `animated_asset_single_entry_test.dart` allows no new direct player outside this feature (its baseline only goes down).
- If you import anything from `features/animated_media/` (`AssetKind`, `profileFrameMedia`, `EntranceBannerView`) declare
  `requires: [animated_media]` in your `feature.yaml`. A feature that only calls `AnimatedAsset.auto` needs nothing:
  without this feature it shows the still image.
- Do not add another enum of formats; use `AssetKind`.
- `onFinished` fires for a clip that plays once (`loop: false`) on svga, vap, alpha and mp4.

## Packages and native
`deps.yaml` (flutter_svga, ffmpeg_kit_flutter_new, flutter_vap2, alpha_player_plugin, lottie, pag, image,
visibility_detector; the forks live in `packages/animation_player`) and `native.yaml` (OpenGL ES 2.0 requirement, JitPack
repository for the alpha player, proguard keeps, the slimmer FFmpeg build). The feature has no text of its own, so it
ships no translation.

## Playing the samples on a device (debug builds)
```
# in git-bash MSYS_NO_PATHCONV=1 is needed, or /dev/... is turned into a Windows path
python -m http.server 8789 --directory test/fixtures/animated_media
adb reverse tcp:8789 tcp:8789
MSYS_NO_PATHCONV=1 flutter run --dart-define=API_BASE_URL=<your test server, no /api> --dart-define=STORAGE_URL=http://127.0.0.1:8789 --dart-define=DEV_ROUTE=/dev/animated_media
```
`/dev/animated_media` plays the six samples through `AnimatedAsset.auto` and shows an error per sample.
The debug manifest allows cleartext for this; a release build does not serve the route.
