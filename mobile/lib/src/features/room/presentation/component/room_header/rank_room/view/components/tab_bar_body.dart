part of 'package:general/src/features/room/presentation/component/room_header/rank_room/view/rank_room_page.dart';

class _TabBarBody extends StatelessWidget {
  final TabController controller;
  final int index;
  const _TabBarBody({required this.controller, required this.index});

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 40.h,
      margin: context.paddingSymmetric(horizontal: 20),
      padding: context.paddingSymmetric(vertical: 3, horizontal: 3),
      decoration: BoxDecoration(
        color: ColorManager.black.withValues(alpha: (0.15 )),
        borderRadius: 30.radius,
        //border: Border.all(color: ColorManager.white,width: 0.3),
      ),
      child: AppTabBar(controller: controller, isScrollable: false, activeStyle: context.bodyLarge.size(15).bold.colorExt(
              ColorManager.blackColor,
            ), inactiveStyle: context.bodyLarge.size(15).w600.colorExt(
              ColorManager.white.withValues(alpha: (0.7 )),
            ), indicator: BoxDecoration(
          borderRadius: 30.radius,
          color: ColorManager.white
        ), tabs: [
          Text(RoomStrings.daily.tr()),
          Text(RoomStrings.weekly.tr()),
          Text(RoomStrings.monthly.tr()),
        ]),
    );
  }
}
