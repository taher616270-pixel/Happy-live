import 'package:general/src/features/animated_media/animated_kind.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/core/index.dart';

/// The decorative animated frame that overhangs a room card. Lives here so a
/// theme opts in with one line instead of re-deriving the (negative) insets.
///
/// The frame marks the PODIUM: the first three rooms of a grid, each with its
/// own asset. It used to take an optional [assetPath] that defaulted to
/// [RoomAssets.grid1], and every caller left it null — so every framed room
/// wore the first-place frame and `grid2` / `grid3` had no callers at all.
/// Position now comes in as [place] and the asset follows from it.
///
/// [RepaintBoundary] + `pauseWhenHidden` keep an off-screen grid of these off
/// the raster thread.
class RoomCardSvgaRing extends StatelessWidget {
  /// 1-based position of the room in its grid. Only 1, 2 and 3 wear a frame.
  final int? place;

  /// Explicit asset, bypassing [place].
  final String? assetPath;

  const RoomCardSvgaRing({super.key, this.place, this.assetPath});

  /// The podium frame for a 1-based [place], or null anywhere off the podium
  /// (including 0, negatives and null) — a place we do not have a frame for
  /// must render nothing rather than fall back to someone else's place.
  static String? assetForPlace(int? place) {
    switch (place) {
      case 1:
        return RoomAssets.grid1;
      case 2:
        return RoomAssets.grid2;
      case 3:
        return RoomAssets.grid3;
      default:
        return null;
    }
  }

  @override
  Widget build(BuildContext context) {
    final asset = assetPath ?? assetForPlace(place);
    if (asset == null) return const SizedBox.shrink();

    return Positioned(
      top: -15.h,
      right: -10.w,
      left: -10.w,
      bottom: -15.h,
      child: IgnorePointer(
        child: RepaintBoundary(
          child: AnimatedAsset(kind: AnimatedKind.svgaPlayer, request: AnimatedAssetRequest(
            assetPath: asset,
            fit: BoxFit.fill,
            pauseWhenHidden: true,
          )),
        ),
      ),
    );
  }
}
