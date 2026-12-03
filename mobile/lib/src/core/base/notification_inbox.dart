import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// One row of the notifications inbox, as a feature that handles its kind sees it.
@immutable
class InboxItem {
  const InboxItem({
    required this.id,
    required this.kind,
    this.title = '',
    this.content = '',
    this.payload = const <String, dynamic>{},
  });

  /// The server's id of the message.
  final int id;

  /// The notification kind the server tagged the row with (`profile.friend_request`, say).
  final String kind;
  final String title;
  final String content;

  /// What the server sent along with the row (the ids the feature needs to act on it).
  final Map<String, dynamic> payload;
}

/// A button on an inbox row ("Accept"). [run] does the work; its [ActionOutcome]
/// decides what the row does next: done = the buttons go and the inbox reloads,
/// failed = the message is toasted and the buttons stay.
class InboxAction {
  const InboxAction({required this.id, required this.label, required this.run, this.when});

  final String id;

  /// Worded now, so a language change shows on the next draw.
  final String Function() label;
  final Future<ActionOutcome> Function(InboxItem item) run;

  /// Whether the button is wanted for this row (a request already answered has none). Null = always.
  final bool Function(InboxItem item)? when;
}

/// What a row of one kind does in the notifications inbox: where a tap goes
/// (the feature's own page instead of the message in full) and the buttons it
/// carries in the row. A kind nobody registers keeps opening the message.
class InboxRoute implements SlotEntry {
  const InboxRoute({
    required this.id,
    required this.open,
    this.actions = const <InboxAction>[],
    this.feature,
    this.order = 0,
  });

  /// The kind this handles. Unique.
  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  final void Function(NavigatorState navigator, InboxItem item) open;

  /// Shown in the row, in this order. None = the row only opens the page.
  final List<InboxAction> actions;
}

final SlotRegistry<InboxRoute> inboxRoutes = SlotRegistry<InboxRoute>('notifications.routes');

/// The route registered for [kind] that is open now, or null.
InboxRoute? inboxRouteFor(String kind, {int? appBuild}) {
  if (kind.isEmpty) return null;
  for (final route in inboxRoutes.visible(appBuild: appBuild)) {
    if (route.id == kind) return route;
  }
  return null;
}

/// Rows whose buttons were pressed and succeeded in this session, so the
/// buttons stay gone even before the reloaded inbox says so.
abstract final class InboxHandled {
  static final Set<int> _ids = <int>{};

  static bool has(int id) => _ids.contains(id);

  static void add(int id) => _ids.add(id);

  @visibleForTesting
  static void clear() => _ids.clear();
}
