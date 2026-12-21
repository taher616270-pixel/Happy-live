import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/nav_tab_icon.dart';

/// The mico bottom bar (`layout.bottom_bar` = mico): a flat bar of up to five slots, each an icon over a small label, the lit one in the
/// accent. The tab its owner marks `prominent` is drawn as a rounded accent pill with a play glyph, and a "+" while it is the current tab
/// (tapping the current tab runs its own reselect hook, which is how a tab offers its create flow). A tab with something unread wears a dot.
/// Every colour is a panel role: the accent, the nav bar colour and the nav inactive colour.
class MicoNavBar extends StatelessWidget {
  const MicoNavBar({super.key, required this.tabs, required this.currentId, required this.onTap});

  final List<NavTab> tabs;
  final String currentId;
  final ValueChanged<NavTab> onTap;

  static const double _barHeight = 62;
  static const double _iconSize = 24;
  static const double _labelGap = 3;
  static const double _labelSize = 10;
  static const double _pillHeight = 30;
  static const double _pillWidth = 44;
  static const double _pillRadius = 10;
  static const double _pillGlyph = 20;
  static const double _pillRampApart = 12;
  static const double _dotSize = 8;
  static const double _dotOffset = -1;
  static const double _shadowAlpha = 0.08;
  static const double _shadowBlur = 14;
  static const double _shadowLift = -4;

  /// The colours the bar is painted with: the panel's own region when it is a colour or a gradient, else the page colour (an image region has no colour
  /// to read, the page colour stands for it).
  static List<Color> get grounds {
    final region = ColorManager.navRegion;
    if (region != null && region.isRenderable && (region.type == 'color' || region.type == 'gradient')) {
      final parsed = [for (final hex in region.colors) Methods.safeHexColor(hex)].whereType<Color>().toList();
      if (parsed.isNotEmpty) return parsed;
    }
    return [AppRole.surface];
  }

  /// The lit tab: the strongest ink of the bar's own ground, black on white, white on a dark bar, whatever the panel painted it.
  static Color get lit => ColorManager.readableInk(ColorManager.inkOn(grounds.first), grounds);

  /// A tab that is not lit: the panel's quiet ink where it reads on the ground, else the grey that does.
  static Color get idle => ColorManager.readableInk(ColorManager.bottomNavInactiveColor, grounds, minRatio: 3);

  @override
  Widget build(BuildContext context) {
    final ground = grounds.first;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      // the system buttons under the bar take its colour (they were black under a light bar)
      value: SystemUiOverlayStyle(
        systemNavigationBarColor: ground,
        systemNavigationBarIconBrightness: ColorManager.inkOn(ground) == ColorMath.black ? Brightness.dark : Brightness.light,
        systemNavigationBarDividerColor: ground,
      ),
      child: _bar(),
    );
  }

  Widget _bar() {
    return Container(
      decoration: BoxDecoration(
        boxShadow: [
          BoxShadow(color: AppRole.shadow(_shadowAlpha), blurRadius: _shadowBlur, offset: const Offset(0, _shadowLift)),
        ],
      ),
      child: RegionBackground(
        descriptor: ColorManager.navRegion,
        // white as the real one (the page colour), the lit tab and its label in the strongest ink (black on white), not the accent
        fallback: (_) => ColoredBox(color: AppRole.surface),
        child: SafeArea(
          top: false,
          child: SizedBox(
            height: _barHeight.h,
            child: NavBarIconStyle(
              size: _iconSize.h,
              activeColor: lit,
              inactiveColor: idle,
              child: Row(
                children: [
                  for (final tab in tabs) _slot(tab, selected: tab.id == currentId),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _slot(NavTab tab, {required bool selected}) {
    final Widget icon = tab.prominent ? _pill(selected) : NavTabIcon(tab: tab, active: selected);
    return Expanded(
      child: GestureDetector(
        onTap: () => onTap(tab),
        behavior: HitTestBehavior.opaque,
        child: Center(
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            mainAxisSize: MainAxisSize.min,
            children: [
              _withDot(tab, icon),
              _labelGap.hBox,
              Text(
                tab.drawnLabelKey.tr(),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  color: selected ? lit : idle,
                  fontSize: _labelSize.sp,
                  fontWeight: selected ? FontWeight.w700 : FontWeight.w400,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  /// The accent running into its edge colour (the design draws the pill as a gradient); flat where the two are too alike to show one.
  static List<Color> get pillFills =>
      ColorManager.colorDistance(AppRole.accent, AppRole.primaryEdge) >= _pillRampApart ? [AppRole.accent, AppRole.primaryEdge] : [AppRole.accent];

  Widget _pill(bool selected) {
    final fills = pillFills;
    return Container(
      height: _pillHeight.h,
      width: _pillWidth.w,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: fills.length == 1 ? fills.first : null,
        gradient: fills.length == 1 ? null : LinearGradient(colors: fills),
        borderRadius: BorderRadius.circular(_pillRadius.r),
      ),
      child: Icon(selected ? Icons.add : Icons.play_arrow_rounded, color: ColorManager.readableInk(AppRole.onAccent, fills), size: _pillGlyph.sp),
    );
  }

  Widget _withDot(NavTab tab, Widget icon) {
    final unread = tab.unread;
    if (unread == null) return icon;
    return ValueListenableBuilder<int>(
      valueListenable: unread,
      child: icon,
      builder: (context, count, icon) => count <= 0
          ? icon!
          : Stack(
              clipBehavior: Clip.none,
              children: [
                icon!,
                PositionedDirectional(
                  top: _dotOffset,
                  end: _dotOffset,
                  child: Container(
                    key: const ValueKey('mico_unread_dot'),
                    height: _dotSize.h,
                    width: _dotSize.w,
                    decoration: BoxDecoration(color: AppRole.danger, shape: BoxShape.circle),
                  ),
                ),
              ],
            ),
    );
  }
}
