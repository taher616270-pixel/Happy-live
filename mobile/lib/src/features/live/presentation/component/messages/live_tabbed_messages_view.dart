import 'package:general/src/components/utd_stream/join_timeline.dart';
import 'package:general/src/components/utd_stream/system_lines.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/live_assets.dart';
import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'dart:async';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/chat_sender.dart';
import 'package:general/src/features/live/presentation/component/messages/live_game_lines.dart';
import 'package:general/src/features/live/presentation/component/messages/live_messages_view.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;
import 'package:general/src/features/live/engine/chat_top_fade_mask.dart';
import 'package:general/src/features/live/engine/live_chat_tabs.dart';
import 'package:general/src/features/live/engine/live_user_profile.dart';

/// The live room's tabbed in-room chat list — a fork of the audio room's
/// `TabbedMessagesView`. Bound to the LIVE controller's chat channel
/// ([LiveRoomData.instance.chatController]) and the live kit's
/// [live.UTDChatMessage]. Unlike the audio view it does NOT constrain its own
/// width — the live kit already wraps `messagesWidget` in a
/// `FractionallySizedBox(widthFactor: 0.72)` (the audio kit does not).
enum LiveMessageTabType { all, chats, games, gifts }

/// The messages of [all] that belong to [tab]. The gift lines the features draw are asked once, before the walk.
@visibleForTesting
List<live.UTDChatMessage> filterLiveMessages(
    List<live.UTDChatMessage> all, LiveMessageTabType tab) {
  final giftLineIds = giftChatLineIds();
  final hasGameLines = liveHasGameLines();
  return all
      .where((m) => _liveMessageInTab(m, tab, giftLineIds, hasGameLines))
      .toList();
}

bool _liveMessageInTab(live.UTDChatMessage message, LiveMessageTabType tab,
    Set<String> giftLineIds, bool hasGameLines) {
  // A system line with no text would draw an empty bubble: it is not drawn.
  if (SystemLines.isMarked(message) && message.text.trim().isEmpty) return false;
  final isGame = liveGameTypeOf(message) != null;
  // A game result nobody draws would show as a bare number: hide it.
  if (isGame && !hasGameLines) return false;
  switch (tab) {
    case LiveMessageTabType.all:
      return true;
    case LiveMessageTabType.chats:
      return !isGame && !_isLiveGiftMessage(message, giftLineIds);
    case LiveMessageTabType.games:
      return isGame;
    case LiveMessageTabType.gifts:
      return _isLiveGiftMessage(message, giftLineIds);
  }
}

bool _isLiveGiftMessage(live.UTDChatMessage message, Set<String> giftLineIds) {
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

class LiveTabbedMessagesView extends StatefulWidget {
  /// The local role, when the caller already knows it. Null — what the room
  /// screen passes — reads it from the kit scope. Injectable because
  /// `isLocalHost` is derived from a live SFU participant identity and cannot
  /// be simulated in a widget test, which left the host's rendering of this
  /// widget untested (and, per the tabs regression, wrong).
  final bool? isHostOverride;

  /// Forces the filter row on/off (tests); null follows the room setting.
  final bool? showTabs;

  const LiveTabbedMessagesView({
    super.key,
    this.isHostOverride,
    this.showTabs,
  });

  @override
  State<LiveTabbedMessagesView> createState() => _LiveTabbedMessagesViewState();
}

class _LiveTabbedMessagesViewState extends State<LiveTabbedMessagesView> {
  /// Id to act on for a tapped message: the transport-proven identity first
  /// (the written `senderUserId` can be forged; see [ChatSender]).
  String _senderId(live.UTDChatMessage message) => ChatSender.idOf(
        senderUserId: message.senderUserId,
        senderIdentity: message.senderIdentity,
      );

  LiveMessageTabType _selectedTab = LiveMessageTabType.all;

  /// Enlarge mode (owner #19): the DEFAULT is the compact list; the chevron
  /// enlarges the section and the font so a host far from the phone (ring
  /// light) can read the chat, and tapping again returns to compact. State is
  /// local and persists while the room stays open (the widget stays mounted).
  bool _enlarged = false;

  /// Share of the chat band the column may occupy.
  ///
  /// ROLE-INDEPENDENT, deliberately. It used to be 0.6 for the host and 0.3
  /// for the audience, and because the column is anchored to the BOTTOM with
  /// the filter row on TOP, the taller host column started higher up the
  /// screen — high enough to land under the PK panes, which the kit paints
  /// from a layer ABOVE the chat. The host, the one person who most needs to
  /// filter gifts and games out of a live chat, therefore had no filter row at
  /// all; the audience's shorter column kept its tabs but left a band of dead
  /// black between the PK score bar and the first message. One height fixes
  /// both: [_kSafeFraction] is what the PK panes leave free.
  ///
  /// The panes take the top [kPkPaneHeightFraction] of the SCREEN; with the
  /// header and the controls bar taken out of the band, what they leave free
  /// is [kPkFreeHeightFraction] of what this widget is given. Both this and
  /// the value handed to the kit now come from that ONE constant — the 0.55
  /// used to be written in LiveRoomScreen and the 0.45 derived by hand here,
  /// so either could move without the other.
  static const double _kSafeFraction = kPkFreeHeightFraction;

  /// Enlarged, with no battle running, the whole band above the controls bar
  /// is free and the column may use most of it.
  static const double _kEnlargedFraction = 0.72;

  /// The filter row's own height (tab strip + its bottom gap), taken out of the
  /// fraction so the COLUMN — tabs included — is what stays inside the band.
  double get _tabRowHeight => 40.h;

  /// The tabs of the filter row: shorter than the row, so the line under the selected one sits inside the bar; labels at the size of the chat text.
  double get _tabBarHeight => _tabLabelHeight + _tabLineRoom;

  /// One line of the label (its size times its line height).
  double get _tabLabelHeight => _tabLabelSize.sp * _tabLabelLineHeight;
  static const double _tabLabelLineHeight = 1.2;

  /// Room between the label and the line of the selected tab (4dp); the line itself is the bar's own 3dp under the tab, so the bar is
  /// label + 4dp + line, and the line sits right under the label, inside the bar.
  double get _tabLineRoom => 2.h;
  static const double _tabLabelSize = 12.5;

  final ScrollController _scrollController = ScrollController();

  final _rebuildNotifier = ValueNotifier<int>(0);
  Timer? _throttleTimer;
  VoidCallback? _messageListener;

  // Cached filter result. The filter scans message text (Send-a-gift / lucky-box
  // string matches) for the gifts/games tabs — O(n) over the whole history — so
  // recompute it only when the message set or the selected tab actually changes,
  // not on every 100ms rebuild tick.
  List<live.UTDChatMessage> _cachedFiltered = const [];
  int _cachedLen = -1;
  String? _cachedLastId;
  LiveMessageTabType? _cachedTab;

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
    LiveRoomData.instance.chatController?.messages.addListener(
      _messageListener!,
    );
  }

  @override
  void dispose() {
    if (_messageListener != null) {
      LiveRoomData.instance.chatController?.messages.removeListener(
        _messageListener!,
      );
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

  /// Role, for the FONT only. The host reads the chat from a meter away (ring
  /// light), so enlarging scales their text further than the audience's. It no
  /// longer decides the column's geometry — see [_kSafeFraction].
  bool get _isHost =>
      widget.isHostOverride ??
      (live.UTDRoomScope.maybeOf(context)?.controller.isLocalHost ?? false);

  /// A PK battle is on screen right now — the two host panes cover the top
  /// band and the chat must stay under them.
  bool get _inPkBattle {
    final battle =
        live.UTDRoomScope.maybeOf(context)?.controller.pkController?.battle;
    return battle?.value?.status == live.UTDPkStatus.active;
  }

  @override
  Widget build(BuildContext context) {
    // The kit hands this widget the WHOLE area between the header and the
    // controls bar; the fraction below is of that full area.
    final fraction = (_enlarged && !_inPkBattle)
        ? _kEnlargedFraction
        : _kSafeFraction;
    return LayoutBuilder(
      builder: (context, constraints) {
        final listHeight =
            (constraints.maxHeight * fraction - _tabRowHeight).clamp(
          0.0,
          constraints.maxHeight,
        );
        return Align(
          alignment: AlignmentDirectional.bottomStart,
          child: SizedBox(
            // The kit used to clamp the chat column to 72% width; that frame
            // moved here when the slot became full-bleed.
            width: constraints.maxWidth * 0.72,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SizedBox(
                  height: _tabRowHeight,
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Expanded(
                        child: LiveChatTabsGate(
                          forced: widget.showTabs,
                          builder: (_) => _buildTabBar(),
                        ),
                      ),
                      _buildToggleButton(),
                    ],
                  ),
                ),
                SizedBox(
                  height: listHeight,
                  child: ChatTopFadeMask(
                    controller: _scrollController,
                    child: _buildMessagesList(),
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }

  /// Round toggle beside the tabs: up chevron in compact mode (tap to enlarge
  /// the section + font), down chevron when enlarged (tap to shrink back).
  Widget _buildToggleButton() {
    return GestureDetector(
      onTap: () => setState(() => _enlarged = !_enlarged),
      child: Container(
        padding: EdgeInsets.all(AppSpace.sm.w),
        decoration: BoxDecoration(
          color: AppRole.shadow(0.3),
          shape: BoxShape.circle,
        ),
        child: Icon(
          _enlarged ? Icons.keyboard_arrow_down : Icons.keyboard_arrow_up,
          color: AppRole.onDark,
          size: 18.sp,
        ),
      ),
    );
  }

  Widget _buildTabBar() {
    // The four share the strip evenly (AppTabBar's tabs are not scrollable here): at 390pt the English labels overflowed the
    // 72%-wide chat column by 30px and clipped "Gift" off the end, and every locale has its own widths.
    final tabs = <(LiveMessageTabType, String)>[
      (LiveMessageTabType.all, StringManager.all.tr()),
      (LiveMessageTabType.chats, LiveStrings.chatTab.tr()),
      if (liveHasGameLines()) (LiveMessageTabType.games, LiveStrings.games.tr()),
      (LiveMessageTabType.gifts, LiveStrings.gift.tr()),
    ];
    final selected = tabs.indexWhere((tab) => tab.$1 == _selectedTab);
    return Padding(
      padding: EdgeInsetsDirectional.only(start: AppSpace.xs.w, end: _arrowGap.w),
      child: LayoutBuilder(
        builder: (context, constraints) {
          // a tab is the bar's width over the tabs; the kit pads each side of it, so the label is given the whole tab and shrinks to it
          final tabWidth = constraints.maxWidth.isFinite ? constraints.maxWidth / tabs.length : 60.w;
          // the controller is rebuilt when the games tab comes or goes (the length of a controller does not change)
          return DefaultTabController(
            key: ValueKey('live_message_tabs_${tabs.length}'),
            length: tabs.length,
            initialIndex: selected < 0 ? 0 : selected,
            child: AppTabBar(
              kind: AppTabKind.onPicture,
              tabs: [
                for (final tab in tabs)
                  // the tab is shorter than the kit's default (46) and its label sits above the bottom, so the bar and the line under the
                  // selected tab are one whole piece inside the row; the label is the size of the chat text
                  Tab(
                    height: _tabBarHeight,
                    child: Padding(
                      padding: EdgeInsets.only(bottom: _tabLineRoom),
                      child: OverflowBox(
                        maxWidth: tabWidth - 4.w,
                        child: FittedBox(
                          fit: BoxFit.scaleDown,
                          child: Text(tab.$2, maxLines: 1, style: TextStyle(fontSize: _tabLabelSize.sp, height: _tabLabelLineHeight)),
                        ),
                      ),
                    ),
                  ),
              ],
              onTap: (index) {
                setState(() => _selectedTab = tabs[index].$1);
                _autoScrollToEnd();
              },
            ),
          );
        },
      ),
    );
  }

  Widget _buildMessagesList() {
    return ValueListenableBuilder<int>(
      valueListenable: _rebuildNotifier,
      builder: (context, _, __) {
        final allMessages =
            LiveRoomData.instance.chatController?.messages.value ?? [];
        final lastId =
            allMessages.isNotEmpty ? allMessages.last.messageID : null;
        if (allMessages.length != _cachedLen ||
            _selectedTab != _cachedTab ||
            lastId != _cachedLastId) {
          _cachedFiltered = filterLiveMessages(allMessages, _selectedTab);
          _cachedLen = allMessages.length;
          _cachedTab = _selectedTab;
          _cachedLastId = lastId;
        }
        final filteredMessages = _cachedFiltered;
        if (filteredMessages.isNotEmpty) JoinTimeline.commentShown();

        return ListView.builder(
          reverse: false,
          controller: _scrollController,
          padding: EdgeInsets.zero,
          // the broadcast's intro is not a chat line: it floats under the rank chip (LiveIntroOverlay) for a few seconds
          itemCount: filteredMessages.length,
          itemBuilder: (context, index) {
            final message = filteredMessages[index];
            return InkWell(
              onTap: () {
                if (_senderId(message) != '-1') {
                  showAppBottomSheet(navKey.currentState!.context, bare: true, child: LiveUserProfilePort.current.profile(
                      userId: _senderId(message),
                      // Fall back to the pre-entry seed: the non-null getter
                      // throws until the enter-room response lands, which
                      // left this tap silently dead.
                      roomData: LiveRoomData.instance.roomOrNull ??
                          LiveEngineSession.instance.room,
                    ),
                  );
                }
              },
              child: LiveMessagesView(
                message: message,
                // Host reads the chat from ~a meter away (ring light) →
                // 1.7. The audience keeps the regular 1.35 enlarge.
                fontScale: _enlarged ? (_isHost ? 1.7 : 1.35) : 1.0,
              ),
            );
          },
        );
      },
    );
  }
}

/// The space between the filter row and the arrow button.
const double _arrowGap = 6;
