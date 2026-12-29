import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';

import 'package:general/src/features/room/presentation/component/messages/room_chat_line_place.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'dart:async';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_stage_looks.dart';
import 'package:general/src/features/room/engine/chat_sender.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/engine/chat_top_fade_mask.dart';
import 'package:general/src/features/room/engine/room_chat_tabs.dart';
import 'package:general/src/features/room/presentation/component/messages/cinema_side_tabs.dart';

enum MessageTabType { all, chats, games, gifts }

/// How many lines come before the messages: the admin's public message when there is one, and nothing else (the room's intro is not a chat line).
@visibleForTesting
int roomChatHeadCount(String rule) => rule.trim().isEmpty ? 0 : 1;

/// The messages of [all] that belong to [tab]. The gift lines the features draw are asked once, before the walk.
@visibleForTesting
List<UTDChatMessage> filterRoomMessages(
    List<UTDChatMessage> all, MessageTabType tab) {
  final giftLineIds = allGiftChatLineIds();
  return all.where((m) => _roomMessageInTab(m, tab, giftLineIds)).toList();
}

bool _roomMessageInTab(
    UTDChatMessage message, MessageTabType tab, Set<String> giftLineIds) {
  final gameType = message.userData['gameType'];
  final isGame = gameType != null && gameType.toString().isNotEmpty;
  switch (tab) {
    case MessageTabType.all:
      return true;
    case MessageTabType.chats:
      return !isGame && !_isRoomGiftMessage(message, giftLineIds);
    case MessageTabType.games:
      return isGame;
    case MessageTabType.gifts:
      return _isRoomGiftMessage(message, giftLineIds);
  }
}

bool _isRoomGiftMessage(UTDChatMessage message, Set<String> giftLineIds) {
  final msgText = message.text;

  if (msgText.contains('Send a gift') || msgText.contains('ارسل هدية')) {
    return true;
  }

  if (msgText == 'lucky_gift_winner') {
    return true;
  }

  if (giftLineIds.contains(msgText)) {
    return true;
  }

  return message.userData['giftImage'] != null ||
      message.userData['giftName'] != null;
}

class TabbedMessagesView extends StatefulWidget {
  const TabbedMessagesView({super.key, this.showTabs, this.cinema});

  /// Forces the filter row on/off (tests); null follows the room setting.
  final bool? showTabs;

  /// Forces the cinema's look on/off (tests); null follows the room's mode.
  final bool? cinema;

  @override
  State<TabbedMessagesView> createState() => _TabbedMessagesViewState();
}

class _TabbedMessagesViewState extends State<TabbedMessagesView> {
  /// Id to act on for a tapped message: the transport-proven identity first
  /// (the written `senderUserId` can be forged; see [ChatSender]).
  String _senderId(UTDChatMessage message) => ChatSender.idOf(
        senderUserId: message.senderUserId,
        senderIdentity: message.senderIdentity,
      );

  MessageTabType _selectedTab = MessageTabType.all;

  /// The tab the list shows now (the chosen one; All while the owner has the tabs off).
  MessageTabType _activeTab = MessageTabType.all;
  final ScrollController _scrollController = ScrollController();

  final _rebuildNotifier = ValueNotifier<int>(0);
  Timer? _throttleTimer;
  VoidCallback? _messageListener;

  // DRIFT FIX: cached filter result. The filter scans message text (Send-a-gift
  // / lucky-box string matches) for the gifts/games tabs - O(n) over the whole
  // history - and _rebuildNotifier fires on a 100ms throttle, so this ran ten
  // times a second over the entire chat history. Recompute only when the
  // message set or the selected tab actually changes. This cache existed only
  // in the live room's LiveTabbedMessagesView; the audio room was left
  // recomputing. Invalidation keys are the live room's, unchanged.
  List<UTDChatMessage> _cachedFiltered = const [];
  static String? _lastViewTrace;
  int _cachedLen = -1;
  String? _cachedLastId;
  MessageTabType? _cachedTab;

  @override
  void initState() {
    super.initState();
    _messageListener = () {
      if (_throttleTimer == null || !_throttleTimer!.isActive) {
        _throttleTimer = Timer(const Duration(milliseconds: 100), () {
          _rebuildNotifier.value++;
          _autoScrollToEnd();
        });
      }
    };
    // Both sources, not the one configured at init: the list below
    // reads whichever layer is configured when it builds, so a view
    // created before the settings answer landed (or kept across the
    // layer flipping) must still hear the Agora lines arrive, or
    // they sit in the controller unseen. Dispose already unbinds both.
    AgoraRoomController.instance.messages.addListener(_messageListener!);
    RoomData.instance.chatController?.messages.addListener(_messageListener!);
  }

  @override
  void dispose() {
    if (_messageListener != null) {
      AgoraRoomController.instance.messages.removeListener(_messageListener!);
      RoomData.instance.chatController?.messages
          .removeListener(_messageListener!);
    }
    _throttleTimer?.cancel();
    _scrollController.dispose();
    _rebuildNotifier.dispose();
    super.dispose();
  }

  void _autoScrollToEnd() {
    if (!_scrollController.hasClients) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scrollController.hasClients) {
        _scrollController.animateTo(
          _scrollController.position.maxScrollExtent,
          duration: const Duration(milliseconds: 300),
          curve: Curves.easeOut,
        );
      }
    });
  }

  bool get _isCinema =>
      widget.cinema ??
      (RoomData.instance.roomOrNull?.mode == RoomChatTabs.cinemaModeId);

  /// The list inside the frame the room's mode draws for it (the cinema's panel), or as it is.
  Widget _framed(BuildContext context, Widget list) {
    for (final entry in roomChatFrameSlot.visible()) {
      final framed = entry.builder(context, RoomData.instance.roomOrNull?.mode ?? RoomChatTabs.cinemaModeId, list);
      if (framed != null) return framed;
    }
    return list;
  }

  /// The cinema's chat: the owner's one switch (comments tabs) puts the kit's vertical tabs beside the list (All / Chat / Gifts); off, it is one list.
  Widget _buildCinema(BuildContext context, bool on) {
    const tabs = [MessageTabType.all, MessageTabType.chats, MessageTabType.gifts];
    _activeTab = on && tabs.contains(_selectedTab) ? _selectedTab : MessageTabType.all;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        AppSpace.xs.hBox,
        Expanded(
          child: Padding(
            padding: EdgeInsets.symmetric(horizontal: on ? AppSpace.sm : AppSpace.md),
            child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (on) ...[
                CinemaSideTabs(
                  tabs: tabs,
                  selected: _activeTab,
                  onSelect: (tab) {
                    setState(() => _selectedTab = tab);
                    _autoScrollToEnd();
                  },
                ),
                AppSpace.sm.wBox,
              ],
              Expanded(
                child: _framed(
                  context,
                  ChatTopFadeMask(
                    controller: _scrollController,
                    child: _buildMessagesList(),
                  ),
                ),
              ),
            ],
          ),
          ),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    if (_isCinema) {
      final forced = widget.showTabs;
      if (forced != null) return _buildCinema(context, forced);
      return ValueListenableBuilder<bool>(
        valueListenable: RoomChatTabs.enabled,
        builder: (context, on, _) => _buildCinema(context, on),
      );
    }
    _activeTab = _selectedTab;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        AppSpace.lg.hBox,
        RoomChatTabsGate(
          forced: widget.showTabs,
          builder: (_) => Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [_buildTabBar(), AppSpace.sm.hBox],
          ),
        ),
        // Messages list
        Expanded(
          child: SizedBox(
            width: MediaQuery.sizeOf(context).width * 0.7,
            child: ChatTopFadeMask(
              controller: _scrollController,
              child: _buildMessagesList(),
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildTabBar() {
    return Container(
      height: 32.h,
      margin: EdgeInsets.symmetric(horizontal: AppSpace.md.w),
      decoration: BoxDecoration(
        color: roomCommentsStyle?.tabsFill() ?? ColorManager.black.withValues(alpha: 0.3),
      ),
      child: Row(
        key: const ValueKey('room_comment_tabs'),
        mainAxisSize: MainAxisSize.min,
        children: [
          _buildTabItem(
            title: StringManager.all.tr(),
            type: MessageTabType.all,
          ),
          _buildTabItem(
            title: RoomStrings.chatTab.tr(),
            type: MessageTabType.chats,
          ),
          _buildTabItem(
            title: RoomStrings.games.tr(),
            type: MessageTabType.games,
          ),
          _buildTabItem(
            title: RoomStrings.gift.tr(),
            type: MessageTabType.gifts,
          ),
        ],
      ),
    );
  }

  Widget _buildTabItem({
    required String title,
    required MessageTabType type,
  }) {
    final isSelected = _selectedTab == type;
    return GestureDetector(
      onTap: () {
        setState(() {
          _selectedTab = type;
        });
        _autoScrollToEnd();
      },
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 200),
        padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.xs.h),
        decoration: BoxDecoration(
          color: ColorManager.transparent,
          border: isSelected
              ? Border(
                  bottom: BorderSide(
                    color: roomCommentsStyle?.tabUnderline() ?? ColorManager.white,
                    width: 2.h,
                  ),
                )
              : null,
        ),
        child: roomInkHalo(
          roomCommentsStyle?.inkHalo,
          Text(
            title,
            style: context.bodySmall
                .colorExt(
                  isSelected ? ColorManager.white : Colors.white70,
                )
                .w500,
          ),
        ),
      ),
    );
  }

  Widget _buildMessagesList() {
    return ValueListenableBuilder<int>(
      valueListenable: _rebuildNotifier,
      builder: (context, _, __) {
        // Both sources merged, deduped by message id: which layer is
        // configured can flip while the room is open (the settings answer
        // landing, a cached id expiring), and reading only the layer
        // configured at build time hid lines the other layer had already
        // accepted — the sender's own line vanished while the server had
        // it. A line exists once, whichever layer carried it.
        final byId = <String, UTDChatMessage>{};
        for (final m in [
          ...AgoraRoomController.instance.messages.value,
          ...?RoomData.instance.chatController?.messages.value,
        ]) {
          byId[m.messageID] = m;
        }
        final allMessages = byId.values.toList()
          ..sort((a, b) => a.timestamp.compareTo(b.timestamp));
        final lastId =
            allMessages.isNotEmpty ? allMessages.last.messageID : null;
        if (allMessages.length != _cachedLen ||
            _activeTab != _cachedTab ||
            lastId != _cachedLastId) {
          _cachedFiltered = filterRoomMessages(allMessages, _activeTab);
          _cachedLen = allMessages.length;
          _cachedTab = _activeTab;
          _cachedLastId = lastId;
        }
        final filteredMessages = _cachedFiltered;
        // Temporary trace (?diag=9): what the list builder actually held,
        // once per change, beside the sender-side stages.
        final traceKey = '${allMessages.length}/${filteredMessages.length}';
        if (traceKey != _lastViewTrace) {
          _lastViewTrace = traceKey;
          AgoraRoomController.instance.traceClient('view:$traceKey');
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (!mounted) return;
            final box = context.findRenderObject();
            final size = box is RenderBox && box.hasSize
                ? '${box.size.width.round()}x${box.size.height.round()}@${box.localToGlobal(Offset.zero).dx.round()},${box.localToGlobal(Offset.zero).dy.round()}'
                : 'none';
            final scroll = _scrollController.hasClients
                ? '${_scrollController.offset.round()}/${_scrollController.position.maxScrollExtent.round()}/${_scrollController.position.viewportDimension.round()}'
                : 'noclient';
            AgoraRoomController.instance
                .traceClient('listbox:$size:$scroll');
          });
        }

        // The first line is the admin's public message (the panel's room rules); the room's intro is not a chat line (it floats over the room rank).
        final rule = RoomData.instance.room.roomRule.trim();
        final head = roomChatHeadCount(rule);
        return ListView.builder(
          reverse: false,
          controller: _scrollController,
          padding: EdgeInsets.zero,
          itemCount: filteredMessages.length + head,
          itemBuilder: (context, index) {
            if (index < head) {
              return _buildDefaultMessageBody(
                imagePath: AssetsManager.logo,
                text: rule,
              );
            } else {
              final message = filteredMessages[index - head];
              return InkWell(
                onTap: () {
                  final navContext = SafeNavigator.context;
                  if (_senderId(message) != '-1' && navContext != null) {
                    showAppBottomSheet(navContext, bare: true, child: UserRoomProfile(
                        userId: _senderId(message),
                        roomData: RoomData.instance.room,
                      ),
                    );
                  }
                },
                child: MessagesView(
                  message: message,
                ),
              );
            }
          },
        );
      },
    );
  }
}

Widget _buildDefaultMessageBody({
  required String imagePath,
  required String text,
}) {
  return Container(
    padding: const EdgeInsets.all(AppSpace.xs),
    margin: const EdgeInsets.all(AppSpace.xs),
    decoration: roomCommentLineDecoration(fill: ColorManager.gray.withValues(alpha: 0.25), radius: 3.radius),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.center,
      children: [
        Container(
          width: 37.w,
          height: 37.h,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            image: DecorationImage(image: AssetImage(imagePath)),
          ),
        ),
        const SizedBox(width: AppSpace.sm),
        Expanded(
          child: Text(
            text,
            style: TextStyle(
              color: ColorManager.white,
              fontSize: AppText.minSize.sp,
            ),
            overflow: TextOverflow.visible,
          ),
        )
      ],
    ),
  );
}
