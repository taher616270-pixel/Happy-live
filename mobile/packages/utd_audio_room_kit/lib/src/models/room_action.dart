import 'package:flutter/widgets.dart';

/// Where a [UTDRoomAction] is drawn.
enum UTDRoomActionPlacement {
  /// A round button in the controls bar, between the speaker and "More". Keep to one or two: the bar is 360 dp wide.
  bar,

  /// A cell of the "More" sheet (the grid of round buttons with a label under each).
  more,
}

/// A button the app adds to the default controls bar, without replacing the bar (`UTDAudioRoomConfig.extraActions`): a shop, a quality
/// screen, a share button. The kit draws it with the same look as its own buttons (round, the label under it, a tooltip, 48 dp to touch).
@immutable
class UTDRoomAction {
  const UTDRoomAction({
    required this.icon,
    required this.label,
    required this.onTap,
    this.placement = UTDRoomActionPlacement.bar,
    this.badgeCount = 0,
  });

  final IconData icon;

  /// The word under the icon, the tooltip and the screen-reader label. Use the room language.
  final String label;

  final VoidCallback onTap;

  final UTDRoomActionPlacement placement;

  /// A count shown on the corner of the button when above 0 (for example unread messages).
  final int badgeCount;
}
