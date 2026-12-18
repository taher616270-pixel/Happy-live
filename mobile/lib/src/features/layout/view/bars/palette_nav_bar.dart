
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/theme_images.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/ui/theme_navbar_file.dart';
import 'package:general/src/core/widgets/nav_tab_icon.dart';
import 'package:general/src/core/base/nav_tab_art.dart';

/// The bottom bar of a theme (any value of `layout.bottom_bar` a theme brought pictures or a palette for): a flat bar of up to five slots, each an icon over a small label, drawn in the
/// FIXED colours of the theme chosen ([themeColors]): the bar colour, the lit tab in [ThemeColors.navOn], the idle ones in [ThemeColors.navOff]. The
/// icons are the panel's own (the same pictures every bar draws); the theme gives the surface and the inks only. A tab with something unread wears a dot.
///
/// With a bottom bar file (the one the panel uploaded for the theme, else the one the theme brought: [ThemeNavbarFile]) the bar is drawn on it, `cover`, down to the bottom edge of the
/// screen under the system buttons (edge to edge, the system navigation bar transparent); the tabs keep their inks, with a soft shadow so they read on any picture. Without a file the bar
/// is the flat colour it always was.
///
/// With no theme palette (it cannot happen while the look is chosen, but a palette that is not registered must not break the bar) it falls back to the panel's roles.
class PaletteNavBar extends StatelessWidget {
  const PaletteNavBar({super.key, required this.tabs, required this.currentId, required this.onTap, this.art = const {}});

  final List<NavTab> tabs;
  final String currentId;
  final ValueChanged<NavTab> onTap;

  /// The pictures a theme brings for some tabs, by tab id (its own drawings); a tab with none draws the icon every bar draws.
  final Map<String, NavTabArt> art;

  static const double _barHeight = 62;
  static const double _iconSize = 28;
  static const double _labelGap = 2;
  static const double _labelSize = 12;
  static const double _dotSize = 8;
  static const double _dotOffset = -1;
  static const double _shadowAlpha = 0.10;
  static const double _shadowBlur = 12;
  static const double _shadowLift = -3;
  static const double _labelShadowAlpha = 0.45;
  static const double _labelShadowBlur = 3;

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: Listenable.merge(<Listenable>[Look.changes, ThemeImages.changes, ConstantsManager.colorsNotifier]),
      builder: (context, _) {
        final brightness = AppRole.isDark ? Brightness.dark : Brightness.light;
        final c = themeColors(brightness);
        final bar = c?.navBar ?? AppRole.navBar;
        final on = c?.navOn ?? AppRole.accent;
        final off = c?.navOff ?? AppRole.navInactive;
        final source = ThemeNavbarFile.sourceNow(brightness);
        final onFile = !source.isGradient;
        final row = SafeArea(
          top: false,
          child: SizedBox(
            height: _barHeight.h,
            child: NavBarIconStyle(
              size: _iconSize.h,
              activeColor: on,
              inactiveColor: off,
              child: Row(
                children: [for (final tab in tabs) _slot(tab, selected: tab.id == currentId, on: on, off: off, onFile: onFile)],
              ),
            ),
          ),
        );
        final body = DecoratedBox(
          decoration: BoxDecoration(
            color: bar,
            boxShadow: [BoxShadow(color: AppRole.shadow(_shadowAlpha), blurRadius: _shadowBlur, offset: const Offset(0, _shadowLift))],
          ),
          child: onFile
              ? Stack(
                  children: [
                    Positioned.fill(key: const ValueKey('palette_nav_file'), child: ThemeNavbarFile.layer(context, source)),
                    row,
                  ],
                )
              : row,
        );
        return onFile ? _EdgeToEdge(child: body) : body;
      },
    );
  }

  /// The system buttons under a bar that wears a file are the file's own: the screen is drawn to its bottom edge and the navigation bar is transparent.
  static SystemUiOverlayStyle get edgeToEdgeStyle => const SystemUiOverlayStyle(
        systemNavigationBarColor: Colors.transparent,
        systemNavigationBarDividerColor: Colors.transparent,
        systemNavigationBarContrastEnforced: false,
      );

  Widget _slot(NavTab tab, {required bool selected, required Color on, required Color off, required bool onFile}) {
    return Expanded(
      child: GestureDetector(
        onTap: () => onTap(tab),
        behavior: HitTestBehavior.opaque,
        child: Center(
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            mainAxisSize: MainAxisSize.min,
            children: [
              _withDot(tab, _icon(tab, selected)),
              _labelGap.hBox,
              Text(
                tab.drawnLabelKey.tr(),
                key: ValueKey('palette_nav_label_${tab.id}'),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  color: selected ? on : off,
                  fontSize: _labelSize.sp,
                  fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                  shadows: onFile ? [Shadow(color: AppRole.shadow(_labelShadowAlpha), blurRadius: _labelShadowBlur)] : null,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _icon(NavTab tab, bool selected) {
    final own = NavTabIcon(tab: tab, active: selected);
    final picture = art[tab.id];
    if (picture == null) return own;
    final path = selected ? picture.active : picture.inactive;
    if (path == null) return own;
    return Image.asset(
      path,
      key: ValueKey('palette_nav_art_${tab.id}'),
      width: _iconSize.h,
      height: _iconSize.h,
      fit: BoxFit.contain,
      errorBuilder: (_, __, ___) => own,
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
                    key: const ValueKey('palette_unread_dot'),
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

/// Draws the screen under the system navigation bar while the bar wears a file, and gives the old mode back when the bar goes.
class _EdgeToEdge extends StatefulWidget {
  const _EdgeToEdge({required this.child});

  final Widget child;

  @override
  State<_EdgeToEdge> createState() => _EdgeToEdgeState();
}

class _EdgeToEdgeState extends State<_EdgeToEdge> {
  @override
  void initState() {
    super.initState();
    SystemChrome.setEnabledSystemUIMode(SystemUiMode.edgeToEdge);
  }

  @override
  void dispose() {
    SystemChrome.setEnabledSystemUIMode(SystemUiMode.manual, overlays: SystemUiOverlay.values);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AnnotatedRegion<SystemUiOverlayStyle>(value: PaletteNavBar.edgeToEdgeStyle, child: widget.child);
}
