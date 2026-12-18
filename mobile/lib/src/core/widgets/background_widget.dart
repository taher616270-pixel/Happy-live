import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/theme_palette.dart';

class BackgroundImgWidget extends StatelessWidget {
  final Widget child;
  final String? img;
  final bool? resize;
  final double? bottom;

  /// The big header that melts into the page is for the pages of the bottom tabs only ([HeaderMode.main]); the rest wear the small clean one.
  final HeaderMode headerMode;

  const BackgroundImgWidget({
    required this.child,
    this.bottom,
    this.img,
    super.key,
    this.resize,
    this.headerMode = HeaderMode.inner,
  });

  /// True when the buyer CHOSE the top bar — the seven brand colours, or a
  /// header colours — instead of the app deriving a band from whichever
  /// accent the palette ships with.
  static bool get hasChosenHeaderBand =>
      _namedTheme != null || AppRole.barColorsAreExplicit;

  static PageHeaderPaint? get _namedTheme => PageHeaderPaint.current();

  /// A page with no bar of its own used to start below a strip of colours; the header is now one fading picture, so nothing is reserved.
  static double get stripInset => 0;

  /// The wash behind the header when no file is drawn: a named theme's own colours, fading into the page; without one the panel's header colour, as always.
  static Gradient get bandGradient {
    final colors = themeColors(AppRole.isDark ? Brightness.dark : Brightness.light);
    if (colors == null) return GradientHelper.buildGradientFromHeaderColor(AppRole.headerBand);
    return LinearGradient(
      begin: Alignment.topCenter,
      end: Alignment.bottomCenter,
      colors: [colors.headerTop, colors.headerEnd, AppRole.background],
    );
  }

  /// Puts the shared header band behind a shell that paints its own flat page,
  /// but only once the buyer has chosen one; otherwise [child] is untouched and
  /// the shell keeps the look it ships with.
  ///
  /// ONE place answers this for every such shell. Separate copies of one decision
  /// are how two screens of the same look came to disagree about
  /// `brand_header_bg`.
  static Widget headerBandIfChosen(Widget child, {HeaderMode mode = HeaderMode.inner}) =>
      hasChosenHeaderBand ? BackgroundImgWidget(headerMode: mode, child: child) : child;

  /// A page's own fill, or transparent while the band is behind it.
  ///
  /// The band is the FIRST child of the Stack below; a page laid over it with
  /// an opaque fill is how a correctly painted band never reaches the screen —
  /// which is what a page with its own opaque fill does.
  /// The fill this replaces is the palette background the wrapper paints under
  /// the band anyway, so nothing below the band moves.
  static Color? pageFillUnderHeaderBand(Color? own) =>
      hasChosenHeaderBand ? Colors.transparent : own;

  /// The gradient version of [pageFillUnderHeaderBand], for a page that fills
  /// itself with a full-bleed [BoxDecoration] instead of a scaffold colour.
  ///
  /// A page that wraps itself in the band and then lays
  /// [AppRole.pageGradient] over the whole body, which is the
  /// same as never having wrapped.
  static Gradient? pageGradientUnderHeaderBand(Gradient? own) =>
      hasChosenHeaderBand ? null : own;

  @override
  Widget build(BuildContext context) {
    // Same central gate as _MainLayout: only real image/gradient designs
    // switch this scaffold to transparent (the panel layer paints the page).
    final isBodyThemeEnabled = AppRole.pagePainted;
    if (isBodyThemeEnabled) {
      return _buildBodyTheme(context);
    }

    return _buildDefaultBackground(context);
  }

  Widget _header(BuildContext context) =>
      headerMode == HeaderMode.main ? ThemeHeader(solidUntil: ThemeHeader.barReach(context)) : ThemeHeader.inner(reach: ThemeHeader.toolbarReach(context));

  Widget _buildBodyTheme(BuildContext context) {
    // A panel BODY design paints the page from the app root, so this shell has
    // nothing of its own to draw — but the TOP BAR is a different region with a
    // different control, and dropping the whole band here is why a buyer who
    // had a body theme on saw his chosen bar on no screen at all. The band is
    // painted over the root's page background, which is the stacking order
    // every other shell already has.
    if (!hasChosenHeaderBand) {
      return Scaffold(
        resizeToAvoidBottomInset: resize ?? true,
        backgroundColor: Colors.transparent,
        body: child,
      );
    }
    return Scaffold(
      resizeToAvoidBottomInset: resize ?? true,
      backgroundColor: Colors.transparent,
      body: Stack(
        children: [
          Positioned(top: 0, left: 0, right: 0, child: _header(context)),
          ThemeHeaderScope(child: child),
        ],
      ),
    );
  }

  Widget _buildDefaultBackground(BuildContext context) {
    final background = HiveManager().getData(
          KeysManager.USER_BOX,
          KeysManager.BACKGROUND_KEY,
        ) ??
        "";

    // The user's own picture keeps its old fading mask; a colour or nothing is the theme's header.
    final Widget top = background != "" && !_isColor(background)
        ? SizedBox(
            height: 220.h,
            width: ScreenUtil().screenWidth,
            child: ShaderMask(
              shaderCallback: (bounds) => LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [AppRole.shadow(1), AppRole.shadow(0.7), AppRole.shadow(0.3), Colors.transparent],
                stops: const [0.0, 0.3, 0.7, 1.0],
              ).createShader(bounds),
              blendMode: BlendMode.dstIn,
              child: ImageViewWidget(url: background, height: 220.h, width: ScreenUtil().screenWidth, boxFit: BoxFit.cover),
            ),
          )
        : _header(context);

    return Scaffold(
      resizeToAvoidBottomInset: resize ?? true,
      backgroundColor: AppRole.page,
      body: Stack(
        children: [
          Positioned(top: 0, left: 0, right: 0, child: top),
          ThemeHeaderScope(child: child),
        ],
      ),
    );
  }

  bool _isColor(String value) {
    return RegExp(r'^#?([0-9a-fA-F]{6}|[0-9a-fA-F]{8})$').hasMatch(value);
  }
}

class GradientHelper {
  /// [endColor] pins the final stop; callers that need a fixed surface pass the
  /// theme-independent dark surface so the fade never follows
  /// the app theme. Defaults to the theme-driven
  /// [AppRole.background].
  static LinearGradient buildGradientFromHeaderColor(Color baseColor,
      {Color? endColor}) {
    // A DARK page (the default dark palette):
    // lightening the neon-violet accent would paint a pastel band over it. Its
    // header fades a faint violet glow straight into the page gradient instead
    // — one continuous night surface. Callers that need a fixed surface pass an explicit
    // [endColor] (pinned identity) and keep the legacy ramp.
    //
    // This asks the PALETTE whether the page is dark. It used to ask "am I none
    // of the known palettes?", which makes every FUTURE palette a dark
    // one by default. A new, light palette was handed this dark ramp and drew
    // a 220dp plum band across the top of every page built on this widget.
    // ...but only for a palette that ships one. A buyer who chose a dark page
    // and a gold accent got the default dark identity painted over his top bar:
    // the branch keyed off "is the page dark", which
    // is true of any dark brand, and then returned two hardcoded violets.
    if (endColor == null &&
        AppRole.isDark &&
        !AppRole.barColorsAreExplicit) {
      return LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: [
          AppRole.backdropTop,
          AppRole.backdropBottom,
          AppRole.background,
        ],
        stops: const [0.0, 0.55, 1.0],
      );
    }
    // A CHOSEN bar colour fades straight into the page. The lightened middle
    // stops below were invented for palettes whose header was derived from the
    // accent, and lightening an already-light colour by 60% is very nearly
    // white — which turned a single chosen bar colour into a fade to white.
    if (endColor == null && AppRole.barColorsAreExplicit) {
      return LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: [baseColor, AppRole.background],
      );
    }
    return LinearGradient(
      begin: Alignment.topCenter,
      end: Alignment.bottomCenter,
      colors: [
        baseColor,
        _lighten(baseColor, 0.3),
        _lighten(baseColor, 0.6),
        endColor ?? AppRole.background,
      ],
      stops: const [0.0, 0.3, 0.7, 1.0],
    );
  }

  static LinearGradient buildGradientFromBottomColor(Color baseColor) {
    // A DARK page: lightening its #05060A nav ink used to blow it up into a
    // saturated mid-blue band that clashed with the dark page.
    // Keep the bar inside the same dark navy shade instead. Palette-driven for
    // the same reason as above.
    if (AppRole.isDark) {
      return LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: [
          AppRole.navBar,
          AppRole.background,
        ],
      );
    }
    return LinearGradient(
      begin: Alignment.topCenter,
      end: Alignment.bottomCenter,
      colors: [
        AppRole.background,
        _lighten(baseColor, 0.4),
        _lighten(baseColor, 0.3),
        baseColor,
      ],
      stops: const [0.0, 0.6, 1.0, 1.0],
    );
  }

  static LinearGradient buildGradientFromRightColor(Color baseColor) {
    return LinearGradient(
      colors: [
        AppRole.accent,
        AppRole.accent.withValues(alpha: (0.7)),
        AppRole.background
      ],
      stops: const [
        0.0,
        0.6,
        1.0,
      ],
    );
  }

  static Color _lighten(Color color, double amount) {
    assert(amount >= 0 && amount <= 1);

    final hsl = HSLColor.fromColor(color);
    final hslLight = hsl.withLightness(
      (hsl.lightness + amount).clamp(0.0, 1.0),
    );
    return hslLight.toColor();
  }
}
