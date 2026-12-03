import 'dart:ui' show Brightness;

import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/nav_tab_icon.dart';
import 'package:general/src/core/base/nav_tab_art.dart';

/// The bottom bar of the gift themes Nuo and Snapy (`layout.bottom_bar` = `nuo` / `snapy`): a flat bar of up to five slots, each an icon over a small label, drawn in the
/// FIXED colours of the theme chosen ([themeColors], DESIGN.md 1.3 and item 0): the bar colour, the lit tab in [ThemeColors.navOn], the idle ones in [ThemeColors.navOff]. The
/// icons are the panel's own (the same pictures every bar draws); the theme gives the surface and the inks only. A tab with something unread wears a dot.
///
/// With no theme palette (it cannot happen while the look is chosen, but a palette that is not registered must not break the bar) it falls back to the panel's roles.
class PaletteNavBar extends StatelessWidget {
  const PaletteNavBar({super.key, required this.tabs, required this.currentId, required this.onTap, this.art = const {}});

  final List<NavTab> tabs;
  final String currentId;
  final ValueChanged<NavTab> onTap;

  /// The pictures a theme brings for some tabs, by tab id (Naddy Star's own); a tab with none draws the icon every bar draws.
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

  @override
  Widget build(BuildContext context) {
    final c = themeColors(ColorManager.palette.isDark ? Brightness.dark : Brightness.light);
    final bar = c?.navBar ?? ColorManager.bottomNavColor;
    final on = c?.navOn ?? AppRole.accent;
    final off = c?.navOff ?? ColorManager.bottomNavInactiveColor;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: bar,
        boxShadow: [BoxShadow(color: AppRole.shadow(_shadowAlpha), blurRadius: _shadowBlur, offset: const Offset(0, _shadowLift))],
      ),
      child: SafeArea(
        top: false,
        child: SizedBox(
          height: _barHeight.h,
          child: NavBarIconStyle(
            size: _iconSize.h,
            activeColor: on,
            inactiveColor: off,
            child: Row(
              children: [for (final tab in tabs) _slot(tab, selected: tab.id == currentId, on: on, off: off)],
            ),
          ),
        ),
      ),
    );
  }

  Widget _slot(NavTab tab, {required bool selected, required Color on, required Color off}) {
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
                style: TextStyle(color: selected ? on : off, fontSize: _labelSize.sp, fontWeight: selected ? FontWeight.w700 : FontWeight.w500),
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
