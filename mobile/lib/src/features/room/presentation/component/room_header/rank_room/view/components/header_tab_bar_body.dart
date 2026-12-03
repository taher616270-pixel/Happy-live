part of 'package:general/src/features/room/presentation/component/room_header/rank_room/view/rank_room_page.dart';

class _HeaderTabBarBody extends StatelessWidget {
  final TabController controller;

  const _HeaderTabBarBody({required this.controller});

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: ScreenUtil().screenWidth,
      child: Padding(
        padding: context.paddingSymmetric(horizontal: 5),
        child: AppTabBar(controller: controller, indicator: AppTabIndicator(
            indicatorColor: ColorManager.white,
            indicatorWidth: 17.0.w,
            indicatorHeight: 4.h,
            radius: 20,
          ), activeStyle: context.bodyLarge.bold.colorExt(PinnedColors.textPrimary), inactiveStyle: context.bodyLarge.w600
              .colorExt(PinnedColors.textPrimary.withValues(alpha: (0.6 ))), tabs: [
            Tab(text: RoomStrings.wealth.tr()),
            Tab(text: RoomStrings.charm.tr())
          ]),
      ),
    );
  }
}
