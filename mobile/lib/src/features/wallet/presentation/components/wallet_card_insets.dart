import 'package:general/src/core/index.dart';

/// The coins card's insets, shared with what lines up with it under it: the recharge header starts where the card's text does, the
/// list of top-up rows and packages where the card's edge does.
abstract final class WalletCardInsets {
  /// From the screen's edge to the card's edge.
  static double get edge => 15.w;

  /// Inside the card, from its edge to its text (the card pads every side by the same height-scaled 10).
  static double get inner => 10.h;

  /// The card's border (a Container adds its decoration's border to its padding).
  static const double border = 1;

  /// From the screen's edge to the card's text.
  static double get content => edge + border + inner;
}
