import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/index.dart';

/// The colours of a home that wears a gift theme's palette (V-One, Naddy Star): the FIXED colours of the palette chosen ([themeColors], registered by the themes feature), never a colour of the room's own.
/// A palette that is not registered (it cannot be while the look is chosen) reads the panel's roles, so the page is still drawn.
ThemeColors paletteHomeColors() =>
    themeColors(ColorManager.palette.isDark ? Brightness.dark : Brightness.light) ??
    ThemeColors(
      page: AppRole.surface,
      card: AppRole.surface,
      row: AppRole.surfaceSunken,
      ink: AppRole.textPrimary,
      inkMuted: AppRole.textSecondary,
      headerTop: AppRole.accent,
      headerEnd: AppRole.surface,
      onHeader: AppRole.onAccent,
      onHeaderIdle: AppRole.onAccent,
      navBar: AppRole.surface,
      navOn: AppRole.accent,
      navOff: AppRole.textSecondary,
      accent: AppRole.accent,
      onAccent: AppRole.onAccent,
      link: AppRole.actionInk,
      decor: AppRole.accent,
    );
