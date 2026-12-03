import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/chats_end_points.dart';
import 'package:general/src/features/chats/data/engine/chat_repository.dart';
import 'package:general/src/features/chats/data/local/app_database.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart';

/// The conversations a forward can go to: every one-to-one chat and group, and a channel only where I may post.
bool canForwardTo(Room room) {
  switch (room.type) {
    case RoomType.dm:
      return room.peerUserId != null;
    case RoomType.group:
      return (room.groupId ?? 0) > 0;
    case RoomType.channel:
      return (room.groupId ?? 0) > 0 && (room.myRole == 'owner' || room.myRole == 'admin');
  }
}

/// The conversations to offer: those a forward can go to, filtered by what was typed in the search box (a part of the title,
/// any case). All of them are searched, so a chat far down the list is reachable.
List<RoomWithLast> forwardableRooms(Iterable<RoomWithLast> rooms, String query) {
  final q = query.trim().toLowerCase();
  return [
    for (final r in rooms)
      if (canForwardTo(r.room) && (q.isEmpty || (r.room.title ?? '').toLowerCase().contains(q))) r,
  ];
}

/// Sends the messages (by their server ids, in order) to each chosen conversation through the outbox, so a forward waits for the
/// network like any send. Returns how many copies were queued.
Future<int> forwardMessages(ChatRepository repository, List<int> messageIds, Iterable<Room> targets) async {
  var queued = 0;
  for (final room in targets) {
    if (!canForwardTo(room)) continue;
    final path = room.type == RoomType.dm
        ? null
        : room.type == RoomType.channel
            ? ChatsEndPoints.channelSendMessage(room.groupId!)
            : ChatsEndPoints.groupSendMessage(room.groupId!);
    for (final id in messageIds) {
      final sent = await repository.forward(
        sourceServerMessageId: id,
        roomLocalId: room.localId,
        peerUserId: room.peerUserId,
        sendPath: path,
      );
      if (sent != null) queued++;
    }
  }
  return queued;
}

/// WhatsApp's "Forward to": a list of conversations to tick (one or more), then send.
class ChatForwardSheet {
  static const int maxChats = 5;

  /// Opens the picker; true once the forward is queued.
  static Future<bool> show(BuildContext context, List<int> messageIds) async {
    final done = await showAppBottomSheet<bool>(context, bare: true, child: _ForwardBody(messageIds: messageIds));
    return done == true;
  }
}

class _ForwardBody extends StatefulWidget {
  const _ForwardBody({required this.messageIds});

  final List<int> messageIds;

  @override
  State<_ForwardBody> createState() => _ForwardBodyState();
}

class _ForwardBodyState extends State<_ForwardBody> {
  final Set<int> _selected = {};
  bool _sending = false;
  String _query = '';

  void _toggle(Room room) {
    setState(() {
      if (_selected.contains(room.localId)) {
        _selected.remove(room.localId);
      } else if (_selected.length >= ChatForwardSheet.maxChats) {
        AppToast.error(context, ChatStrings.maxFiveChats.tr());
      } else {
        _selected.add(room.localId);
      }
    });
  }

  Future<void> _send(List<RoomWithLast> rooms) async {
    if (_selected.isEmpty || _sending) return;
    setState(() => _sending = true);
    final chosen = [for (final r in rooms) if (_selected.contains(r.room.localId)) r.room];
    var queued = 0;
    try {
      queued = await forwardMessages(di<ChatRepository>(), widget.messageIds, chosen);
    } catch (_) {
      queued = 0;
    }
    if (!mounted) return;
    if (queued == 0) {
      setState(() => _sending = false);
      AppToast.error(context, StringManager.someThingWrong.tr());
      return;
    }
    AppToast.success(context, StringManager.success.tr());
    Navigator.pop(context, true);
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      height: MediaQuery.of(context).size.height * 0.62,
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.sheet.r))),
      child: Stack(
        children: [
          Positioned.fill(child: ColoredBox(color: AppRole.surface)),
          Padding(
            padding: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.sm.h, AppSpace.lg.w, AppSpace.lg.h),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Center(
                  child: Container(
                    width: 40,
                    height: 4,
                    decoration: BoxDecoration(
                      color: AppRole.textSecondary.withValues(alpha: 0.4),
                      borderRadius: BorderRadius.circular(AppSpace.xs),
                    ),
                  ),
                ),
                AppSpace.md.hBox,
                Row(
                  children: [
                    Text(ChatStrings.forwardTo.tr(), style: context.bodyLarge.bold.colorExt(AppRole.textPrimary)),
                    const Spacer(),
                    if (_selected.isNotEmpty)
                      Text('${_selected.length}/${ChatForwardSheet.maxChats}', style: context.bodyMedium.colorExt(AppRole.accentText)),
                  ],
                ),
                AppSpace.xs.hBox,
                AppSearchField(key: const ValueKey('forward_search'), onChanged: (v) => setState(() => _query = v)),
                AppSpace.xs.hBox,
                Expanded(
                  child: StreamBuilder<List<RoomWithLast>>(
                    stream: di<RoomsDao>().watchRoomsWithLast(),
                    builder: (context, snapshot) {
                      final all = snapshot.data ?? const <RoomWithLast>[];
                      final rooms = forwardableRooms(all, _query);
                      if (rooms.isEmpty) {
                        return Center(child: Text(ChatStrings.noChats.tr(), style: context.bodyMedium.colorExt(AppRole.textSecondary)));
                      }
                      return Column(
                        children: [
                          Expanded(
                            child: ListView.builder(
                              itemCount: rooms.length,
                              itemBuilder: (context, i) {
                                final room = rooms[i].room;
                                final selected = _selected.contains(room.localId);
                                return InkWell(
                                  key: ValueKey('forward_row_${room.localId}'),
                                  onTap: () => _toggle(room),
                                  child: Padding(
                                    padding: EdgeInsets.symmetric(vertical: AppSpace.xs.h),
                                    child: Row(
                                      children: [
                                        UserImage(image: room.avatarUrl ?? '', displayName: room.title ?? '', imageSize: AppSize.avatarSm.h),
                                        AppSpace.md.wBox,
                                        Expanded(
                                          child: Column(
                                            crossAxisAlignment: CrossAxisAlignment.start,
                                            children: [
                                              Text(
                                                room.title ?? '',
                                                maxLines: 1,
                                                overflow: TextOverflow.ellipsis,
                                                style: context.bodyMedium.w600.colorExt(AppRole.textPrimary),
                                              ),
                                              if (room.type != RoomType.dm)
                                                Text(
                                                  (room.type == RoomType.channel ? ChatStrings.channels : ChatStrings.groups).tr(),
                                                  style: context.bodySmall.colorExt(AppRole.textSecondary),
                                                ),
                                            ],
                                          ),
                                        ),
                                        Icon(
                                          selected ? Icons.check_circle : Icons.radio_button_unchecked,
                                          color: selected ? AppRole.accentText : AppRole.textSecondary,
                                        ),
                                      ],
                                    ),
                                  ),
                                );
                              },
                            ),
                          ),
                          AppSpace.sm.hBox,
                          SizedBox(
                            width: double.infinity,
                            height: 46.h,
                            child: AppButton(
                              key: const ValueKey('forward_send'),
                              label: StringManager.send.tr(),
                              isLoading: _sending,
                              onPressed: _selected.isEmpty ? null : () => _send(all),
                            ),
                          ),
                        ],
                      );
                    },
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
