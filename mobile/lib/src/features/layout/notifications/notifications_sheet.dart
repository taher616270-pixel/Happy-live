import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/notifications/system_message_tile.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';

/// How many of the latest messages the sheet draws; the whole list is one tap away.
const int notificationsSheetLimit = 10;

/// The latest system messages in a sheet over [context]. Opening one shows it in full; "All notifications" opens the page.
Future<void> showNotificationsSheet(BuildContext context) {
  final source = SystemMessagesSources.current;
  source.load(showLoading: !source.snapshot.value.state.isLoaded);
  // Opening the sheet is seeing them: the badge clears now, here and at the server.
  source.markAllRead();
  return showAppNotificationsSheet(
    context,
    body: ValueListenableBuilder<SystemMessagesSnapshot>(
      valueListenable: source.snapshot,
      builder: (sheetContext, snapshot, _) => AppNotificationsSheet(
        reqState: snapshot.state,
        onRetry: () => source.load(showLoading: false),
        onSeeAll: () {
          Navigator.pop(sheetContext);
          Navigator.pushNamed(context, Routes.notificationScreen);
        },
        tiles: [
          for (final line in snapshot.lines.where((l) => l.isShown).take(notificationsSheetLimit))
            systemMessageTile(line, onTap: () {
              Navigator.pop(sheetContext);
              openSystemMessage(context, line: line);
            }),
        ],
      ),
    ),
  );
}
