import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/nav_tab_icon.dart';

/// The classic bottom bar (`layout.bottom_bar` = classic, the default): the tabs with their labels under the icons.
/// [showLabels] false is the icons-only look.
class ClassicNavBar extends StatelessWidget {
  const ClassicNavBar({
    super.key,
    required this.tabs,
    required this.index,
    required this.onTap,
    this.showLabels = true,
  });

  final List<NavTab> tabs;
  final int index;
  final ValueChanged<NavTab> onTap;
  final bool showLabels;

  @override
  Widget build(BuildContext context) {
    return Container(
      // The bar is as tall as its tabs. The gesture-area inset is added once, below, and taken off the bar's own MediaQuery
      // (BottomNavigationBar adds the inset itself): it used to be added by the fixed height, by the padding and by the bar.
      width: ScreenUtil().screenWidth,
      decoration: BoxDecoration(
        border: Border(
          top: BorderSide(width: 0.2, color: AppRole.borderStrong),
        ),
      ),
      // Panel-driven nav region background when present;
      // otherwise the legacy single-color derived gradient
      // so existing apps look identical.
      child: RegionBackground(
        descriptor: ColorManager.navRegion,
        fallback: (_) => DecoratedBox(
          decoration: BoxDecoration(
            gradient: GradientHelper.buildGradientFromBottomColor(
              ColorManager.bottomNavColor,
            ),
          ),
        ),
        child: Padding(
          padding: EdgeInsets.only(bottom: MediaQuery.paddingOf(context).bottom),
          child: MediaQuery.removePadding(
            context: context,
            removeBottom: true,
            child: BottomNavigationBar(
              items: [
                for (final tab in tabs)
                  BottomNavigationBarItem(
                    icon: NavTabIcon(tab: tab, active: false),
                    activeIcon: NavTabIcon(tab: tab, active: true),
                    label: tab.drawnLabelKey.tr(),
                  ),
              ],
              backgroundColor: ColorManager.transparent,
              currentIndex: index,
              type: BottomNavigationBarType.fixed,
              onTap: (i) => onTap(tabs[i]),
              elevation: 0,
              selectedLabelStyle: context.bodyMedium.size(11).w500.colorExt(ColorManager.bottomNavActiveColor),
              showSelectedLabels: showLabels,
              showUnselectedLabels: showLabels,
              selectedItemColor: ColorManager.bottomNavActiveColor,
              // Two bugs in one expression. The literal white hid every other tab on
              // any bar that is not dark — a buyer's bar can be white now. And the
              // `..withValues` was a CASCADE, so the alpha it looks like it applies was
              // thrown away and the colour went out at full strength.
              unselectedItemColor: ColorManager.bottomNavInactiveColor,
              unselectedLabelStyle: context.bodyMedium.size(11).w500.colorExt(ColorManager.bottomNavInactiveColor),
            ),
          ),
        ),
      ),
    );
  }
}
