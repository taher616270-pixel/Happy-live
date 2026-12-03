import 'package:general/src/core/index.dart';

/// Colors owned by the room feature (moved out of the base constants).
abstract final class RoomColors {
  static LinearGradient gradientLinearTabBar(Color base) {
    // A palette whose tab labels are painted white ([buttonTextColor]) ships
    // its own solid brand ramp: the legacy pale-yellow middle stop would make
    // white unreadable on it.
    final ramp = ColorManager.palette.tabBarGradient;
    if (ramp != null) {
      return LinearGradient(
        colors: ramp,
        begin: AlignmentDirectional.centerEnd,
        end: AlignmentDirectional.centerStart,
      );
    }
    const middleYellow = ColorManager.lightYellow;

    return LinearGradient(
      colors: [
        base,
        middleYellow,
        base.withValues(alpha: 0.5),
      ],
      begin: AlignmentDirectional.centerEnd,
      end: AlignmentDirectional.centerStart,
    );
  }

  static const Color textTabBar = ColorManager.inactiveColor;
  static const List<Color> followButtonGrident = [
    ColorManager.plumTop,
    ColorManager.plumTop,
  ];
  static const Color tapBarDivider = ColorManager.lightGray;
  static const Color textForgetColor = ColorManager.appBarTitlegrey;
  static const Color backConnction = ColorManager.green;
  static const Color lightGray2 = ColorManager.grey2;
  static Color userContainer = ColorManager.plumTop;
  // Gold dark enough to be READ on white (4.9:1); [roomGold] is 1.5:1 there.
  static const Color roomGoldStrong = ColorManager.warningInkLight;
  // Ink for content laid on [roomSheet]. Fixed, not the adaptive
  // [roomTextPrimary]: the sheet is dark in every look.
  static const Color roomSheetText = ColorManager.white;
  static final Color roomSheetDivider = ColorManager.white.withValues(alpha: 0.12);
  /// The ONE surface every sheet opened inside a room paints (tools, effects,
  /// backgrounds, banned users, seat options, visitors, invite to mic).
  static BoxDecoration roomSheetDecoration({double radius = 20}) =>
      BoxDecoration(
        color: PinnedColors.sheet,
        borderRadius: BorderRadius.vertical(top: Radius.circular(radius)),
      );
}
