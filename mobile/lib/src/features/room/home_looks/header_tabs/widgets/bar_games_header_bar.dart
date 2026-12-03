import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/home_actions_row.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/home_looks/shared/themed_home_page.dart';

class BarGamesHeaderBar extends StatelessWidget {
  final TabController controller;
  final HomeBloc bloc;

  const BarGamesHeaderBar({
    super.key,
    required this.controller,
    required this.bloc,
  });

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingOnly(top: 5, bottom: 5),
      child: Directionality(
        textDirection: TextDirection.ltr,
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            // Header actions features registered: start a live (the camera,
            // far left) and the ranking trophy.
            HomeActionsRow(
              color: ColorManager.iconColor,
              size: 30.h,
              glyphs: {
                // the plus opens the user's own room; the live camera is the broadcast page's (owner 11-29: two icons, two pages)
                'start_live': (color, size) => Padding(
                      padding: context.paddingSymmetric(horizontal: 4),
                      child: Icon(Icons.add_circle_outline, color: color, size: size),
                    ),
              },
            ),

            // Search icon (moved to where the camera used to be)
            IconButton(
              onPressed: () =>
                  Navigator.pushNamed(context, Routes.searchScreen),
              icon: Icon(
                Icons.search,
                color: ColorManager.iconColor,
                size: 30.h,
              ),
              iconSize: 30.h,
            ),
            10.horizontalSpace,

            // Tab bar — wrapped RTL so the Arabic tabs start from the far
            // right (ذو صلة on the right, تريند in the middle = default,
            // اكتشاف on the left). The tab LIST order is kept unchanged so the
            // parent TabController index mapping stays valid.
            Expanded(
              child: Directionality(
                textDirection: TextDirection.rtl,
                child: AppTabBar(
                  controller: controller,
                  isScrollable: true,
                  // The row also holds two 30 dp icons: with the kit's 16 each side the four tabs (Discover, Live, Trending, Related) are wider than
                  // what is left of a phone, and the strip opened with its first tab cut. 8 keeps them all inside.
                  labelPadding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
                  indicator: AppTabIndicator(
                    indicatorGradient: LinearGradient(
                      colors: HomeLooksColors.ctaRamp(),
                    ),
                    indicatorWidth: 17.0.w,
                    indicatorHeight: 4.h,
                    radius: 20.r,
                  ),
                  activeColor: ColorManager.headerColor,
                  inactiveColor: ColorManager.secondaryText,
                  inactiveStyle: TextStyle(
                    fontSize: 16.sp,
                    fontWeight: FontWeight.w400,
                    color: ColorManager.secondaryText,
                  ),
                  activeStyle: TextStyle(
                    fontSize: 20.sp,
                    fontWeight: FontWeight.w600,
                    color: ColorManager.headerColor,
                  ),
                  // Live<->Discover swapped per owner request. Live (index 2)
                  // is present only when live is enabled; Discover is always
                  // last. The list is [ThemedHomePage.tabLabels] so the labels
                  // cannot drift from the index maths that reads them.
                  tabs: [
                    for (final label in ThemedHomePage.tabLabels) Text(label),
                  ],
                ),
              ),
            ),
            // Asri logo
            10.horizontalSpace,
          ],
        ),
      ),
    );
  }
}
