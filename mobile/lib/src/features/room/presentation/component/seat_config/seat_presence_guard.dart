import 'package:flutter/widgets.dart';

/// A seat is drawn for someone only while that person is still in the room.
///
/// The kit takes the seat grid from the server's `_seat_update`, and the server clears a leaver's seat from the SFU's leave webhook. The kit's own
/// participant list drops the leaver the instant the connection event comes. When the seat push is late or lost, the list is right and the seat
/// still shows the leaver (the owner's seat 0 too). This guard asks the list, which is already right, and draws [empty] for anyone who is not in it.
///
/// [participants] is the room's current ids and [changes] each new list. An empty list means "not read yet" (a joiner before the first sync), and
/// then nobody is hidden. [selfId] is never hidden.
class SeatPresenceGuard extends StatelessWidget {
  const SeatPresenceGuard({
    super.key,
    required this.userId,
    required this.selfId,
    required this.participants,
    required this.changes,
    required this.occupied,
    required this.empty,
  });

  final String userId;
  final String? selfId;
  final Iterable<String> Function() participants;
  final Stream<Iterable<String>> changes;
  final Widget Function() occupied;
  final Widget Function() empty;

  static bool isGone(String userId, String? selfId, Iterable<String> ids) {
    if (userId == selfId) return false;
    final list = ids.toList();
    if (list.isEmpty) return false;
    return !list.contains(userId);
  }

  @override
  Widget build(BuildContext context) {
    return StreamBuilder<Iterable<String>>(
      stream: changes,
      initialData: participants(),
      builder: (context, snap) => isGone(userId, selfId, snap.data ?? const []) ? empty() : occupied(),
    );
  }
}
