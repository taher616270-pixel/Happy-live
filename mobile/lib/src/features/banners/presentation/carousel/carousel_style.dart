import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/ui/app_tokens.dart';

/// The banner carousel.
class CarouselStyle {
  const CarouselStyle({
    required this.radius,
    required this.height,
    required this.autoPlayInterval,
    required this.autoPlayAnimationDuration,
    required this.indicatorStart,
    required this.indicatorBottom,
    required this.indicatorEnd,
    required this.activeDotWidth,
    required this.inactiveDotWidth,
    required this.dotHeight,
  });

  /// Corner radius, before ScreenUtil scaling.
  final double radius;

  /// Default height when the caller passes none, before ScreenUtil scaling.
  final double height;
  final Duration autoPlayInterval;
  final Duration autoPlayAnimationDuration;

  /// Page-indicator insets. A `null` end leaves the row at its natural width.
  final double indicatorStart;
  final double indicatorBottom;
  final double? indicatorEnd;
  final double activeDotWidth;
  final double inactiveDotWidth;
  final double dotHeight;

  /// The look point of the strip (the same string `slots.theme_looks` of this feature declares).
  static const String point = 'banners_splash.carousel';

  /// The `classic` look: the default.
  static const CarouselStyle base = CarouselStyle(
    radius: AppRadius.lg,
    height: 110,
    autoPlayInterval: Duration(seconds: 5),
    autoPlayAnimationDuration: Duration(milliseconds: 600),
    indicatorStart: 15,
    indicatorBottom: 2,
    indicatorEnd: null,
    activeDotWidth: 12,
    inactiveDotWidth: 8,
    dotHeight: 8,
  );

  /// The `compact` look: a lower strip with square-ish corners, quicker paging and a flat row of dots on the edge.
  static const CarouselStyle compact = CarouselStyle(
    radius: 5,
    height: 100,
    autoPlayInterval: Duration(seconds: 3),
    autoPlayAnimationDuration: Duration(milliseconds: 400),
    indicatorStart: 0,
    indicatorBottom: -4,
    indicatorEnd: 0,
    activeDotWidth: 10,
    inactiveDotWidth: 10,
    dotHeight: 4,
  );

  /// The style of the look the active theme chose for the strip, [base] when none is chosen. Read it where the widget builds
  /// (inside a [LookBuilder] of [point]), never in an initState.
  static CarouselStyle of() => Look.of<CarouselStyle>(point) ?? base;
}
