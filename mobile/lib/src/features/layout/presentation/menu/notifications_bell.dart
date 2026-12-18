import 'package:general/src/core/base/profile_header_action.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/notifications/notifications_sheet.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';

/// The bell beside the user's name on the menu page, in the header-action registry: every page that draws
/// the actions (the default page, a page that replaces it) shows it, and it opens the latest notifications
/// in a sheet from the bottom.
final ProfileHeaderAction notificationsBellAction = ProfileHeaderAction(
  id: 'notifications_bell',
  order: 100,
  builder: (_) => const NotificationsBell(),
);

/// Opens the latest notifications in a sheet; the dot on it counts the unread ones.
class NotificationsBell extends StatelessWidget {
  const NotificationsBell({super.key});

  @override
  Widget build(BuildContext context) {
    return Stack(
      clipBehavior: Clip.none,
      children: [
        AppIconButton(
          key: const ValueKey('me_notifications_bell'),
          onPressed: () => showNotificationsSheet(context),
          icon: Icons.notifications_none,
          semanticLabel: StringManager.notifications.tr(),
        ),
        PositionedDirectional(
          top: 0,
          end: 0,
          child: IgnorePointer(
            child: ValueListenableBuilder<int>(
              valueListenable: SystemMessagesUnread.shared,
              builder: (_, count, __) =>
                  AppCountDot(key: const ValueKey('me_notifications_count'), count: count),
            ),
          ),
        ),
      ],
    );
  }
}
