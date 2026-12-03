import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/core/index.dart';


class VisitorTabBar extends StatelessWidget {
  final TabController controller;
  final int usersNo;

  const VisitorTabBar(
      {super.key, required this.controller, required this.usersNo});

  @override
  Widget build(BuildContext context) {
    return AppTabBar(controller: controller, isScrollable: true, indicator: AppTabIndicator(
        radius: 20.r,
        indicatorSize: AppTabIndicatorSize.normal,
        indicatorHeight: 3,
        indicatorWidth: 30.w,
        indicatorColor: ColorManager.black,
      ), tabs: [
        TextWidget(
          di<RoomStateManager>().isInAudioRoom
              ? RoomStrings.onlineUser.tr()
              : "${RoomStrings.onlineUser.tr()} ($usersNo)",
          style: context.bodyLarge.bold.colorExt(ColorManager.black),
        ),
        TextWidget(
          di<RoomStateManager>().isInAudioRoom
              ? RoomStrings.roomManager.tr()
              : RoomStrings.liveManager.tr(),
          style: context.bodyLarge.bold.colorExt(ColorManager.black),
        ),
      ]);
  }
}
