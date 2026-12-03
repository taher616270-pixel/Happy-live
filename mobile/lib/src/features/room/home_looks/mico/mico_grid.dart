import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';

/// The two-column, near-square room grid every mico home tab uses: one delegate for all the tabs, because the tile is the same size
/// everywhere in the design and copies of the numbers are how sibling grids drift apart. Square (1.0) since the card carries its name
/// INSIDE the cover and needs no caption strip.
abstract final class MicoGrid {
  /// The card decodes its cover at (screen - 2 * side - gap) / 2.
  /// Side padding of the grid (the same the banner above it keeps) and the gap between the columns, measured on the real MICO Live home (1080 px wide:
  /// 12 px at the edges, 11 between the tiles) so the tile is as wide as the screen allows, and a SQUARE (the name sits inside the cover).
  static const double side = HomeLooksSpace.four;
  static const double gap = HomeLooksSpace.four;
  static const double aspect = 1.0;

  static SliverGridDelegateWithFixedCrossAxisCount get delegate => SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: 2,
        mainAxisSpacing: gap.h,
        crossAxisSpacing: gap.w,
        childAspectRatio: aspect,
      );

  static EdgeInsets get sidePadding => EdgeInsets.symmetric(horizontal: side.w);

  /// The podium: the first three tiles wear the animated frame. Capped for the weak-device budget (an animated frame per tile down a long grid is a
  /// raster cost it does not have).
  static const int framedRooms = 3;
  static bool showsFrame(int index) => index < framedRooms;
}
