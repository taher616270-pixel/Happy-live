import 'package:general/src/core/index.dart';

/// Opens the notifications sheet: [body] is an [AppNotificationsSheet] (usually inside a builder that follows the
/// source of the notifications). It takes most of the screen height so the list has room.
Future<void> showAppNotificationsSheet(BuildContext context, {required Widget body}) {
  return showAppBottomSheet<void>(
    context,
    title: StringManager.notificationInbox,
    height: MediaQuery.sizeOf(context).height * 0.7,
    child: body,
  );
}

/// The body of the notifications sheet: the [tiles] ([AppNotificationTile]) under the state of the request, and at
/// the end a row that opens the whole list ([onSeeAll]).
class AppNotificationsSheet extends StatelessWidget {
  const AppNotificationsSheet({
    super.key,
    required this.reqState,
    required this.tiles,
    required this.onSeeAll,
    this.onRetry,
  });

  final RequestState reqState;
  final List<Widget> tiles;
  final VoidCallback onSeeAll;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Expanded(
          child: AppAsyncView(
            reqState: reqState,
            title: StringManager.noAlerts,
            subTitle: StringManager.emptyNotifications,
            onTap: onRetry,
            child: ListView.separated(
              padding: EdgeInsets.zero,
              itemCount: tiles.length,
              separatorBuilder: (_, __) => const AppDivider(),
              itemBuilder: (_, i) => tiles[i],
            ),
          ),
        ),
        const AppDivider(),
        AppListRow(
          key: const ValueKey('notifications_see_all'),
          icon: Icons.notifications_none,
          title: StringManager.allNotifications.tr(),
          onTap: onSeeAll,
        ),
      ],
    );
  }
}
