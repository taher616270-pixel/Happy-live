import 'package:general/src/core/index.dart';

/// What the app is drawn with right now: the theme, whether Material treats it as
/// light or dark, and how the system bars look against it.
class AppLookData {
  const AppLookData({
    required this.theme,
    required this.themeMode,
    required this.overlay,
  });

  final ThemeData theme;
  final ThemeMode themeMode;
  final SystemUiOverlayStyle overlay;
}

/// Rebuilds its child whenever the look changes: the panel's colours
/// ([ConstantsManager.colorsNotifier]) or the user's pick / the device's setting
/// ([AppThemeMode], which bumps the same notifier). The app's `MaterialApp` is built
/// inside it, so the route stack stays where it is while the colours swap.
class AppLook extends StatelessWidget {
  const AppLook({super.key, required this.builder});

  final Widget Function(BuildContext context, AppLookData look) builder;

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<int>(
      valueListenable: ConstantsManager.colorsNotifier,
      builder: (context, _, __) {
        final dark = ColorManager.palette.isDark;
        final icons = dark ? Brightness.light : Brightness.dark;
        // a named theme whose header is dark (a graphite bar over a light page) has light icons on the status bar in both looks: the bar sits on that header
        final overHeader = PanelColors.fixedThemeActive && ColorManager.role.header.computeLuminance() < 0.18;
        final statusIcons = overHeader ? Brightness.light : icons;
        final theme = LightTheme.theme;
        return builder(
          context,
          AppLookData(
            theme: theme,
            themeMode: AppThemeMode.themeMode,
            overlay: SystemUiOverlayStyle(
              statusBarColor: ColorManager.transparent,
              // Icons contrast with the page: light icons on a dark page.
              statusBarBrightness: dark || overHeader ? Brightness.dark : Brightness.light,
              statusBarIconBrightness: statusIcons,
              systemNavigationBarDividerColor: ColorManager.transparent,
              systemNavigationBarIconBrightness: icons,
              systemStatusBarContrastEnforced: false,
              systemNavigationBarContrastEnforced: false,
            ),
          ),
        );
      },
    );
  }
}
