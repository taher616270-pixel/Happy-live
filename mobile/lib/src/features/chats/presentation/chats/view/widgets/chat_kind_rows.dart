import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/api.dart';
import 'package:general/src/features/chats/chat_row_actions.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/chat_row_selection.dart';
import 'package:general/src/features/chats/data/engine/chat_repository.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/room_to_conversation_mapper.dart';

/// The conversations of one kind (`channel`, `group`) as plain rows that sit inside a page's own scroll, each drawn by the add-on that owns
/// the kind through [chatRowRendererSlot]. It says [empty] when there are none. The page it sits in refreshes the rooms.
class ChatKindRows extends StatefulWidget {
  const ChatKindRows({super.key, required this.kind, required this.empty, this.emptyBuilder});

  final String kind;

  /// Already translated.
  final String Function() empty;

  /// What says there are none, when the add-on draws it itself (words and a way forward); [empty] otherwise.
  final Widget Function(BuildContext context)? emptyBuilder;

  @override
  State<ChatKindRows> createState() => _ChatKindRowsState();
}

class _ChatKindRowsState extends State<ChatKindRows> {
  Stream<List<RoomWithLast>>? _rooms;
  final int _myId = MyDataModel.getInstance().id ?? 0;

  @override
  void initState() {
    super.initState();
    if (di.isRegistered<ChatRepository>()) _rooms = di<ChatRepository>().watchRooms();
  }

  @override
  Widget build(BuildContext context) {
    final rooms = _rooms;
    if (rooms == null) return const SizedBox.shrink();
    return StreamBuilder<List<RoomWithLast>>(
      stream: rooms,
      builder: (context, snapshot) {
        final selection = ChatSelectionScope.maybeOf(context);
        final rows = [for (final r in snapshot.data ?? const <RoomWithLast>[]) if (r.room.type.name == widget.kind) r];
        final renderer = chatRowRendererSlot.entryFor(widget.kind)?.builder;
        if (renderer == null) return const SizedBox.shrink();
        if (rows.isEmpty) {
          if (snapshot.connectionState == ConnectionState.waiting) return const SizedBox.shrink();
          if (widget.emptyBuilder != null) return widget.emptyBuilder!(context);
          return SizedBox(height: AppEmptyState.compactBelow.h / 2, child: AppEmptyState(title: widget.empty()));
        }
        return Column(
          children: [
            for (final row in rows)
              renderer.build(
                context,
                row,
                timeLabel: RoomToConversationMapper.timeLabel(row),
                subtitle: RoomToConversationMapper.groupPreview(row, myId: _myId),
                isPinned: row.room.pinnedAt != null,
                selected: selection?.has(row.room.localId) ?? false,
                onTap: selection != null && selection.selecting ? () => selection.toggle(row.room.localId) : null,
                onLongPress: selection != null ? () => selection.toggle(row.room.localId) : () => ChatRowActions.showPin(context, row),
              ),
          ],
        );
      },
    );
  }
}
