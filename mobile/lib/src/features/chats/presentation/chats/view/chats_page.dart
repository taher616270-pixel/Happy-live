import 'package:general/src/features/chats/data/admin_messages_feed.dart';
import 'package:general/src/features/chats/data/admin_contact_settings.dart';
import 'package:general/src/features/chats/chat_name_look.dart';
import 'package:general/src/features/chats/common/messages_parameter.dart';
import 'package:general/src/features/chats/chat_row_actions.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'dart:async';
import 'package:general/src/features/chats/presentation/chats/view/widgets/chat_selection_bar.dart';

import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart';
import 'package:general/src/features/chats/data/engine/chat_repository.dart';
import 'package:general/src/features/chats/common/relative_time.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/messages/domain/entities/user_chat_entity.dart';
import 'package:general/src/features/chats/chats.dart';
import 'package:general/src/features/chats/presentation/chats/view/chat_friend_picker_screen.dart';
import 'package:general/src/features/chats/data/engine/chat_history_sync.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/chats_more_menu.dart';
import 'package:general/src/features/chats/common/message_direction.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/history_sync_banner.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/search_reveal.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/chats_search_bar.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/new_chat_fab.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/room_to_conversation_mapper.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/synthetic_chat_card.dart';
import 'package:general/src/features/chats/api.dart';
import 'package:general/src/features/chats/presentation/chats/bloc/friend_search/friend_search_cubit.dart';
import 'package:general/src/features/user_search/domain/use_case/search_use_case.dart';
import 'package:general/src/features/chats/chats_routes.dart';


/// The unread of the "Unread" tab and of the bottom bar badge: the same sum over the chats and the groups, the rooms the All tab holds.
/// A channel's unread is on the updates page, not here.
int totalUnreadOfRooms(Iterable<RoomWithLast> rooms) =>
    rooms.fold<int>(0, (sum, r) => r.room.type == RoomType.channel ? sum : sum + r.room.unreadCount);

class ChatsPage extends StatefulWidget {
  const ChatsPage({super.key});

  @override
  State<ChatsPage> createState() => _ChatsPageState();
}

class _ChatsPageState extends State<ChatsPage> with TickerProviderStateMixin {
  late TabController controller;

  /// The tabs after All and Unread, each put there by its add-on (groups, channels, status), in their order. A tab that follows a
  /// switch of the server ([ChatListTab.shown]) is in the list only while the switch is on.
  List<ChatListTab> _extraTabs = const [];

  /// The Unread tab is there only while something is unread, and goes when the count is back to zero.
  bool _unreadShown = _lastUnreadShown;

  /// What the last list showed: the page opens with the tab it had, so the tabs do not jump when the rooms arrive.
  static bool _lastUnreadShown = false;

  int get _fixedTabs => _unreadShown ? 2 : 1;

  List<ChatListTab> _shownTabs() {
    final tabs = [
      for (final e in chatListTabSlot.visible())
        if (e.builder.shown?.value ?? true) e,
    ];
    final hosted = tabs.any((e) => e.builder.hostsSections)
        ? {for (final s in chatStatusSectionSlot.visible()) s.id}
        : const <String>{};
    return [
      for (final e in tabs)
        if (!hosted.contains(e.id)) e.builder,
    ];
  }

  final List<ValueListenable<bool>> _followedSwitches = [];

  ChatRepository? _repo;
  RoomsDao? _roomsDao;
  Stream<List<RoomWithLast>>? _roomsStream;

  /// What the list last showed, for the counts on the header pills (the list is the one listener of the stream).
  final ValueNotifier<List<RoomWithLast>> _rooms = ValueNotifier(const <RoomWithLast>[]);
  final int _myId = MyDataModel.getInstance().id ?? 0;

  /// The rows picked by a long press. While there are any, the list is selecting: a tap picks or drops a row. The channels on the status
  /// page read it through [ChatSelectionScope].
  final ChatRowSelection _selection = ChatRowSelection();

  bool get _selecting => _selection.selecting;

  void _selectionChanged() {
    if (mounted) setState(() {});
  }

  void _toggleSelect(RoomWithLast row) => _selection.toggle(row.room.localId);

  void _clearSelection() => _selection.clear();

  Future<void> _pinSelected(List<RoomWithLast> picked) async {
    final pin = !picked.every((r) => r.room.pinnedAt != null);
    _clearSelection();
    for (final r in picked) {
      if ((r.room.pinnedAt != null) != pin) await ChatRowActions.pin(context, r, pin);
    }
  }

  bool get _chatReady =>
      di.isRegistered<ChatRepository>() &&
      di.isRegistered<RoomsDao>();

  final TextEditingController _searchCtrl = TextEditingController();
  final FocusNode _searchFocus = FocusNode();
  String _query = '';

  Timer? _searchDebounce;
  int _searchToken = 0;
  bool _searchLoading = false;
  List<RoomWithLast> _searchRooms = const [];
  List<MessageHit> _searchMessages = const [];

  FriendSearchCubit? _peopleCubit;
  FriendSearchCubit get _people => _peopleCubit ??= FriendSearchCubit(di<SearchUseCase>());

  @override
  void initState() {
    super.initState();
    _selection.addListener(_selectionChanged);
    _extraTabs = _shownTabs();
    controller = TabController(length: _fixedTabs + _extraTabs.length, vsync: this);
    for (final e in chatListTabSlot.visible()) {
      final shown = e.builder.shown;
      if (shown == null) continue;
      shown.addListener(_tabsChanged);
      _followedSwitches.add(shown);
    }
    _searchFocus.addListener(_searchFocusChanged);
    _bindChatDeps();
  }

  /// A switch a tab follows changed: the tab goes or comes, and the person stays on the tab they were on when it is still there.
  void _tabsChanged() => _retab(_shownTabs(), _unreadShown);

  /// The Unread tab came or went: the person stays on the tab they were on; on the Unread tab that went, they land on All.
  void _unreadChanged(bool shown) => _retab(_extraTabs, shown);

  void _retab(List<ChatListTab> nextExtra, bool nextUnread) {
    if (!mounted || (listEquals(nextExtra, _extraTabs) && nextUnread == _unreadShown)) return;
    final previous = controller;
    final before = previous.index;
    final wasExtra = before - _fixedTabs;
    final keptExtra = wasExtra >= 0 && wasExtra < _extraTabs.length ? _extraTabs[wasExtra] : null;
    final wasUnread = _unreadShown && before == 1;
    setState(() {
      _extraTabs = nextExtra;
      _unreadShown = nextUnread;
      _lastUnreadShown = nextUnread;
      final fixed = _fixedTabs;
      var index = 0;
      if (keptExtra != null) {
        final at = nextExtra.indexOf(keptExtra);
        index = at < 0 ? 0 : fixed + at;
      } else if (wasUnread && nextUnread) {
        index = 1;
      }
      controller = TabController(length: fixed + nextExtra.length, initialIndex: index, vsync: this);
    });
    WidgetsBinding.instance.addPostFrameCallback((_) => previous.dispose());
  }

  void _bindChatDeps() {
    if (!_chatReady) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) setState(_bindChatDeps);
      });
      return;
    }
    if (_repo != null) return;
    _repo = di<ChatRepository>();
    _roomsDao = di<RoomsDao>();
    _roomsStream = _repo!.watchRooms();
    _repo!.refreshRooms();
    if (di.isRegistered<AdminMessagesFeed>()) {
      di<AdminMessagesFeed>().load(showLoading: false);
    }
    if (di.isRegistered<AdminContactSettings>() &&
        di.isRegistered<AdminMessagesFeed>() &&
        di<AdminMessagesFeed>().available) {
      di<AdminContactSettings>().ensureLoaded();
    }
  }

  void _searchFocusChanged() {
    if (mounted) setState(() {});
  }

  @override
  void dispose() {
    _selection.removeListener(_selectionChanged);
    _selection.dispose();
    _rooms.dispose();
    for (final shown in _followedSwitches) {
      shown.removeListener(_tabsChanged);
    }
    _searchFocus.removeListener(_searchFocusChanged);
    _searchFocus.dispose();
    _searchDebounce?.cancel();
    _peopleCubit?.close();
    _searchCtrl.dispose();
    controller.dispose();
    super.dispose();
  }

  void _onSearchChanged(String value) {
    _searchDebounce?.cancel();
    final q = value.trim();
    setState(() => _query = value);
    if (q.isEmpty) {
      _searchToken++;
      _peopleCubit?.search('');
      setState(() {
        _searchLoading = false;
        _searchRooms = const [];
        _searchMessages = const [];
      });
      return;
    }
    setState(() => _searchLoading = true);
    _searchDebounce = Timer(const Duration(milliseconds: 280), () async {
      final token = ++_searchToken;
      _people.search(q);
      var rooms = const <RoomWithLast>[];
      var messages = const <MessageHit>[];
      try {
        final results = await Future.wait([
          _roomsDao!.searchRooms(q),
          _roomsDao!.searchMessages(q),
        ]);
        rooms = results[0] as List<RoomWithLast>;
        messages = results[1] as List<MessageHit>;
      } catch (e) {
        Methods.logBreadcrumb('[Chats] local search failed: $e');
      }
      if (!mounted || token != _searchToken) return;
      setState(() {
        _searchLoading = false;
        _searchRooms = rooms;
        _searchMessages = messages;
      });
    });
  }

  @override
  Widget build(BuildContext context) {
    if (!_chatReady || _roomsStream == null) {
      return const ChatsHeaderBackdrop(
        ownHeader: true,
        child: AppScaffold(
          showAppBar: false,
          backgroundColor: ColorManager.transparent,
          body: SafeArea(child: AppLoading()),
        ),
      );
    }
    return ChatSelectionScope(
      selection: _selection,
      child: PopScope(
      canPop: !_selecting,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _clearSelection();
      },
      child: ChatsHeaderBackdrop(
      ownHeader: _selecting || !BackgroundImgWidget.hasChosenHeaderBand,
      child: AppScaffold(
        showAppBar: !_selecting,
        appBar: _ChatsTabsHeader(rooms: _rooms, tabs: _tabsBar),
        backgroundColor: ColorManager.transparent,
        floatingActionButton: ListenableBuilder(
          listenable: controller,
          builder: (context, _) {
            final extra = controller.index - _fixedTabs;
            final own = extra >= 0 && extra < _extraTabs.length ? _extraTabs[extra].fab : null;
            return own?.call(context) ?? (chatsShowsNewChatButton() ? const NewChatFab() : const SizedBox.shrink());
          },
        ),
        body: SafeArea(
          top: false,
          child: Column(
            children: [
              if (di.isRegistered<ChatHistorySync>())
                HistorySyncBanner(sync: di<ChatHistorySync>()),
              Expanded(
                child: SearchReveal(
                  keepOpen: _query.trim().isNotEmpty || _searchFocus.hasFocus,
                  search: Padding(
                    padding: context.paddingSymmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
                    child: ChatsSearchBar(
                      controller: _searchCtrl,
                      focusNode: _searchFocus,
                      onChanged: _onSearchChanged,
                    ),
                  ),
                  child: _query.trim().isEmpty ? _normalBody() : _searchBody(_query.trim()),
                ),
              ),
            ],
          ),
        ),
      ),
      ),
      ),
    );
  }


  PreferredSizeWidget _tabsBar(List<RoomWithLast> allRooms) {
    List<RoomWithLast> ofKind(String kind) => allRooms.where((r) => r.room.type.name == kind).toList();
    int unreadOf(List<RoomWithLast> list) => list.fold<int>(0, (sum, r) => sum + r.room.unreadCount);
    return AppTabsAppBar(
      controller: controller,
      tabs: [
        AppHeaderTab(label: StringManager.all.tr()),
        if (_unreadShown) AppHeaderTab(label: ChatStrings.unreadTab, count: totalUnreadOfRooms(allRooms)),
        for (final t in _extraTabs)
          AppHeaderTab(
            label: t.title(),
            count: t.roomKind == null ? null : unreadOf(ofKind(t.roomKind!)),
          ),
      ],
      inset: AppSpace.lg,
      actions: const [ChatsMoreMenu()],
    );
  }

  Widget _normalBody() {
    return StreamBuilder<List<RoomWithLast>>(
      stream: _roomsStream!,
      builder: (context, snapshot) {
        final allRooms = snapshot.data ?? const <RoomWithLast>[];
        if (snapshot.hasData && !identical(_rooms.value, allRooms)) {
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (mounted) _rooms.value = allRooms;
          });
        }
        final rooms = [for (final r in allRooms) if (r.room.type != RoomType.channel) r];
        final unread = rooms.where((r) => r.room.unreadCount > 0).toList();
        final totalUnread = totalUnreadOfRooms(rooms);
        if ((totalUnread > 0) != _unreadShown && snapshot.hasData) {
          WidgetsBinding.instance.addPostFrameCallback((_) => _unreadChanged(totalUnread > 0));
        }
        final picked = [for (final r in allRooms) if (_selection.has(r.room.localId)) r];
        if (_selecting && picked.isEmpty && snapshot.hasData) {
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (mounted) _clearSelection();
          });
        }
        List<RoomWithLast> ofKind(String kind) => allRooms.where((r) => r.room.type.name == kind).toList();

        return ListenableBuilder(
          listenable: RelativeTimeTicker.instance,
          builder: (context, _) => Column(
            children: [
              if (_selecting && picked.isNotEmpty)
                ChatSelectionBar(
                  count: picked.length,
                  allPinned: picked.every((r) => r.room.pinnedAt != null),
                  onBack: _clearSelection,
                  onPin: () => _pinSelected(picked),
                  onDelete: picked.every((r) => r.room.type == RoomType.dm)
                      ? () => ChatRowActions.confirmDelete(context, picked, onDone: _clearSelection)
                      : null,
                  onMore: picked.length == 1 && picked.first.room.type == RoomType.dm
                      ? () => ChatRowActions.show(
                            context,
                            picked.first,
                            onOpen: () => _openConversation(RoomToConversationMapper.toUserChat(picked.first)),
                          )
                      : null,
                ),
              Expanded(
                child: AppTabPages(
                  controller: controller,
                  children: [
                    _allTab(rooms, snapshot.connectionState),
                    if (_unreadShown) _unreadTab(unread, snapshot.connectionState),
                    for (final t in _extraTabs)
                      t.page != null
                          ? t.page!(context)
                          : _kindTab(ofKind(t.roomKind ?? ''), t.empty?.call() ?? ChatStrings.noChats.tr(), snapshot.connectionState),
                  ],
                ),
              ),
            ],
          ),
        );
      },
    );
  }


  Widget _searchBody(String query) {
    if (_searchLoading) return const AppLoading();
    final rooms = _searchRooms;
    final messages = _searchMessages;
    return BlocBuilder<FriendSearchCubit, FriendSearchState>(
      bloc: _people,
      builder: (context, people) {
        final searching = people.reqState.isLoading || people.reqState.isIdle;
        final failed = people.reqState.isError;
        final users = people.users;
        final nothing = rooms.isEmpty && messages.isEmpty && users.isEmpty;
        return ListView(
          padding: context.paddingSymmetric(vertical: AppSpace.sm),
          children: [
            if (rooms.isNotEmpty) ...[
              _sectionHeader(ChatStrings.conversations.tr()),
              ...rooms.map(_roomTile),
            ],
            if (users.isNotEmpty) ...[
              _sectionHeader(ChatStrings.peopleOnApp),
              ...users.map(_personTile),
            ],
            if (messages.isNotEmpty) ...[
              _sectionHeader(ChatStrings.messages.tr()),
              ...messages.map(_messageHitTile),
            ],
            if (searching && users.isEmpty)
              Padding(
                padding: context.paddingSymmetric(vertical: AppSpace.lg),
                child: const Center(child: AppLoading()),
              ),
            if (failed && users.isEmpty) _peopleFailed(query),
            if (nothing && !searching && !failed) _noResults(),
            _contactsHint(),
          ],
        );
      },
    );
  }

  Widget _noResults() => Padding(
        padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.xxl),
        child: Center(
          child: TextWidget(
            ChatStrings.noSearchResults,
            isTranslate: false,
            style: context.bodyMedium.colorExt(ColorManager.secondaryText),
          ),
        ),
      );

  Widget _peopleFailed(String query) => Padding(
        padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.xxl),
        child: Column(
          children: [
            TextWidget(
              ChatStrings.searchFailed,
              isTranslate: false,
              textAlign: TextAlign.center,
              style: context.bodyMedium.colorExt(ColorManager.secondaryText),
            ),
            AppButton(
              label: ChatStrings.tryAgain,
              variant: AppButtonVariant.secondary,
              onPressed: () => _people.search(query.trim()),
            ),
          ],
        ),
      );

  Widget _personTile(UserEntity user) {
    return AppUserRow(
      name: chatPersonName(user),
      image: EndPoints.getImage(user.profile?.image ?? ''),
      onTap: () => _openFriendChat(user),
    );
  }

  Widget _contactsHint() {
    return InkWell(
      onTap: () => Navigator.push(
        context,
        MaterialPageRoute(builder: (_) => const ChatFriendPickerScreen()),
      ),
      child: Padding(
        padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.md),
        child: Row(
          children: [
            Icon(Icons.contacts_outlined,
                color: AppRole.accentText, size: 22.h),
            AppSpace.md.wBox,
            Expanded(
              child: TextWidget(
                ChatStrings.searchInContacts,
                isTranslate: false,
                style: context.bodyMedium.colorExt(AppRole.accentText).w500,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _sectionHeader(String text) => Padding(
        padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.sm),
        child: TextWidget(
          text,
          isTranslate: false,
          style: context.bodyMedium.w600.colorExt(AppRole.accentText),
        ),
      );

  Widget _messageHitTile(MessageHit hit) {
    final isGroup = hit.room.type != RoomType.dm;
    return AppUserRow(
      name: hit.room.title ?? '',
      image: (hit.room.avatarUrl ?? '').isEmpty
          ? ''
          : EndPoints.getImage(hit.room.avatarUrl!),
      id: _highlighted(hit.message.body ?? '', _query.trim()),
      onTap: () => _openRoom(RoomWithLast(room: hit.room, last: hit.message),
          isGroup: isGroup),
    );
  }

  Widget _highlighted(String text, String query) {
    final base = context.bodyMedium.colorExt(ColorManager.textPrimary);
    if (query.isEmpty) {
      return MessageDirection.wrap(context, text,
          Text(text, maxLines: 2, overflow: TextOverflow.ellipsis, style: base));
    }
    final spans = <TextSpan>[];
    final lower = text.toLowerCase();
    final q = query.toLowerCase();
    var start = 0;
    while (true) {
      final idx = lower.indexOf(q, start);
      if (idx < 0) {
        spans.add(TextSpan(text: text.substring(start), style: base));
        break;
      }
      if (idx > start) {
        spans.add(TextSpan(text: text.substring(start, idx), style: base));
      }
      spans.add(TextSpan(
        text: text.substring(idx, idx + query.length),
        style: base.copyWith(
          backgroundColor: AppRole.accentSoft,
          color: AppRole.textPrimary,
        ),
      ));
      start = idx + query.length;
    }
    return MessageDirection.wrap(
      context,
      text,
      RichText(
        maxLines: 2,
        overflow: TextOverflow.ellipsis,
        textDirection: MessageDirection.resolve(context, text),
        text: TextSpan(children: spans),
      ),
    );
  }

  void _openFriendChat(UserEntity user) {
    Navigator.pushNamed(
      context,
      ChatsRoutes.messages,
      arguments: MessagesParameter(
        hasColorName: chatHasColoredName(user.extras),
        name: chatPersonName(user),
        image: user.profile?.image ?? '',
        userId: '${user.id}',
      ),
    );
  }

  void _openRoom(RoomWithLast row, {required bool isGroup}) {
    if (isGroup) {
      chatRowRendererSlot.entryFor(row.room.type.name)?.builder.open(context, row);
      return;
    }
    _openConversation(RoomToConversationMapper.toUserChat(row));
  }

  void _openConversation(UserChatEntity chat) {
    Navigator.pushNamed(
      context,
      ChatsRoutes.messages,
      arguments: MessagesParameter(
        hasColorName: chat.hasColorName,
        name: chat.name,
        image: chat.image,
        userId: '${chat.userId}',
        conversationId: chat.chatId,
      ),
    );
  }


  Widget _allTab(List<RoomWithLast> rooms, ConnectionState conn) {
    final settings = di.isRegistered<AdminContactSettings>()
        ? di<AdminContactSettings>().contact
        : ValueNotifier(const AdminContact());
    final feed = di.isRegistered<AdminMessagesFeed>() ? di<AdminMessagesFeed>() : null;
    return ListenableBuilder(
      listenable: Listenable.merge([feed?.snapshot ?? ValueNotifier(0), settings]),
      builder: (context, _) {
        final snapshot = feed?.snapshot.value ?? const AdminMessagesSnapshot();
        final official = snapshot.messages;
        final contact = settings.value;
        final entries = <_RowEntry>[
          for (final r in rooms)
            _RowEntry(ms: _roomMs(r), room: r, pinnedAt: r.room.pinnedAt ?? 0),
        ];
        if (feed != null && feed.available) {
          final rawTime = official.isNotEmpty ? official.first.createdAt : '';
          entries.add(_RowEntry(
            ms: DateTime.tryParse(rawTime)?.millisecondsSinceEpoch ?? 0,
            adminName: contact.name,
            adminImage: contact.image,
            adminUnread: snapshot.unread,
            supportSubtitle: official.isNotEmpty
                ? (official.first.content.isEmpty ? official.first.title : official.first.content)
                : '',
            supportTimeLabel: rawTime.isEmpty ? '' : ChatTime.label(rawTime),
          ));
        }
        entries.sort((a, b) => b.pinnedAt != a.pinnedAt ? b.pinnedAt.compareTo(a.pinnedAt) : b.ms.compareTo(a.ms));

        if (conn == ConnectionState.waiting && rooms.isEmpty) {
          return const AppLoading();
        }
        if (entries.isEmpty) return _empty(ChatStrings.noChats.tr());
        return ListView.builder(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: _listPadding(context),
          itemCount: entries.length,
          itemBuilder: (_, i) => _entryWidget(entries[i]),
        );
      },
    );
  }

  Widget _kindTab(List<RoomWithLast> rows, String emptyText, ConnectionState conn) {
    if (conn == ConnectionState.waiting && rows.isEmpty) {
      return const AppLoading();
    }
    if (rows.isEmpty) return _empty(emptyText);
    return ListView.builder(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: _listPadding(context),
      itemCount: rows.length,
      itemBuilder: (_, i) => _roomTile(rows[i]),
    );
  }

  Widget _unreadTab(List<RoomWithLast> unread, ConnectionState conn) {
    if (conn == ConnectionState.waiting && unread.isEmpty) {
      return const AppLoading();
    }
    if (unread.isEmpty) return _empty(ChatStrings.noChats.tr());
    return ListView.builder(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: _listPadding(context),
      itemCount: unread.length,
      itemBuilder: (_, i) => _roomTile(unread[i]),
    );
  }


  Widget _entryWidget(_RowEntry e) {
    final room = e.room;
    if (room != null) return _roomTile(room);
    return SyntheticChatCard(
      title: AdminContact(name: e.adminName ?? '').title,
      badge: AppMiniLabel(label: ChatStrings.officialTeam.tr()),
      imageUrl: e.adminImage ?? '',
      unread: e.adminUnread,
      subtitle: e.supportSubtitle ?? '',
      timeLabel: e.supportTimeLabel ?? '',
      image: AssetsManager.logo,
      onTap: () => context.pushNamedRoute(ChatsRoutes.adminContactScreen),
    );
  }

  Widget _roomTile(RoomWithLast row) {
    if (row.room.type != RoomType.dm) {
      final renderer = chatRowRendererSlot.entryFor(row.room.type.name)?.builder;
      if (renderer == null) return const SizedBox.shrink();
      return renderer.build(
        context,
        row,
        timeLabel: RoomToConversationMapper.timeLabel(row),
        subtitle: RoomToConversationMapper.groupPreview(row, myId: _myId),
        isPinned: row.room.pinnedAt != null,
        selected: _selection.has(row.room.localId),
        onTap: _selecting ? () => _toggleSelect(row) : null,
        onLongPress: () => _toggleSelect(row),
      );
    }
    final chat = RoomToConversationMapper.toUserChat(row);
    return ChatRoomCard(
      isLoading: false,
      userChatEntity: chat,
      isMe: '${chat.lastMessage.senderId}' == '$_myId',
      isPinned: row.room.pinnedAt != null,
      muted: (row.room.mutedUntil ?? 0) > DateTime.now().millisecondsSinceEpoch,
      selected: _selection.has(row.room.localId),
      onLongPress: () => _toggleSelect(row),
      onTap: _selecting ? () => _toggleSelect(row) : () => _openConversation(chat),
    );
  }

  /// The last row ends above the floating button (its size and the two margins around it), so its time and count stay readable.
  EdgeInsetsGeometry _listPadding(BuildContext context) =>
      context.paddingSymmetric(vertical: AppSpace.sm).copyWith(bottom: 56 + kFloatingActionButtonMargin * 2);

  Widget _empty(String text) => LayoutBuilder(
        builder: (context, box) => ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: [
            SizedBox(
              height: box.maxHeight,
              child: Center(
                child: TextWidget(
                  text,
                  style: context.bodyMedium.colorExt(ColorManager.secondaryText),
                ),
              ),
            ),
          ],
        ),
      );

  int _roomMs(RoomWithLast r) =>
      r.room.updatedAt ?? r.last?.serverCreatedAt ?? 0;
}

class _RowEntry {
  _RowEntry({
    required this.ms,
    this.room,
    this.supportSubtitle,
    this.supportTimeLabel,
    this.adminName,
    this.adminImage,
    this.adminUnread = 0,
    this.pinnedAt = 0,
  });

  final int ms;
  final int pinnedAt;
  final RoomWithLast? room;
  final String? supportSubtitle;
  final String? supportTimeLabel;
  final String? adminName;
  final String? adminImage;
  final int adminUnread;
}

@visibleForTesting
void forgetChatsPageTabMemory() => _ChatsPageState._lastUnreadShown = false;

/// The chats header: the tab pills in the page's own bar slot, so it is painted like every other page header. It reads what the list last showed, for the counts on the pills.
class _ChatsTabsHeader extends StatelessWidget implements PreferredSizeWidget {
  const _ChatsTabsHeader({required this.rooms, required this.tabs});

  final ValueListenable<List<RoomWithLast>> rooms;
  final PreferredSizeWidget Function(List<RoomWithLast> rooms) tabs;

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);

  @override
  Widget build(BuildContext context) => ValueListenableBuilder<List<RoomWithLast>>(
        valueListenable: rooms,
        builder: (context, list, _) => tabs(list),
      );
}

/// The page colour with the app's ONE [ThemeHeader] on it. When [AppScaffold] draws the header itself (a theme is chosen and its bar is shown) this adds none, so the page never has two on top of each other; otherwise ([ownHeader]) it draws it, so the list, the loading page and the selection bar all wear the same header.
class ChatsHeaderBackdrop extends StatelessWidget {
  const ChatsHeaderBackdrop({super.key, required this.ownHeader, required this.child});

  final bool ownHeader;
  final Widget child;

  @override
  Widget build(BuildContext context) => ColoredBox(
        color: ColorManager.scaffoldBg,
        child: Stack(
          children: [
            if (ownHeader) const Positioned(top: 0, left: 0, right: 0, child: ThemeHeader()) else const SizedBox.shrink(),
            child,
          ],
        ),
      );
}
