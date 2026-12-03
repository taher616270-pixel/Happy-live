import 'package:general/src/features/chats/chats_end_points.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/data/engine/chat_repository.dart';
import 'package:general/src/features/chats/data/local/app_database.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart';

final ShareDestination chatShareDestination = ShareDestination(
  id: 'chats',
  feature: 'chat',
  order: 0,
  titleKey: ChatStrings.sendToMyChats,
  icon: Icons.chat_bubble_outline,
  open: (context, content) => ChatShareSheet.show(context, content),
);

class ChatShareSheet {
  static Future<void> show(BuildContext context, ShareContent content) {
    return showAppBottomSheet<void>(
      context,
      bare: true,
      child: _ChatShareSheetBody(content: content),
    );
  }
}

bool _canPostToChannel(Room room) => room.myRole == 'owner' || room.myRole == 'admin';

class _ChatShareSheetBody extends StatefulWidget {
  final ShareContent content;

  const _ChatShareSheetBody({required this.content});

  @override
  State<_ChatShareSheetBody> createState() => _ChatShareSheetBodyState();
}

class _ChatShareSheetBodyState extends State<_ChatShareSheetBody> {
  static const int _maxSelection = 5;

  final Set<int> _selected = {};
  bool _sending = false;

  void _toggle(Room room) {
    setState(() {
      if (_selected.contains(room.localId)) {
        _selected.remove(room.localId);
      } else if (_selected.length >= _maxSelection) {
        AppToast.error(context, ChatStrings.maxFiveChats.tr());
      } else {
        _selected.add(room.localId);
      }
    });
  }

  Future<void> _send(List<RoomWithLast> rooms) async {
    if (_selected.isEmpty || _sending) return;
    setState(() => _sending = true);
    final wire = widget.content.message;

    final chosen =
        rooms.where((r) => _selected.contains(r.room.localId)).toList();
    final dmPeerIds = <int>[
      for (final r in chosen)
        if (r.room.type == RoomType.dm && r.room.peerUserId != null)
          r.room.peerUserId!,
    ];
    final groups = [
      for (final r in chosen)
        if ((r.room.groupId ?? 0) > 0 &&
            (r.room.type == RoomType.group ||
                (r.room.type == RoomType.channel && _canPostToChannel(r.room))))
          r.room,
    ];

    if (dmPeerIds.isNotEmpty) {
      final answer = await Places.call('share.send', {
        'audience': 'only',
        'userIds': dmPeerIds,
        'message': wire,
        'mediaUrl': widget.content.mediaUrl ?? '',
      });
      if (answer == null || answer['ok'] != true) {
        if (!mounted) return;
        setState(() => _sending = false);
        AppToast.error(context, '${answer?['message'] ?? ''}');
        return;
      }
    }

    for (final g in groups) {
      await di<ChatRepository>().sendGroup(
        roomLocalId: g.localId,
        serverGroupId: g.groupId!,
        sendPath: g.type == RoomType.channel
            ? ChatsEndPoints.channelSendMessage(g.groupId!)
            : ChatsEndPoints.groupSendMessage(g.groupId!),
        body: wire,
      );
    }

    widget.content.onSent?.call();
    if (!mounted) return;
    AppToast.success(context, StringManager.success.tr());
    Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      height: MediaQuery.of(context).size.height * 0.62,
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.sheet.r)),
      ),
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
                    Text(
                      ChatStrings.recentChats.tr(),
                      style:
                          context.bodyLarge.bold.colorExt(AppRole.textPrimary),
                    ),
                    const Spacer(),
                    if (_selected.isNotEmpty)
                      Text(
                        '${_selected.length}/$_maxSelection',
                        style:
                            context.bodyMedium.colorExt(AppRole.accentText),
                      ),
                  ],
                ),
                AppSpace.xs.hBox,
                Expanded(
            child: StreamBuilder<List<RoomWithLast>>(
              stream: di<RoomsDao>().watchRoomsWithLast(),
              builder: (context, snapshot) {
                final rooms = (snapshot.data ?? const <RoomWithLast>[])
                    .take(25)
                    .toList();
                if (rooms.isEmpty) {
                  return Center(
                    child: Text(
                      ChatStrings.noChats.tr(),
                      style: context.bodyMedium
                          .colorExt(AppRole.textSecondary),
                    ),
                  );
                }
                return Column(
                  children: [
                    Expanded(
                      child: ListView.builder(
                        itemCount: rooms.length,
                        itemBuilder: (context, i) {
                          final room = rooms[i].room;
                          final selected =
                              _selected.contains(room.localId);
                          return InkWell(
                            onTap: () => _toggle(room),
                            child: Padding(
                              padding: EdgeInsets.symmetric(vertical: AppSpace.xs.h),
                              child: Row(
                                children: [
                                  UserImage(
                                    image: room.avatarUrl ?? '',
                                    displayName: room.title ?? '',
                                    imageSize: AppSize.avatarSm.h,
                                  ),
                                  AppSpace.md.wBox,
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          room.title ?? '',
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                          style: context.bodyMedium.w600
                                              .colorExt(AppRole.textPrimary),
                                        ),
                                        if (room.type != RoomType.dm)
                                          Text(
                                            (room.type == RoomType.channel ? ChatStrings.channels : ChatStrings.groups).tr(),
                                            style: context.bodySmall.colorExt(
                                                AppRole.textSecondary),
                                          ),
                                      ],
                                    ),
                                  ),
                                  Icon(
                                    selected
                                        ? Icons.check_circle
                                        : Icons.radio_button_unchecked,
                                    color: selected
                                        ? AppRole.accentText
                                        : AppRole.textSecondary,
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
                        label: StringManager.send.tr(),
                        isLoading: _sending,
                        onPressed: _selected.isEmpty ? null : () => _send(rooms),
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
