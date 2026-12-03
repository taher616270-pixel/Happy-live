import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/nav_tab_icon.dart';

/// The compact bottom bar (`layout.bottom_bar` = compact): a 65-high bar with small labels.
/// Draws whatever tabs the shell gives it (each feature's own icon through
/// [NavTabIcon]); only the bar's look - height, region background, icon size,
/// label style - belongs to this look.
class CompactNavBar extends StatelessWidget {
  final List<NavTab> tabs;
  final String currentId;
  final ValueChanged<NavTab> onTap;

  const CompactNavBar({
    super.key,
    required this.tabs,
    required this.currentId,
    required this.onTap,
  });

  static const double _barHeight = 65;
  static const double _iconSize = 26;
  static const double _labelGap = 3;
  static const double _labelSize = 10;
  static const double _borderWidth = 0.2;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: _barHeight.h,
      decoration: BoxDecoration(
        border: Border(
          top: BorderSide(width: _borderWidth, color: AppRole.borderStrong),
        ),
      ),
      // Panel-driven nav region background when present; otherwise the legacy
      // single-color derived gradient so existing clients look identical.
      child: RegionBackground(
        descriptor: ColorManager.navRegion,
        fallback: (_) => DecoratedBox(
          decoration: BoxDecoration(
            gradient: GradientHelper.buildGradientFromBottomColor(
              ColorManager.bottomNavColor,
            ),
          ),
        ),
        child: SafeArea(
          top: false,
          child: NavBarIconStyle(
            size: _iconSize.h,
            child: Row(
              children: [
                for (final tab in tabs)
                  _buildNavItem(tab: tab, isSelected: tab.id == currentId),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildNavItem({required NavTab tab, required bool isSelected}) {
    return Expanded(
      child: GestureDetector(
        onTap: () => onTap(tab),
        behavior: HitTestBehavior.opaque,
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            NavTabIcon(tab: tab, active: isSelected),
            _labelGap.hBox,
            Text(
              tab.drawnLabelKey.tr(),
              style: TextStyle(
                color: isSelected
                    ? ColorManager.bottomNavActiveColor
                    : ColorManager.bottomNavInactiveColor,
                fontSize: _labelSize.sp,
                fontWeight: isSelected ? FontWeight.w600 : FontWeight.w400,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
