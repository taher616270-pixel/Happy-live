/// The pace of a text that walks to show its end: one number for every marquee of the app (the live header's `TextScroll`, the gift
/// badges), so a name moves the same way wherever it is.
abstract final class AppMarquee {
  /// How long the text waits before it walks, and at the end of the walk.
  static const Duration hold = Duration(seconds: 1);

  /// Logical pixels a second.
  static const double speed = 30;
}
