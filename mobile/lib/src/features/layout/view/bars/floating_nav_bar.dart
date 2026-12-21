import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/nav_tab_icon.dart';

/// The floating bottom bar (`layout.bottom_bar` = floating): a glass pill spanning
/// (almost) the full width, with a center-raised circular action button
/// that sits ABOVE the pill (outside its clip) so it never gets cropped.
/// Reuses the same panel-driven [NavBarIcon]/[RegionBackground] plumbing as
/// [CompactNavBar]; only the shell styling (glass pill + raised center
/// button) differs.
class FloatingNavBar extends StatelessWidget {
  final List<NavTab> tabs;
  final String currentId;
  final ValueChanged<NavTab> onTap;

  const FloatingNavBar({
    super.key,
    required this.tabs,
    required this.currentId,
    required this.onTap,
  });

  static const double _barHeight = 66;
  static const double _centerSize = 54;
  static const double _none = 0;
  static const double _raise = 18;
  static const double _pillRadius = 32;

  @override
  Widget build(BuildContext context) {
    // The tab the owner marked `prominent` is raised into the middle of the pill; a bar without one (feature removed, switched off)
    // simply has no raised button.
    final raised = tabs.where((t) => t.prominent).firstOrNull;
    final rest = [for (final t in tabs) if (t != raised) t];
    // The raised tab's slot sits in the middle of the row.
    final middle = (rest.length + 1) ~/ 2;
    return Padding(
      padding: EdgeInsets.fromLTRB(AppSpace.md.w, _none, AppSpace.md.w, AppSpace.md.h),
      child: SafeArea(
        top: false,
        child: SizedBox(
          height: _barHeight.h + _raise.h,
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              Positioned(
                left: 0,
                right: 0,
                bottom: 0,
                child: Container(
                  height: _barHeight.h,
                  // Shadow only — no fill/border here. The rounded fill lives
                  // one level down, inside the ClipRRect, so the shadow (which
                  // must paint OUTSIDE the clipped shape) is never itself
                  // clipped.
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(_pillRadius.r),
                    boxShadow: [
                      BoxShadow(
                        color: AppRole.shadow(0.25),
                        blurRadius: 20,
                        offset: const Offset(0, 8),
                      ),
                    ],
                  ),
                  // A single ClipRRect owns the pill's rounded shape; both the
                  // fill (panel region OR the plain zujajiSurfaceDark fallback)
                  // and the icon row are clipped to it together. Previously the
                  // fill lived OUTSIDE the clip (as this Container's `color`)
                  // while only the icon row was clipped inside — since a
                  // [RegionBackground] solid/gradient fill paints a
                  // sharp-cornered rectangle, that produced two visibly
                  // overlapping layers (a rounded strip behind a square one)
                  // whenever the admin panel had a nav region configured.
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(_pillRadius.r),
                    child: RegionBackground(
                      descriptor: ColorManager.navRegion,
                      fallback: (_) =>
                          Container(color: ColorManager.bottomNavColor),
                      child: NavBarIconStyle(
                        size: 24.h,
                        activeColor: AppRole.accent,
                        // Derived from the bar's own colour, not a fixed white,
                        // so a buyer whose bar is white still sees its icons.
                        inactiveColor: ColorManager.bottomNavInactiveColor,
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.spaceAround,
                          children: [
                            for (var i = 0; i < rest.length; i++) ...[
                              if (raised != null && i == middle)
                                const Expanded(child: SizedBox.shrink()),
                              _buildNavItem(
                                tab: rest[i],
                                isSelected: rest[i].id == currentId,
                              ),
                            ],
                            if (raised != null && middle >= rest.length)
                              const Expanded(child: SizedBox.shrink()),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
              ),
              if (raised != null)
                Positioned(
                  top: 0,
                  left: 0,
                  right: 0,
                  child: Center(
                    child: _buildRaisedCenterItem(
                      tab: raised,
                      isSelected: raised.id == currentId,
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  /// The raised, pink-gradient circular center action: morphs into a
  /// TikTok-style "+" when its tab is already current. Sits outside the
  /// pill's [ClipRRect] so it is never cropped.
  Widget _buildRaisedCenterItem({
    required NavTab tab,
    required bool isSelected,
  }) {
    return GestureDetector(
      onTap: () => onTap(tab),
      behavior: HitTestBehavior.opaque,
      child: Container(
        height: _centerSize.h,
        width: _centerSize.w,
        decoration: BoxDecoration(
          gradient: LinearGradient(
            colors: [AppRole.accent, AppRole.accent],
            begin: AlignmentDirectional.topStart,
            end: AlignmentDirectional.bottomEnd,
          ),
          shape: BoxShape.circle,
          border: Border.all(color: ColorManager.background, width: 3),
          boxShadow: [
            BoxShadow(
              color: AppRole.accent.withValues(alpha: 0.45),
              blurRadius: 14,
              offset: const Offset(0, 6),
            ),
          ],
        ),
        // Only the GLYPH is panel-driven: nav-icon slot 5 (the tab) or 6 (the
        // upload "+" while it is current). A client who uploaded nothing gets
        // the same Material glyph back from [NavBarIcon.fallbackWidget].
        child: NavBarIcon(
          tabIndex: isSelected ? 6 : 5,
          isSelected: isSelected,
          singleState: isSelected,
          size: 26.sp,
          fallbackWidget: Icon(
            isSelected ? Icons.add : Icons.play_arrow_rounded,
            // The raised button is filled with the accent, so its glyph is
            // whatever stays readable on the accent - not always white.
            color: ColorManager.inkOn(AppRole.accent),
            size: 26.sp,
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
        child: Center(child: NavTabIcon(tab: tab, active: isSelected)),
      ),
    );
  }
}
