import 'dart:ui' show ImageFilter;

import 'package:general/src/core/index.dart';

Color get themedWelcomeInk => ColorManager.welcomeInk;
Color get welcomeDeep => ColorManager.welcomeDeep;

/// The three soft circles of the no-video intro background.
List<Color> get welcomeGlowColors => ColorManager.welcomeGlow;

/// The intro background when the panel has no login video: the dark gradient
/// with three soft blurred circles in the theme's colours, and no icons.
class WelcomeBackdrop extends StatelessWidget {
  const WelcomeBackdrop({
    super.key,
    required this.glowColors,
    required this.child,
    this.gradient,
    this.glowAlpha = 0.26,
  }) : assert(glowColors.length == 3),
       assert(gradient == null || gradient.length == 2);

  /// Three colours, painted top-start, middle-end and bottom-start.
  final List<Color> glowColors;
  final Widget child;

  /// The two ends of the page gradient (top-start to bottom-end); the dark welcome roles when null.
  final List<Color>? gradient;

  /// Opacity of the three glows.
  final double glowAlpha;

  Widget _glow(
    Color color, {
    double? top,
    double? bottom,
    double? start,
    double? end,
  }) =>
      PositionedDirectional(
        top: top,
        bottom: bottom,
        start: start,
        end: end,
        child: ImageFiltered(
          imageFilter: ImageFilter.blur(sigmaX: 80, sigmaY: 80),
          child: Container(
            width: 260,
            height: 260,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: color.withValues(alpha: glowAlpha),
            ),
          ),
        ),
      );

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: gradient ?? [themedWelcomeInk, welcomeDeep],
        ),
      ),
      child: Stack(
        children: [
          _glow(glowColors[0], top: -60, start: -80),
          _glow(glowColors[1], top: 220, end: -100),
          _glow(glowColors[2], bottom: -40, start: 20),
          Positioned.fill(child: child),
        ],
      ),
    );
  }
}
