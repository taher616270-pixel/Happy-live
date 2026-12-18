import 'dart:math' as math;

import 'package:flutter/rendering.dart';
import 'package:general/src/core/index.dart';

/// The three looks a tab bar has. A screen picks one; it never picks a colour or a shape.
///  - [underline]: tabs of a page. The selected tab is [AppRole.accentText] with a line under it in [AppRole.accentEdge], the rest are [AppRole.textSecondary].
///  - [pill]: the segmented look, a rounded track with a filled pill ([AppRole.accentEdge]) under the selected tab.
///  - [onPicture]: tabs over a photo or a dark gradient (a ranking, a cover): [AppRole.fixedDarkText] for every label and for the line (the selected tab is told by its weight and its line), on a dark band the bar paints itself.
///  - [onMedia]: tabs over a video (reels): no box. A soft scrim gradient ([_mediaFadeHeight] dp from the top of the screen, 45% to 0, no edge) lets the words read on a light frame; the words are [AppRole.fixedDarkText] with a shadow, the selected tab bold with one fixed line under it (20 x 3, round ends, 4 under the word, same shadow), the rest the same ink at 90%.
///  - [onPicturePill]: the segmented look over a photo or a stage (the period switch of a ranking): a track of the scrim role (35%) with a 1px edge of the dark look's text at 16%, the sections equal, the selected one filled [AppRole.fixedDarkText] with [AppRole.fixedDarkBg] ink (16.96:1), the rest [AppRole.fixedDarkText] at 85%. Nothing in it follows the buyer's colour, so it reads on any picture in the light and the dark look.
///  - [onHeader]: tabs inside a page header (the `bottom` of [AppTopBar]): the header's own ink for the selected tab and its line, the theme's `onHeaderIdle` for the rest (the colours the home tabs use), the panel's `onBar` when no theme is chosen.
enum AppTabKind { underline, pill, onPicture, onMedia, onPicturePill, onHeader }

/// The shadow under the words and the line of an [AppTabKind.onMedia] bar (the scrim role, so no colour of its own).
List<Shadow> get _mediaShadows => [Shadow(color: AppRole.shadow(0.55), blurRadius: 6, offset: const Offset(0, 1))];
List<BoxShadow> get _mediaLineShadows => [BoxShadow(color: AppRole.shadow(0.55), blurRadius: 6, offset: const Offset(0, 1))];

/// How far the scrim gradient of an [AppTabKind.onMedia] bar reaches down from the top of the screen, in dp.
const double _mediaFadeHeight = 120;
const double _mediaLineGap = 4;
const double _mediaLineHeight = 3;
const double _mediaLineWidth = 20;
const double _mediaTextHeight = 1.2;

/// The scrim under the rows of an onMedia bar itself: black at [_mediaBandAlpha] across the screen width, easing out over [_mediaBandFeather] dp above and below the
/// bar, so there is no edge. 68% of the scrim role over a pure white picture leaves a grey on which the words (white, and the faded 90%) read 4.5:1 or more; the screen-top
/// gradient alone reaches only 45% at the very top and almost nothing where a bar sits under the status bar and toolbar.
const double _mediaBandAlpha = 0.68;
const double _mediaBandFeather = 16;

/// The ink of the tabs that are not selected on media: the words' ink at 90%.
Color get _mediaIdleInk => AppRole.fixedDarkText.withValues(alpha: 0.9);

/// The one line under the selected tab of an onMedia bar: always 20 x 3 with round ends, centred under the word.
AppTabIndicator _mediaLine() => AppTabIndicator(
      indicatorColor: AppRole.fixedDarkText,
      indicatorWidth: _mediaLineWidth.w,
      indicatorHeight: _mediaLineHeight.h,
      radius: _mediaLineHeight.h / 2,
      shadows: _mediaLineShadows,
    );

/// A tab whose height is its word plus the gap and the line, so the line (painted at the bottom of the tab) sits [_mediaLineGap] under the word at every font size.
Widget _mediaTab(BuildContext context, Widget child, double fontSize) {
  final double word = MediaQuery.textScalerOf(context).scale(fontSize.sp) * _mediaTextHeight;
  final double below = _mediaLineGap.h + _mediaLineHeight.h;
  return Tab(height: word + below, child: Padding(padding: EdgeInsets.only(bottom: below), child: child));
}

/// How far the fade at the edge of a scrolling tab bar reaches in, in dp.
const double _tabFadeReach = 24;

/// Wraps a scrolling [TabBar] and fades the edge that has tabs hidden behind it: the end while there are tabs after the last one shown, the start once the bar has
/// moved; each goes when the bar reaches that end. It cuts the bar's own alpha (no colour), so it reads over a page, a picture or a scrim, and the start edge follows the
/// text direction. The tab that is selected is brought to the middle, so a fade never lies on it unless the bar has reached the end it is at (and then there is no fade).
class _ScrollEdgeFade extends StatefulWidget {
  const _ScrollEdgeFade({required this.child});

  final Widget child;

  @override
  State<_ScrollEdgeFade> createState() => _ScrollEdgeFadeState();
}

class _ScrollEdgeFadeState extends State<_ScrollEdgeFade> {
  bool _start = false;
  bool _end = false;

  bool _set(ScrollMetrics m) {
    if (m.axis != Axis.horizontal) return false;
    final bool start = m.pixels > m.minScrollExtent + 1;
    final bool end = m.pixels < m.maxScrollExtent - 1;
    if (start == _start && end == _end) return false;
    // A metrics notification can arrive while the tree is being laid out; set the state after it.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      setState(() {
        _start = start;
        _end = end;
      });
    });
    return true;
  }

  @override
  Widget build(BuildContext context) => NotificationListener<ScrollMetricsNotification>(
        onNotification: (n) {
          _set(n.metrics);
          return false;
        },
        child: NotificationListener<ScrollNotification>(
          onNotification: (n) {
            _set(n.metrics);
            return false;
          },
          child: AppTabEdgeFade(key: appTabEdgeFadeKey, start: _start, end: _end, reach: _tabFadeReach, textDirection: Directionality.of(context), child: widget.child),
        ),
      );
}


/// The key of the fade at the edge of a scrolling tab bar (see [_ScrollEdgeFade]).
const ValueKey<String> appTabEdgeFadeKey = ValueKey('tab_edge_fade');

/// The alpha mask of [_ScrollEdgeFade]: like a ShaderMask (it cuts the child's own alpha towards an edge, no colour) but it adds no layer at all while nothing is
/// hidden, so a bar whose tabs fit is drawn exactly as it was, and the bar below it is never rebuilt or moved when a fade comes or goes (it keeps its scroll position).
class AppTabEdgeFade extends SingleChildRenderObjectWidget {
  const AppTabEdgeFade({super.key, required this.start, required this.end, required this.reach, required this.textDirection, super.child});

  /// Fade the start edge (the bar has moved off its start) / the end edge (tabs are hidden past it).
  final bool start;
  final bool end;

  /// How far the fade reaches in from the edge, in dp.
  final double reach;
  final TextDirection textDirection;

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderTabEdgeFade(start, end, reach.w, textDirection);

  @override
  void updateRenderObject(BuildContext context, RenderObject renderObject) => (renderObject as _RenderTabEdgeFade)
    ..update(start, end, reach.w, textDirection);
}

class _RenderTabEdgeFade extends RenderProxyBox {
  _RenderTabEdgeFade(this._start, this._end, this._reach, this._dir);

  bool _start;
  bool _end;
  double _reach;
  TextDirection _dir;

  void update(bool start, bool end, double reach, TextDirection dir) {
    if (start == _start && end == _end && reach == _reach && dir == _dir) return;
    final bool was = _start || _end;
    _start = start;
    _end = end;
    _reach = reach;
    _dir = dir;
    if (was != (_start || _end)) markNeedsCompositingBitsUpdate();
    markNeedsPaint();
  }

  @override
  bool get alwaysNeedsCompositing => child != null && (_start || _end);

  @override
  void paint(PaintingContext context, Offset offset) {
    final RenderBox? c = child;
    if (c == null) return;
    if (!_start && !_end) {
      layer = null;
      context.paintChild(c, offset);
      return;
    }
    // As RenderShaderMask does: the gradient is in the box's own coordinates, the mask is where the box is painted (a bar that sits at x=60 beside an icon must not
    // have its ramp pushed 60 further in).
    final Rect local = Offset.zero & size;
    final double f = (_reach / size.width).clamp(0.0, 0.5);
    const Color gone = ColorManager.transparent;
    final Color solid = AppRole.textPrimary.withValues(alpha: 1);
    final Shader shader = LinearGradient(
      begin: AlignmentDirectional.centerStart,
      end: AlignmentDirectional.centerEnd,
      colors: [_start ? gone : solid, solid, solid, _end ? gone : solid],
      stops: [0, f, 1 - f, 1],
    ).createShader(local, textDirection: _dir);
    final ShaderMaskLayer l = (layer is ShaderMaskLayer ? layer! as ShaderMaskLayer : ShaderMaskLayer())
      ..shader = shader
      ..maskRect = offset & size
      ..blendMode = BlendMode.dstIn;
    layer = l;
    context.pushLayer(l, super.paint, offset);
  }
}

/// The soft gradient behind an onMedia bar: it covers the width of the screen from the very top of it down [_mediaFadeHeight] (whatever the size and place of
/// the bar), the scrim role at 45% fading to nothing in eased steps, so it has no edge and is no box.
Widget _withFade(BuildContext context, Widget bar) {
  final Size screen = MediaQuery.sizeOf(context);
  return AppTabMediaFade(
    width: screen.width,
    height: _mediaFadeHeight.h,
    colors: [for (final a in const [0.45, 0.37, 0.25, 0.13, 0.04, 0.0]) AppRole.shadow(a)],
    child: bar,
  );
}

/// Paints the screen-wide scrim gradient of an [AppTabKind.onMedia] bar behind [child] (see there). It paints from the top-left corner of the screen
/// whatever the place of the bar, takes no room of its own and takes no touch.
class AppTabMediaFade extends SingleChildRenderObjectWidget {
  const AppTabMediaFade({super.key, required this.width, required this.height, required this.colors, super.child});

  final double width;
  final double height;

  /// Top to bottom, evenly spaced.
  final List<Color> colors;

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderMediaFade(width, height, colors);

  @override
  void updateRenderObject(BuildContext context, RenderObject renderObject) => (renderObject as _RenderMediaFade)
    ..width = width
    ..height = height
    ..colors = colors;
}

class _RenderMediaFade extends RenderProxyBox {
  _RenderMediaFade(this._width, this._height, this._colors);

  double _width;
  double _height;
  List<Color> _colors;

  set width(double v) {
    if (v == _width) return;
    _width = v;
    markNeedsPaint();
  }

  set height(double v) {
    if (v == _height) return;
    _height = v;
    markNeedsPaint();
  }

  set colors(List<Color> v) {
    if (v.length == _colors.length && [for (var i = 0; i < v.length; i++) v[i] == _colors[i]].every((same) => same)) return;
    _colors = v;
    markNeedsPaint();
  }

  @override
  void paint(PaintingContext context, Offset offset) {
    final Offset screenTopLeft = offset - localToGlobal(Offset.zero);
    final Rect rect = screenTopLeft & Size(_width, _height);
    // In the first frames inside a TabBarView the offset to the screen can be NaN; paint nothing until it is a number.
    if (!rect.isFinite) {
      super.paint(context, offset);
      return;
    }
    final double h = size.height + 2 * _mediaBandFeather;
    final Rect band = Rect.fromLTWH(rect.left, offset.dy - _mediaBandFeather, _width, h);
    if (band.isFinite && size.height > 0) {
      final double f = _mediaBandFeather / h;
      context.canvas.drawRect(
        band,
        Paint()
          ..shader = LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [for (final a in const [0.0, 0.35, 1.0, 1.0, 0.35, 0.0]) AppRole.shadow(_mediaBandAlpha * a)],
            stops: [0, f * 0.5, f, 1 - f, 1 - f * 0.5, 1],
          ).createShader(band),
      );
    }
    final List<double> stops = [for (var i = 0; i < _colors.length; i++) i / (_colors.length - 1)];
    context.canvas.drawRect(
      rect,
      Paint()..shader = LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: _colors, stops: stops).createShader(rect),
    );
    super.paint(context, offset);
  }
}
/// The scrim under an [AppTabKind.onPicture] bar: a picture is any picture, a white one too, so the bar brings its own dark band
/// (the scrim role at 72%) and its ink reads 4.5:1 over a pure white picture in every identity.
const ValueKey<String> appTabScrimKey = ValueKey('tab_on_picture_scrim');
const double _scrimAlpha = 0.72;

Widget _withScrim(Widget bar) => DecoratedBox(key: appTabScrimKey, decoration: BoxDecoration(color: AppRole.shadow(_scrimAlpha)), child: bar);

const ValueKey<String> appTabPicturePillTrackKey = ValueKey('tab_on_picture_pill_track');
const double _onPicturePillHeight = 36;
const double _pillMinFont = 12;

@Deprecated('Use AppTabKind (AppTabKind.pill for the pill look).')
enum AppTabBarVariant { underline, pill }

/// A tab bar in the kit colours, in one of the three [AppTabKind]s (see there). The colour of the selected tab and of its line is the panel's primary colour in
/// the form that reads on the surface (3:1 for the line, 4.5:1 for the text), in the light and the dark look and for every identity.
/// Hand it the controller of a [TabBarView] (or a `DefaultTabController` above it).
/// Tabs handed as plain widgets (`tabs:`) get one and a half [AppSpace.xs] of room under them: the line sits at the bottom of the tab, and the tail of an Arabic ق, ر or ي
/// reaches down where a Latin letter does not, so with no room the line touched the letters. A [Tab] keeps its own height.
///
/// [variant], [activeStyle], [inactiveStyle], [indicator], [trackColor], [indicatorColor], [activeColor] and [inactiveColor] are the old ways for a screen to
/// paint its own tabs. They still work so that the screens that pass them compile and look as they did, they are @Deprecated, and
/// `test/architecture/tab_overrides_ratchet_test.dart` lists the files that still pass them (a number there only goes down and no other file may pass one).
class AppTabBar extends StatelessWidget implements PreferredSizeWidget {
  const AppTabBar({
    super.key,
    this.labels = const [],
    this.tabs,
    this.controller,
    this.isScrollable = false,
    this.onTap,
    this.kind = AppTabKind.underline,
    this.labelPadding,
    @Deprecated('Use kind: AppTabKind.pill.') this.variant,
    @Deprecated('The tab label style is the kit\'s.') this.activeStyle,
    @Deprecated('The tab label style is the kit\'s.') this.inactiveStyle,
    @Deprecated('The line under the selected tab is the kit\'s (AppTabKind).') this.indicator,
    @Deprecated('The pill track is the kit\'s.') this.trackColor,
    @Deprecated('The line / pill colour is the panel\'s primary, from the kit.') this.indicatorColor,
    @Deprecated('The selected tab colour is the panel\'s primary, from the kit.') this.activeColor,
    @Deprecated('The colour of the tabs that are not selected is the kit\'s.') this.inactiveColor,
  });

  final List<String> labels;

  /// Ready-made tab widgets (icons, badges); used instead of [labels] when given.
  final List<Widget>? tabs;
  final TabController? controller;
  final bool isScrollable;
  final ValueChanged<int>? onTap;
  final AppTabKind kind;

  /// The space each tab keeps on both sides of its label when the bar scrolls (Material's 16 when null; the segmented looks keep their own). A header that
  /// shares its row with icons hands a smaller one so its tabs fit the rest of the row.
  final EdgeInsetsGeometry? labelPadding;
  final AppTabBarVariant? variant;
  final TextStyle? activeStyle;
  final TextStyle? inactiveStyle;
  final Decoration? indicator;
  final Color? trackColor;
  final Color? indicatorColor;
  final Color? activeColor;
  final Color? inactiveColor;

  // ignore: deprecated_member_use_from_same_package
  AppTabKind get _kind => variant == AppTabBarVariant.pill ? AppTabKind.pill : kind;
  bool get _pill => _kind == AppTabKind.pill;
  bool get _onPicturePill => _kind == AppTabKind.onPicturePill;
  bool get _segmented => _pill || _onPicturePill;
  bool get _onPicture => _kind == AppTabKind.onPicture;
  bool get _onMedia => _kind == AppTabKind.onMedia;
  bool get _onHeader => _kind == AppTabKind.onHeader;

  /// The room under the label that keeps the line off the tails of the Arabic letters ([AppHeaderTabBar] gives its tabs the same): one and a half
  /// [AppSpace.xs]. With [AppSpace.xs] alone the bold 18 of the header left 1.75 dp between the tail of ق, ر or ي and the line in Noto Sans Arabic, the
  /// Arabic font of Android (test/core/ui/tab_underline_clears_arabic_test.dart holds 3 dp).
  static Widget _underLine(Widget tab) => Padding(padding: EdgeInsets.only(bottom: (AppSpace.xs * 1.5).h), child: tab);

  @override
  Size get preferredSize => Size.fromHeight(_onPicturePill ? _onPicturePillHeight.h : _pill ? 48.h : kTextTabBarHeight);

  /// The label size of every tab bar, a style a screen hands in included (the gift sheet's 12.5 is 11.9 at 320): 14 scaled with the screen, never under [_pillMinFont] (at 320 wide the scaled 14 is 11.95, and 11.2 on the pill's own scale).
  TextStyle _pillFloor(TextStyle s) => s.copyWith(fontSize: math.max(s.fontSize ?? 14, _pillMinFont));

  /// True when the four equal sections of the period pill hold their words whole at this width and text scale; otherwise the pill scrolls.
  bool _pillLabelsFit(BuildContext context, double width) {
    if (labels.isEmpty) return true;
    final TextStyle widest = _pillFloor(context.bodyMedium.size(14).w600);
    final TextScaler scaler = MediaQuery.textScalerOf(context);
    final TextDirection dir = Directionality.of(context);
    double longest = 0;
    for (final l in labels) {
      final p = TextPainter(text: TextSpan(text: l, style: widest), textDirection: dir, textScaler: scaler, maxLines: 1)..layout();
      longest = math.max(longest, p.width);
      p.dispose();
    }
    final double section = (width - 2 * (2.r + 1) - 2 * AppSpace.xs.w * labels.length) / labels.length;
    return longest + 1 <= section;
  }

  @override
  Widget build(BuildContext context) {
    if (_onPicturePill && tabs == null && !isScrollable) {
      return LayoutBuilder(builder: (context, box) => _bar(context, scroll: !_pillLabelsFit(context, box.maxWidth)));
    }
    return _bar(context, scroll: isScrollable);
  }

  // The fit check (build above) measures [labels] only: an onPicturePill handed custom [tabs] is not measured and never scrolls by itself.
  Widget _bar(BuildContext context, {required bool scroll}) {
    TextStyle active = activeStyle ?? (_onMedia ? context.bodyMedium.size(14).w800.copyWith(shadows: _mediaShadows, height: _mediaTextHeight) : context.bodyMedium.size(14).w600);
    TextStyle inactive = inactiveStyle ?? (_onMedia ? context.bodyMedium.size(14).w500.copyWith(shadows: _mediaShadows, height: _mediaTextHeight) : context.bodyMedium.size(14).w400);
    active = _pillFloor(active);
    inactive = _pillFloor(inactive);
    final Color pillFill = indicatorColor ?? AppRole.accentEdge;
    final Brightness look = ColorManager.palette.isDark ? Brightness.dark : Brightness.light;
    final paint = _onHeader ? PageHeaderPaint.of(look) : null;
    final Color headerInk = paint?.ink ?? AppRole.onBar;
    final Color line = _onHeader ? headerInk : _onPicture || _onMedia ? AppRole.fixedDarkText : AppRole.accentEdge;
    final Color selectedInk = _onHeader
        ? headerInk
        : _onPicturePill
        ? AppRole.fixedDarkBg
        : _pill
        ? ColorManager.readableInk(AppRole.onAccent, [pillFill])
        : _onPicture || _onMedia
            ? AppRole.fixedDarkText
            : AppRole.accentText;
    final Color idleInk = _onHeader ? (paint?.idle ?? ColorManager.fadedInk(headerInk, over: AppRole.inkSurfaces)) : _onPicturePill ? AppRole.fixedDarkText.withValues(alpha: 0.85) : _onPicture ? AppRole.fixedDarkText : _onMedia ? _mediaIdleInk : AppRole.textSecondary;
    final bool noDivider = _segmented || _onPicture || _onMedia || _onHeader;
    final TabBar bar = TabBar(
      controller: controller,
      isScrollable: scroll,
      tabAlignment: scroll ? (_onPicturePill ? TabAlignment.center : TabAlignment.start) : null,
      onTap: onTap,
      dividerColor: noDivider ? ColorManager.transparent : AppRole.border,
      dividerHeight: noDivider ? 0 : null,
      indicatorColor: _segmented ? ColorManager.transparent : line,
      indicatorSize: _segmented ? TabBarIndicatorSize.tab : TabBarIndicatorSize.label,
      indicator: indicator ??
          (_onMedia
              ? _mediaLine()
              : _segmented
              ? BoxDecoration(
                  color: _onPicturePill ? AppRole.fixedDarkText : pillFill,
                  borderRadius: BorderRadius.circular(AppRadius.full.r),
                )
              : null),
      overlayColor: _segmented ? WidgetStateColor.transparent : null,
      labelColor: activeColor ?? selectedInk,
      unselectedLabelColor: inactiveColor ?? idleInk,
      labelStyle: active,
      unselectedLabelStyle: inactive,
      labelPadding: _segmented ? EdgeInsets.symmetric(horizontal: (_onPicturePill && scroll ? AppSpace.md : AppSpace.xs).w) : labelPadding,
      tabs: tabs == null
          ? [for (final l in labels) _onPicturePill ? Tab(child: Text(l, maxLines: 1, softWrap: false, overflow: TextOverflow.ellipsis)) : _segmented ? Tab(child: FittedBox(fit: BoxFit.scaleDown, child: Text(l))) : _onMedia ? _mediaTab(context, Text(l), 14) : Tab(text: l)]
          : [for (final t in tabs!) _segmented || t is PreferredSizeWidget ? t : _onMedia ? _mediaTab(context, t, 14) : _underLine(t)],
    );
    final Widget shown = scroll && !_segmented ? _ScrollEdgeFade(child: bar) : bar;
    if (_onPicture) return _withScrim(shown);
    if (_onMedia) return _withFade(context, shown);
    if (_onPicturePill) {
      return Container(
        key: appTabPicturePillTrackKey,
        height: _onPicturePillHeight.h,
        padding: EdgeInsets.all(2.r),
        decoration: BoxDecoration(
          color: AppRole.shadow(0.35),
          border: Border.all(color: AppRole.fixedDarkText.withValues(alpha: 0.16)),
          borderRadius: BorderRadius.circular(AppRadius.full.r),
        ),
        child: bar,
      );
    }
    if (!_pill) return shown;
    return Container(
      padding: EdgeInsets.all(AppSpace.xs.r),
      decoration: BoxDecoration(
        color: trackColor ?? AppRole.border.withValues(alpha: 0.3),
        borderRadius: BorderRadius.circular(AppRadius.full.r),
      ),
      child: bar,
    );
  }
}

/// One tab of [AppHeaderTabBar]: a label and an optional small tag pinned to its corner ("new", "hot").
class AppHeaderTab {
  const AppHeaderTab({required this.label, this.tag, this.count});

  final String label;
  final String? tag;

  /// A number shown after the label in [AppTabsAppBar] pills ("Unread 8"); null or 0 hides it.
  final int? count;
}

/// The scrolling tab bar a page header carries: the same underline look as [AppTabBar] at the scale of a page title (18, a short rounded line, no divider,
/// [startInset] of room before the first tab so it never sits on the edge of the screen, an optional tag in a tab's corner). That scale and the tags are the
/// only difference from `AppTabBar(kind: AppTabKind.underline)`; the colours are the same: [AppRole.accentText] for the selected tab, [AppRole.accentEdge]
/// for its line, [AppRole.textSecondary] for the rest. [kind] may be [AppTabKind.underline] or [AppTabKind.onPicture] (pill has no header form).
/// [color] is the old way to hand it an ink (the line and the selected tab take it, the rest are it at 60%, stronger where 60% does not read 4.5:1 on a
/// surface the bar can be on); it is @Deprecated and listed in `tab_overrides_ratchet_test.dart`. Pair it with [AppTabPages].
class AppHeaderTabBar extends StatelessWidget {
  const AppHeaderTabBar({
    super.key,
    required this.tabs,
    this.kind = AppTabKind.underline,
    @Deprecated('The tab and line colours are the panel\'s primary, from the kit (AppTabKind).') Color? color,
    this.controller,
    this.startInset = AppSpace.lg,
  }) : _color = color;

  final List<AppHeaderTab> tabs;
  final AppTabKind kind;
  final Color? _color;
  final TabController? controller;

  /// The ink the screen handed in, or the colour of the selected tab when it handed none.
  Color get color => _color ?? AppRole.accentText;

  /// Room before the first tab, at the start edge in both reading directions, in logical pixels (not scaled here); 0 when the screen already pads it.
  final double startInset;

  @override
  Widget build(BuildContext context) {
    final bool onPicture = kind == AppTabKind.onPicture;
    final bool onMedia = kind == AppTabKind.onMedia;
    final Color? own = _color;
    final Color selected = own ?? (onPicture || onMedia ? AppRole.fixedDarkText : AppRole.accentText);
    final Color line = own ?? (onPicture || onMedia ? AppRole.fixedDarkText : AppRole.accentEdge);
    final Color idle = own != null
        ? ColorManager.fadedInk(own, over: AppRole.inkSurfaces)
        : onPicture
            ? AppRole.fixedDarkText
            : onMedia
                ? _mediaIdleInk
                : AppRole.textSecondary;
    final TabBar bar = TabBar(
      controller: controller,
      overlayColor: WidgetStateColor.transparent,
      indicatorSize: TabBarIndicatorSize.label,
      isScrollable: true,
      tabAlignment: TabAlignment.start,
      dividerHeight: 0,
      padding: EdgeInsetsDirectional.only(start: startInset.w),
      indicator: onMedia
          ? _mediaLine()
          : AppTabIndicator(
              indicatorColor: line,
              indicatorWidth: 17.0.w,
              indicatorHeight: AppSpace.xs.h,
              radius: 20,
            ),
      labelPadding: EdgeInsetsDirectional.only(end: AppSpace.md.w),
      labelColor: selected,
      unselectedLabelColor: idle,
      unselectedLabelStyle: context.bodyLarge.w500.colorExt(idle).size(18).copyWith(shadows: onMedia ? _mediaShadows : null, height: onMedia ? _mediaTextHeight : null),
      labelStyle: context.bodyLarge.w600.colorExt(selected).size(18).copyWith(fontWeight: onMedia ? FontWeight.w800 : null, shadows: onMedia ? _mediaShadows : null, height: onMedia ? _mediaTextHeight : null),
      tabs: [
        for (final t in tabs)
          (onMedia ? (Widget w) => _mediaTab(context, w, 18) : AppTabBar._underLine)(t.tag == null
              ? Text(t.label)
              : Row(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(t.label),
                    SizedBox(width: AppSpace.xs.w),
                    Container(
                      padding: EdgeInsets.symmetric(
                        horizontal: AppSpace.xs.w,
                        vertical: AppSpace.xs.h / 2,
                      ),
                      decoration: BoxDecoration(
                        color: AppRole.accent,
                        borderRadius: BorderRadius.circular(AppRadius.md.r),
                      ),
                      child: Text(
                        t.tag!,
                        style: context.bodySmall.w600
                            .colorExt(AppRole.onAccent)
                            .size(AppText.minSize),
                      ),
                    ),
                  ],
                )),
      ],
    );
    return onPicture ? _withScrim(bar) : onMedia ? _withFade(context, bar) : bar;
  }
}

/// The swipeable pages that go with a tab bar sharing [controller].
class AppTabPages extends StatelessWidget {
  const AppTabPages({
    super.key,
    required this.children,
    this.controller,
    this.physics,
  });

  final List<Widget> children;
  final TabController? controller;

  /// Pass `NeverScrollableScrollPhysics()` to turn off swiping between pages.
  final ScrollPhysics? physics;

  @override
  Widget build(BuildContext context) =>
      TabBarView(controller: controller, physics: physics, children: children);
}

/// A page bar whose title row IS a strip of pills, WhatsApp style: one rounded pill per tab with an optional count
/// ("Unread 8"), the selected one filled with the accent, sideways scroll when they do not fit, and action icons at the
/// end. It is a page header: while a named theme is chosen it wears the theme header gradient with its lit and idle ink (PageHeaderPaint), else fill and ink come from [AppRole.bar] / [AppRole.onBar]; where the accent would not read on the bar (a purple
/// header) the selected pill uses the bar ink instead. Give it to [AppScaffold.appBar]; pair it with [AppTabPages].
/// Uses [controller], or the `DefaultTabController` above it.
class AppTabsAppBar extends StatelessWidget implements PreferredSizeWidget, HasToolbarExtent {
  const AppTabsAppBar({super.key, required this.tabs, this.controller, this.actions = const [], this.leading, this.onPage = false, this.inset});

  /// The space before the pills; null: the kit's small one.
  final double? inset;

  final List<AppHeaderTab> tabs;
  final TabController? controller;

  /// Action icons at the end; use [AppHeaderAction].
  final List<Widget> actions;
  final Widget? leading;

  /// True when the page behind is painted by something else (an image or gradient body): the bar is then transparent and
  /// the title, pills and icons read as text on the page.
  final bool onPage;

  @override
  double get toolbarExtent => kToolbarHeight;

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);

  @override
  Widget build(BuildContext context) {
    final paint = onPage ? null : PageHeaderPaint.of(ColorManager.palette.isDark ? Brightness.dark : Brightness.light);
    final Color ink = onPage ? AppRole.textPrimary : (paint?.ink ?? AppRole.onBar);
    return AppBar(
      backgroundColor: onPage || paint != null ? ColorManager.transparent : AppRole.bar,
      flexibleSpace: paint == null || ThemeHeaderScope.of(context) ? null : SizedBox.expand(child: DecoratedBox(key: const ValueKey('page_header_fill'), decoration: BoxDecoration(gradient: paint.gradient))),
      foregroundColor: ink,
      iconTheme: IconThemeData(color: ink),
      actionsIconTheme: IconThemeData(color: ink),
      systemOverlayStyle: paint?.overlay,
      elevation: 0,
      scrolledUnderElevation: 0,
      leading: leading,
      automaticallyImplyLeading: leading != null,
      titleSpacing: (inset ?? AppSpace.sm).w,
      title: AppTabPills(tabs: tabs, controller: controller, onPage: onPage),
      actions: [...actions, SizedBox(width: AppSpace.xs.w)],
    );
  }
}

/// The colours of one pill on the current bar: fill, border and ink of a selected and of a plain pill.
class AppTabPillColors {
  const AppTabPillColors({
    required this.selectedFill,
    required this.selectedBorder,
    required this.selectedInk,
    required this.border,
    required this.ink,
    required this.background,
  });

  final Color selectedFill;
  final Color selectedBorder;
  final Color selectedInk;
  final Color border;
  final Color ink;

  /// What the bar paints behind the pills (the surface when the bar is transparent).
  final Color background;

  static double _contrast(Color a, Color b) {
    final double la = a.computeLuminance(), lb = b.computeLuminance();
    return ((la > lb ? la : lb) + 0.05) / ((la > lb ? lb : la) + 0.05);
  }

  /// The plain pill's frame: the ink at 35% when that already reads 3:1 on [bg] (a non-text part), else the least ink that does (3.3, so a hairline that antialiases still reads 3:1).
  static Color _strongEnough(Color ink, Color bg) {
    for (double a = 0.35; a < 1; a += 0.05) {
      final Color c = Color.alphaBlend(ink.withValues(alpha: a), bg);
      if (_contrast(c, bg) >= 3.3) return c;
    }
    return ink;
  }

  /// [onPage]: the bar is transparent over the page, so the pills read against the page (text ink on the surface).
  static AppTabPillColors current({bool onPage = false}) {
    final paint = onPage ? null : PageHeaderPaint.of(ColorManager.palette.isDark ? Brightness.dark : Brightness.light);
    if (paint != null) {
      return AppTabPillColors(
        selectedFill: paint.ink.withValues(alpha: 0.2),
        selectedBorder: paint.ink,
        selectedInk: paint.ink,
        border: _strongEnough(paint.idle, paint.surface),
        ink: paint.idle,
        background: paint.surface,
      );
    }
    final Color bar = onPage ? ColorManager.transparent : AppRole.bar;
    final Color bg = bar.a == 0 ? AppRole.surface : bar;
    final Color ink = onPage ? AppRole.textPrimary : AppRole.onBar;
    final bool accentReads = _contrast(AppRole.accentText, bg) >= 3;
    final Color base = accentReads ? AppRole.accent : ink;
    return AppTabPillColors(
      selectedFill: base.withValues(alpha: 0.2),
      selectedBorder: accentReads ? AppRole.primaryEdge : base,
      selectedInk: accentReads ? AppRole.accentText : ink,
      border: _strongEnough(ink, bg),
      ink: ink,
      background: bg,
    );
  }
}

/// The scrolling strip of tab pills (see [AppTabsAppBar]). Taps move the controller; the selected pill scrolls into view.
class AppTabPills extends StatefulWidget {
  const AppTabPills({super.key, required this.tabs, this.controller, this.onPage = false});

  final List<AppHeaderTab> tabs;
  final TabController? controller;

  /// The pills sit on the page itself (no bar colour behind them).
  final bool onPage;

  @override
  State<AppTabPills> createState() => _AppTabPillsState();
}

class _AppTabPillsState extends State<AppTabPills> {
  TabController? _c;
  late List<GlobalKey> _keys = List.generate(widget.tabs.length, (_) => GlobalKey());

  void _changed() {
    if (!mounted) return;
    setState(() {});
    _revealAfterLayout();
  }

  /// The selected pill is bolder and may carry a new count, so it is wider once this frame is laid out: centre it then, not on the old width.
  void _revealAfterLayout() => WidgetsBinding.instance.addPostFrameCallback((_) => _reveal());

  void _reveal({bool animate = true}) {
    if (!mounted || _c == null) return;
    final ctx = _keys[_c!.index.clamp(0, _keys.length - 1)].currentContext;
    if (ctx != null) Scrollable.ensureVisible(ctx, duration: animate ? const Duration(milliseconds: 200) : Duration.zero, alignment: 0.5);
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _reveal(animate: false));
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final next = widget.controller ?? DefaultTabController.maybeOf(context);
    if (next != _c) {
      _c?.removeListener(_changed);
      _c = next;
      _c?.addListener(_changed);
    }
  }

  @override
  void didUpdateWidget(AppTabPills old) {
    super.didUpdateWidget(old);
    if (old.tabs.length != widget.tabs.length) _keys = List.generate(widget.tabs.length, (_) => GlobalKey());
    final int i = (_c?.index ?? 0).clamp(0, widget.tabs.length - 1);
    final bool sameSelected = i < old.tabs.length && old.tabs[i].label == widget.tabs[i].label && old.tabs[i].count == widget.tabs[i].count;
    if (!sameSelected) _revealAfterLayout();
  }

  @override
  void dispose() {
    _c?.removeListener(_changed);
    super.dispose();
  }

  bool _fadeStart = false;
  bool _fadeEnd = false;

  /// A fade shows on an edge only while pills are hidden past it (the strip is longer than the screen and not scrolled to that end).
  bool _setFades(ScrollMetrics m) {
    if (m.axis != Axis.horizontal) return false;
    final bool start = m.pixels > m.minScrollExtent + 1;
    final bool end = m.pixels < m.maxScrollExtent - 1;
    if (start == _fadeStart && end == _fadeEnd) return false;
    setState(() {
      _fadeStart = start;
      _fadeEnd = end;
    });
    return true;
  }

  @override
  Widget build(BuildContext context) {
    final colors = AppTabPillColors.current(onPage: widget.onPage);
    final int selected = _c?.index ?? 0;
    final strip = SingleChildScrollView(
      key: const ValueKey('tab_pills_scroll'),
      scrollDirection: Axis.horizontal,
      padding: EdgeInsetsDirectional.only(end: AppSpace.lg.w),
      child: Row(
        children: [
          for (int i = 0; i < widget.tabs.length; i++)
            Padding(
              padding: EdgeInsetsDirectional.only(end: AppSpace.sm.w),
              child: _Pill(
                key: _keys[i],
                tab: widget.tabs[i],
                selected: i == selected,
                colors: colors,
                onTap: () => _c?.animateTo(i),
              ),
            ),
        ],
      ),
    );
    return NotificationListener<ScrollMetricsNotification>(
      onNotification: (n) {
        _setFades(n.metrics);
        return false;
      },
      child: NotificationListener<ScrollNotification>(
        onNotification: (n) {
          _setFades(n.metrics);
          return false;
        },
        child: AppEdgeFade(key: const ValueKey('tab_pills_fade'), start: _fadeStart, end: _fadeEnd, child: strip),
      ),
    );
  }
}

/// Fades the strip out towards an edge that has more behind it, so a half pill reads as "scroll" and not as broken. It cuts the strip's own alpha (no colour), so it works over a bar, a page or a gradient, and the start edge follows the text direction.
/// The mask is always in the tree (so the strip keeps its scroll position when a fade comes or goes); with no fade it is fully solid.
class AppEdgeFade extends StatelessWidget {
  const AppEdgeFade({super.key, required this.start, required this.end, required this.child, this.reach = width});

  final bool start;
  final bool end;
  final Widget child;

  /// How far the fade reaches in from the edge, in dp (the pills' own; a scrolling tab bar uses [_tabFadeReach]).
  static const double width = 28;
  final double reach;

  @override
  Widget build(BuildContext context) {
    final TextDirection dir = Directionality.of(context);
    final Color solid = AppRole.textPrimary.withValues(alpha: 1);
    const Color gone = ColorManager.transparent;
    return ShaderMask(
      blendMode: BlendMode.dstIn,
      shaderCallback: (Rect r) {
        final double f = (reach.w / r.width).clamp(0.0, 0.5);
        return LinearGradient(
          begin: AlignmentDirectional.centerStart,
          end: AlignmentDirectional.centerEnd,
          colors: [start ? gone : solid, solid, solid, end ? gone : solid],
          stops: [0, f, 1 - f, 1],
        ).createShader(r, textDirection: dir);
      },
      child: child,
    );
  }
}

class _Pill extends StatelessWidget {
  const _Pill({super.key, required this.tab, required this.selected, required this.colors, required this.onTap});

  final AppHeaderTab tab;
  final bool selected;
  final AppTabPillColors colors;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final Color ink = selected ? colors.selectedInk : colors.ink;
    final pill = InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(AppRadius.full),
      child: Container(
        constraints: BoxConstraints(minHeight: AppSize.avatarSm.h - AppSpace.xs.h),
        padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.xs.h),
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: selected ? colors.selectedFill : ColorManager.transparent,
          borderRadius: BorderRadius.circular(AppRadius.full),
          border: Border.all(color: selected ? colors.selectedBorder : colors.border, width: 1.5),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              tab.label,
              maxLines: 1,
              style: AppText.body(context, color: ink).copyWith(fontWeight: selected ? FontWeight.w600 : FontWeight.w500),
            ),
            if (tab.count != null && tab.count! > 0) ...[
              SizedBox(width: AppSpace.xs.w),
              Text('${tab.count! > 99 ? '99+' : tab.count}', key: const ValueKey('pill_count'), style: AppText.body(context, color: ink).w600),
            ],
          ],
        ),
      ),
    );
    // The pill is drawn ~32 dp tall; the tap area around it is 48 dp (a tap just above or below the pill still lands on it).
    return Semantics(
      selected: selected,
      button: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: ConstrainedBox(constraints: const BoxConstraints(minHeight: 48), child: Center(child: pill)),
      ),
    );
  }
}
