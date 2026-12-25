import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';

/// What a rooms list of the home shows while it has no room: the failure and its retry when the request failed, "no rooms" otherwise. A pull
/// down asks again on both.
class HomeRoomsEmpty extends StatelessWidget {
  const HomeRoomsEmpty({super.key, required this.reqState, required this.onRetry, this.color});

  final RequestState reqState;
  final VoidCallback onRetry;

  /// The ink of the "no rooms" panel (null: the theme's secondary text).
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final ink = color ?? AppRole.textSecondary;
    return AppPullable(
      onRefresh: () async => onRetry(),
      child: reqState.isError || reqState.isOffline
          ? AppErrorView(offline: reqState.isOffline, onRetry: onRetry)
          : Center(
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Icon(Icons.nights_stay_outlined, color: ink, size: 60.h),
                  AppSpace.lg.hBox,
                  Text(HomeLooksStrings.roomsEmptyLabel.tr(), style: TextStyle(color: ink, fontSize: 16.sp)),
                ],
              ),
            ),
    );
  }
}
