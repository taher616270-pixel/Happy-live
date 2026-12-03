/// The sizes of the podium plates, in logical pixels: they are measured on the plate art (a name up to 130 wide in a slot of 144, the figure row beside it), so they stay numbers and are not kit tokens.
abstract final class OldPodiumArt {
  /// The space each plate leaves on its two sides.
  static const double plateMargin = 3;

  /// The gaps of the name row (between the name, the icon and the figure).
  static const double nameGap = 5;
  static const double valueGap = 3;

  /// The space each achievement badge takes on its two sides.
  static const double badgeInset = 2;

  /// The old skin: the height the plate art leaves above the name, for the first place and for the others; the picture behind the first place.
  static const double firstPlaceAboveName = 185;
  static const double otherPlaceAboveName = 180;
  static const double firstPlacePicture = 220;
  static const double otherPlacePicture = 180;

  /// The old skin's name plate: its corner and the space that keeps a long name inside it.
  static const double plateRadius = 14;
  static const double plateInsetX = 6;
  static const double plateInsetY = 4;
}
