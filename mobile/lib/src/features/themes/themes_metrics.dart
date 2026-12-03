/// Spacing steps the theme looks need beyond the kit's [AppSpace] scale. Raw logical pixels: scale at the call site with `.w` / `.h`.
abstract final class ThemesSpace {
  static const double two = 2;
  static const double three = 3;
  static const double six = 6;
  static const double seven = 7;
  static const double ten = 10;
  static const double eighteen = 18;
  static const double twentyEight = 28;
  static const double sixty = 60;
}

/// Corner radii the theme looks need beyond the kit's [AppRadius] scale. Raw logical pixels: scale with `.r`.
abstract final class ThemesRadius {
  static const double ten = 10;
  static const double twenty = 20;
  static const double twentyThree = 23;
  static const double twentyFour = 24;
  static const double thirty = 30;
  static const double thirtyTwo = 32;
}
