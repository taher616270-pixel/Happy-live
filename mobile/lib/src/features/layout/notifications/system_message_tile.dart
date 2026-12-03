import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/notifications/notification_detail_screen.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';

/// What the inbox hands a feature about [line].
InboxItem inboxItemOf(SystemMessageLine line) => InboxItem(
      id: line.id,
      kind: line.kind,
      title: line.title,
      content: line.content,
      payload: line.payload,
    );

/// The row of one system message, the same on the notifications page and in the notifications sheet. A kind a feature
/// registered ([inboxRoutes]) carries that feature's buttons in the row.
AppNotificationTile systemMessageTile(SystemMessageLine line, {required VoidCallback onTap}) {
  final at = line.createdAt;
  final route = inboxRouteFor(line.kind);
  return AppNotificationTile(
    title: line.title,
    body: line.content,
    time: at != null ? appTimeAgo(at) : line.created,
    unread: !line.isRead,
    onTap: onTap,
    actions: route == null || InboxHandled.has(line.id) ? const <Widget>[] : [InboxActionButtons(item: inboxItemOf(line), route: route)],
  );
}

/// The buttons of a row; a press shows the button busy, then the outcome decides: done hides them and reloads the inbox,
/// failed toasts the reason and keeps them.
class InboxActionButtons extends StatefulWidget {
  const InboxActionButtons({super.key, required this.item, required this.route});

  final InboxItem item;
  final InboxRoute route;

  @override
  State<InboxActionButtons> createState() => _InboxActionButtonsState();
}

class _InboxActionButtonsState extends State<InboxActionButtons> {
  String? _busy;
  bool _done = false;

  Future<void> _press(InboxAction action) async {
    if (_busy != null) return;
    setState(() => _busy = action.id);
    ActionOutcome outcome;
    try {
      outcome = await action.run(widget.item);
    } catch (e) {
      outcome = ActionOutcome.failed('$e');
    }
    if (outcome.ok) {
      InboxHandled.add(widget.item.id);
      SystemMessagesSources.current.load(showLoading: false);
    }
    if (!mounted) return;
    if (!outcome.ok && !outcome.unavailable && (outcome.error ?? '').isNotEmpty) {
      AppToast.show(context, outcome.error!, tone: AppToastTone.danger);
    }
    setState(() {
      _busy = null;
      _done = outcome.ok;
    });
  }

  @override
  Widget build(BuildContext context) {
    if (_done) return const SizedBox.shrink();
    final shown = [for (final a in widget.route.actions) if (a.when?.call(widget.item) ?? true) a];
    return Wrap(
      spacing: AppSpace.sm.w,
      children: [
        for (var i = 0; i < shown.length; i++)
          AppButton(
            key: ValueKey('inbox_action_${shown[i].id}'),
            label: shown[i].label(),
            expand: false,
            size: AppButtonSize.sm,
            variant: i == 0 ? AppButtonVariant.primary : AppButtonVariant.secondary,
            isLoading: _busy == shown[i].id,
            onPressed: _busy == null ? () => _press(shown[i]) : null,
          ),
      ],
    );
  }
}

/// Opens one message over whatever is on screen: the page of the feature that registered its kind ([inboxRoutes]), else the message in
/// full. Give [line] when the list has it, or [id] to fetch it.
void openSystemMessage(BuildContext context, {SystemMessageLine? line, int? id}) {
  final route = line == null ? null : inboxRouteFor(line.kind);
  if (line != null && route != null) {
    if (line.id != 0) SystemMessagesSources.current.markOpened(line.id).catchError((_) {});
    route.open(Navigator.of(context), inboxItemOf(line));
    return;
  }
  Navigator.of(context).push(MaterialPageRoute<void>(
    builder: (_) => NotificationDetailScreen(line: line, id: id),
  ));
}
