import 'dart:math' as math;

import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/theme_header_arts.dart';
import 'package:general/src/core/base/theme_images.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/constants/constants_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';

/// The header every page wears behind its top: ONE widget for the whole app. It draws a file (the one the panel uploaded for the theme, else the one the theme brought,
/// else the theme's colours as a still gradient) and melts its bottom into the page colour. Any motion is inside the file; this widget only shows it, and stops it when
/// the page is not shown, the app is in the background, or the device asks for less motion (the file then stays on its first frame).
///
/// It listens to the look, the pictures and the colours, so a theme that arrives after the page was built redraws the header at once.
class ThemeHeader extends StatelessWidget {
  const ThemeHeader({super.key, this.height, this.solidUntil = 0, this.fadeTo});

  /// The slot of the panel's header file in [ThemeImages].
  static const String slot = 'header_image';

  /// How tall the header is; null is 0.45 of the width.
  final double? height;

  /// For a page whose own header is taller than the default: the file is shown whole down to here (dp), and the fade runs after it.
  final double solidUntil;

  /// The colour the bottom melts into; null is the page colour.
  final Color? fadeTo;

  static const double heightOfWidth = 0.45;

  /// The fill of a search box that lies on the header: white at 18%, so the header (a colour or a picture) shows through it, with a thin white edge. Its ink is the header's bar ink
  /// (`PageHeaderPaint.barInk`), which reads on a light header and on a dark picture alike.
  static Color get searchFill => ColorMath.white.withValues(alpha: 0x2E / 255);
  static Color get searchEdge => ColorMath.white.withValues(alpha: 0x59 / 255);

  /// How far down the bar of a page reaches: the status bar, plus the bar and whatever hangs under it ([bar]'s preferred height, tabs included); a page that does not know its bar is
  /// given the standard one. This is the [solidUntil] of every shell that draws the header, so the ink of a bar is always read on the full colour.
  static double barReach(BuildContext context, [PreferredSizeWidget? bar]) => MediaQuery.paddingOf(context).top + (bar?.preferredSize.height ?? kToolbarHeight);

  /// The fade of the bottom: where it is (share of the fade run) and how much of the page colour covers the file there.
  static const List<double> fadeStops = [0, .18, .30, .42, .54, .66, .78, .89, 1];
  static const List<double> fadeCover = [0, .03, .12, .29, .52, .74, .90, .975, 1];

  /// The ways the header can be drawn, for the page to read (and a test).
  static ThemeHeaderSource sourceNow(Brightness brightness) {
    final url = ThemeImages.urlFor(slot, brightness);
    if (url != null) return ThemeHeaderSource.uploaded(url);
    final art = ThemeHeaderArts.of(Look.idOf(themesPalettePoint));
    if (art != null) return ThemeHeaderSource.bundled(art.asset);
    return const ThemeHeaderSource.gradient();
  }

  /// The theme's colours as a wash: [headerTop] stays still down to [solid] (the share of the height the bar and its tabs take: ink on them is read on it), then runs to [headerEnd].
  static Gradient _fallback(Brightness brightness, double solid) {
    final colors = themeColors(brightness);
    if (colors == null) return BackgroundImgWidget.bandGradient;
    return LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [colors.headerTop, colors.headerTop, colors.headerEnd], stops: [0, solid, 1]);
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: Listenable.merge(<Listenable>[Look.changes, ThemeImages.changes, ConstantsManager.colorsNotifier, AppLifecycleSignal.isForeground]),
      builder: (context, _) {
        final brightness = ColorManager.palette.isDark ? Brightness.dark : Brightness.light;
        final width = MediaQuery.sizeOf(context).width;
        // A header with a solid part longer than the default keeps room under it for the fade.
        final dpr = MediaQuery.devicePixelRatioOf(context);
        // On whole device pixels: a height that ends half way through a pixel row paints that row half header colour, a thin line under the fade.
        final raw = height ?? math.max(width * heightOfWidth, solidUntil + width * heightOfWidth * 0.35);
        final h = (raw * dpr).roundToDouble() / dpr;
        final page = fadeTo ?? ColorManager.scaffoldBg;
        final source = sourceNow(brightness);
        final moving = TickerMode.of(context) && AppLifecycleSignal.isForeground.value && !MediaQuery.disableAnimationsOf(context);
        final from = (solidUntil / h).clamp(0.0, 0.9);
        final gradient = _fallback(brightness, from);
        final base = source.isGradient
            ? Container(key: const ValueKey('theme_header_gradient'), decoration: BoxDecoration(gradient: gradient))
            : TickerMode(
                enabled: moving,
                // The file is laid out left to right whatever the language: its motion is a picture, not text.
                child: Directionality(
                  textDirection: TextDirection.ltr,
                  child: AnimatedAsset.auto(
                    key: ValueKey('theme_header_file_${source.value}'),
                    url: source.isUploaded ? source.value : null,
                    assetPath: source.isUploaded ? null : source.value,
                    width: width,
                    height: h,
                    fit: BoxFit.cover,
                  ),
                ),
              );
        return IgnorePointer(
          child: RepaintBoundary(
            child: SizedBox(
              width: double.infinity,
              height: h,
              child: Stack(
                fit: StackFit.expand,
                children: [
                  base,
                  DecoratedBox(
                    key: const ValueKey('theme_header_fade'),
                    decoration: BoxDecoration(
                      gradient: LinearGradient(
                        begin: Alignment.topCenter,
                        end: Alignment.bottomCenter,
                        colors: [page.withValues(alpha: 0), for (final c in fadeCover) page.withValues(alpha: c)],
                        stops: [0, for (final s in fadeStops) from + s * (1 - from)],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}

/// Where the header's picture comes from right now.
class ThemeHeaderSource {
  const ThemeHeaderSource.uploaded(String url) : this._(url, true);
  const ThemeHeaderSource.bundled(String asset) : this._(asset, false);
  const ThemeHeaderSource.gradient() : this._(null, false);
  const ThemeHeaderSource._(this.value, this.isUploaded);

  /// The link of the uploaded file, or the path of the theme's asset; null for the gradient.
  final String? value;
  final bool isUploaded;

  bool get isGradient => value == null;
}

/// Says to the bars below that a [ThemeHeader] is already drawn behind them, so a bar paints no fill of its own (its own fill would end at the bar's edge).
class ThemeHeaderScope extends InheritedWidget {
  const ThemeHeaderScope({super.key, required super.child});

  static bool of(BuildContext context) => context.dependOnInheritedWidgetOfExactType<ThemeHeaderScope>() != null;

  @override
  bool updateShouldNotify(ThemeHeaderScope oldWidget) => false;
}
