import 'package:general/src/core/index.dart';

class BodyThemeBackground extends StatelessWidget {
  const BodyThemeBackground({super.key, this.fallbackColor});

  /// Base color for the last-resort gradient when no body theme is cached.
  /// Screens that pin their colors pass the theme-independent colour so
  /// the fallback never follows the app theme; null keeps the
  /// theme-driven [ColorManager.primary] default.
  ///
  /// Passing one also opts the surface OUT of the brand body region: such a screen is
  /// pinned by that same rule, so a page background chosen in the panel must
  /// not reach inside it.
  final Color? fallbackColor;

  @override
  Widget build(BuildContext context) {
    return _legacy(context);
  }

  Widget _legacy(BuildContext context) {
    // Go through the gate, not the raw cached type: a flat-color row must not
    // paint, and [ColorManager.hasBodyThemeDesign] is what rejects it.
    if (!ColorManager.hasBodyThemeDesign) return _fallback();

    final themeType = HiveManager().getData<String>(
          KeysManager.USER_BOX,
          KeysManager.BODY_THEME_TYPE_KEY,
        ) ??
        '';

    if (themeType == 'image') {
      final image = HiveManager().getData<String>(
            KeysManager.USER_BOX,
            KeysManager.BODY_THEME_IMAGE_KEY,
          ) ??
          '';
      if (image.isNotEmpty) {
        return ImageViewWidget(
          url: image,
          height: ScreenUtil().screenHeight,
          width: ScreenUtil().screenWidth,
          boxFit: BoxFit.cover,
        );
      }
    } else if (themeType == 'gradient') {
      final g1 = HiveManager().getData<String>(
            KeysManager.USER_BOX,
            KeysManager.BODY_THEME_GRADIENT_ONE_KEY,
          ) ??
          '';
      final g2 = HiveManager().getData<String>(
            KeysManager.USER_BOX,
            KeysManager.BODY_THEME_GRADIENT_TWO_KEY,
          ) ??
          '';
      final g3 = HiveManager().getData<String>(
            KeysManager.USER_BOX,
            KeysManager.BODY_THEME_GRADIENT_THREE_KEY,
          ) ??
          '';
      final gradientColors = [
        Methods.safeHexColor(g1),
        Methods.safeHexColor(g2),
        Methods.safeHexColor(g3),
      ].whereType<Color>().toList();
      if (gradientColors.length >= 2) {
        return Container(
          decoration: BoxDecoration(
            gradient: LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: gradientColors,
            ),
          ),
        );
      }
    }

    return _fallback();
  }

  Widget _fallback() {
    return Container(
      decoration: BoxDecoration(
        gradient: GradientHelper.buildGradientFromHeaderColor(
          // Unchanged for every client: primary is what this fallback has
          // always been derived from.
          fallbackColor ?? ColorManager.primary,
          endColor: fallbackColor != null ? AppRole.fixedDarkBg : null,
        ),
      ),
    );
  }
}
