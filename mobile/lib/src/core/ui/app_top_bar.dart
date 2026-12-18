import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/theme_header_arts.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/index.dart';

/// What a top bar is painted with while a named theme is chosen: the theme's own header colours (the same ones its home and profile run under the status
/// bar), held still, with the ink the theme fixed for them, clean (no shadow: the real mico draws its white on the band without one, an exception to 4.5:1 kept on purpose). Null while no theme brings its own (the panel's colours, as every bar always read them).
@immutable
class PageHeaderPaint {
  const PageHeaderPaint({required this.gradient, required this.ink, required this.idle, required this.surface, required this.overlay, this.titleSize, this.titleWeight});

  final Gradient gradient;
  final Color ink;

  /// The ink of a tab that is not lit (the theme's own idle ink, 4.5:1 on [surface]) and the colour the bar starts with (what a pill is read against).
  final Color idle;
  final Color surface;
  final double? titleSize;
  final FontWeight? titleWeight;
  final SystemUiOverlayStyle overlay;

  /// The two stops of a wash: the theme's top, then a step toward its end (no ink sits on the end colour, so the bar stops short of it).
  static const double washReach = 0.35;

  /// The paint of the theme named now, in the current look, or null (the panel's colours). Every reader of "the theme's header" goes through here.
  static PageHeaderPaint? current() => of(ColorManager.palette.isDark ? Brightness.dark : Brightness.light);

  /// The ink of a bar: the named theme's header ink, else the panel's bar ink.
  static Color get barInk => current()?.ink ?? AppRole.onBar;

  /// The ink for text a page draws on top of the band behind it ([BackgroundImgWidget.headerBandIfChosen]): the theme's header ink while a named theme paints that band, else the page's own ink.
  static Color get onBand => current()?.ink ?? AppRole.textPrimary;

  static PageHeaderPaint? of(Brightness brightness) {
    final colors = themeColors(brightness);
    if (colors == null) return null;
    final band = colors.headerBand;
    // the header file of the theme may say the ink that reads on it (a dark picture on a theme whose palette inks are for light cards)
    final art = ThemeHeaderArts.of(Look.idOf(themesPalettePoint));
    final ink = art?.ink ?? colors.onHeader;
    // Both inks have to read 4.5:1: the lit one, and the idle one as it really lands (it can be translucent, so it is blended over the colour it sits on).
    bool inksRead(Color on) => ColorManager.contrastRatio(ink, on) >= 4.5 && ColorManager.contrastRatio(Color.alphaBlend(colors.onHeaderIdle, on), on) >= 4.5;
    List<Color> washStops() {
      for (var share = washReach; share > 0; share -= 0.05) {
        final end = Color.lerp(colors.headerTop, colors.headerEnd, share)!;
        if (inksRead(end) || !inksRead(colors.headerTop)) return [colors.headerTop, end];
      }
      return [colors.headerTop, colors.headerTop];
    }

    final stops = band != null && band.length > 1 ? band : washStops();
    // The idle ink only where it reads on every colour of the header (a strip of colours may not hold it), else the full ink.
    final idle = art?.ink != null ? (art!.idle ?? ink) : stops.every((s) => ColorManager.contrastRatio(Color.alphaBlend(colors.onHeaderIdle, s), s) >= 4.5) ? colors.onHeaderIdle : ink;
    final gradient = band != null && band.length > 1
        ? LinearGradient(begin: Alignment.centerLeft, end: Alignment.centerRight, colors: stops)
        : LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: stops);
    return PageHeaderPaint(
      gradient: gradient,
      ink: ink,
      idle: idle,
      surface: stops.first,
      titleSize: colors.headerTitleSize,
      titleWeight: colors.headerTitleWeight,
      overlay: ink.computeLuminance() > 0.5 ? SystemUiOverlayStyle.light : SystemUiOverlayStyle.dark,
    );
  }
}

/// The top bar of a page, the one every screen draws: the panel's header colours by default, and while a named theme is chosen
/// the theme's own header gradient with its ink, so an inner page wears what the home and the profile wear. A screen passes no colour: the title, the leading widget
/// and the actions are all it says. [fixedDark] is for a screen that is dark in both looks (a player, a camera): the theme does not paint it.
class AppTopBar extends StatelessWidget implements PreferredSizeWidget, HasToolbarExtent {
  const AppTopBar({
    super.key,
    this.title,
    this.titleWidget,
    this.titleStyle,
    this.leading,
    this.automaticallyImplyLeading = true,
    this.actions = const [],
    this.centerTitle = true,
    this.titleSpacing,
    this.height,
    this.bottom,
    this.fixedDark = false,
  });

  final String? title;
  final Widget? titleWidget;
  /// The size and weight a screen wants for its title. Its colour is never used: the ink is the header's (a colour a screen wrote for its own page tone vanishes on the theme's header).
  final TextStyle? titleStyle;
  final Widget? leading;
  final bool automaticallyImplyLeading;
  final List<Widget> actions;
  final bool? centerTitle;
  final double? titleSpacing;
  final double? height;
  final PreferredSizeWidget? bottom;
  final bool fixedDark;

  @override
  double get toolbarExtent => height ?? kToolbarHeight;

  @override
  Size get preferredSize => Size.fromHeight((height ?? kToolbarHeight) + (bottom?.preferredSize.height ?? 0));

  static Widget _backChevron(BuildContext context, Color color) => IconButton(
        onPressed: () => Navigator.maybePop(context),
        style: IconButton.styleFrom(padding: context.paddingZero(), backgroundColor: ColorManager.transparent),
        icon: BackChevron(size: 20.5.h, color: color),
      );

  @override
  Widget build(BuildContext context) {
    final paint = fixedDark ? null : PageHeaderPaint.current();
    final Color ink = fixedDark ? AppRole.fixedDarkText : (paint?.ink ?? AppRole.onBar);
    final Widget? titleW = titleWidget ??
        (title == null
            ? null
            : Text(title!.tr(), style: (titleStyle ?? context.titleMedium.w600).copyWith(color: ink, fontSize: paint?.titleSize, fontWeight: paint?.titleWeight, shadows: paint != null ? const <Shadow>[] : null)));
    return AppBar(
      toolbarHeight: height,
      backgroundColor: paint != null ? ColorManager.transparent : (fixedDark ? AppRole.fixedDarkBg : AppRole.bar),
      flexibleSpace: paint == null || ThemeHeaderScope.of(context) ? null : SizedBox.expand(child: DecoratedBox(key: const ValueKey('page_header_fill'), decoration: BoxDecoration(gradient: paint.gradient))),
      foregroundColor: ink,
      iconTheme: IconThemeData(color: ink),
      actionsIconTheme: IconThemeData(color: ink),
      elevation: 0,
      scrolledUnderElevation: 0,
      // The app's own back chevron (the one AppBarWidget draws), only when there is a page to go back to; a bar with a drawer and nothing to pop keeps Material's own menu button.
      automaticallyImplyLeading: leading == null && automaticallyImplyLeading && Navigator.canPop(context) ? false : automaticallyImplyLeading,
      leading: leading ?? (automaticallyImplyLeading && Navigator.canPop(context) ? _backChevron(context, ink) : null),
      centerTitle: centerTitle,
      titleSpacing: titleSpacing,
      title: titleW,
      actions: actions,
      bottom: bottom,
      systemOverlayStyle: fixedDark ? SystemUiOverlayStyle.light : paint?.overlay,
    );
  }
}
