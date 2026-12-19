/// قائمة المحادثات بشكل حزمة chat 1.21.52 الأصلية (chats_page.dart،
/// المسار /chatsPage): بحث، تبويبا الكل/غير المقروءة، صف تواصل مع
/// الإدارة، تثبيت/كتم/مسح/بلاغ، وزر محادثة جديدة — كلها مربوطة
/// بـWorker الشات وقاعدة البيانات، والاسم الوحيد المختلف Happy Live.
import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import 'chat_api.dart';
import 'chat_assets.dart';
import 'chat_models.dart';
import '../theme/app_themes.dart';
import '../widgets/centered_notification.dart';
import '../widgets/happy_network_image.dart';
import 'messages_page.dart';
import '../pages/public_profile_page.dart';

/// App Go classic Chats tab: All / Unread, search, new chat and the
/// media-settings action, while using Happy Live conversations and profiles.
class ChatsPage extends StatefulWidget {
  const ChatsPage({
    super.key,
    required this.accessToken,
    this.apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
    ),
    this.httpClient,
    this.enableAutoRefresh = true,
    this.onOpenConversation,
    this.onOpenProfile,
  });

  final String accessToken;
  final String apiBase;
  final http.Client? httpClient;
  final bool enableAutoRefresh;
  final ValueChanged<Map<String, dynamic>>? onOpenConversation;
  final ValueChanged<Map<String, dynamic>>? onOpenProfile;

  @override
  State<ChatsPage> createState() => _ChatsPageState();
}

class _ChatsPageState extends State<ChatsPage>
    with TickerProviderStateMixin {
  late TabController _tabs;
  late final http.Client _client;
  late final bool _ownsClient;
  final TextEditingController _search = TextEditingController();
  final FocusNode _searchFocus = FocusNode();
  Timer? _debounce;
  Timer? _refreshTimer;

  List<Map<String, dynamic>> _conversations = const [];
  List<Map<String, dynamic>> _users = const [];
  List<Map<String, dynamic>> _groups = const [];
  bool _loading = true;
  bool _searching = false;
  bool _creatingConversation = false;
  bool _needsPusher = false;
  String _supportName = '';
  String _supportAvatarUrl = '';
  String? _error;
  String? _searchError;

  Map<String, String> get _headers => <String, String>{
        'Authorization': 'Bearer ${widget.accessToken}',
        'Content-Type': 'application/json',
      };

  @override
  void initState() {
    super.initState();
    _tabs = TabController(length: 1, vsync: this);
    _client = widget.httpClient ?? http.Client();
    _ownsClient = widget.httpClient == null;
    _search.addListener(_onSearchChanged);
    _loadConfig();
    _loadConversations();
    if (widget.enableAutoRefresh) {
      _refreshTimer = Timer.periodic(const Duration(seconds: 5), (_) {
        if (mounted && _search.text.trim().length < 2)
          _loadConversations(silent: true);
      });
    }
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _refreshTimer?.cancel();
    _search.removeListener(_onSearchChanged);
    _search.dispose();
    _searchFocus.dispose();
    _tabs.dispose();
    if (_ownsClient) _client.close();
    super.dispose();
  }

  void _onSearchChanged() {
    if (mounted) setState(() {});
    _debounce?.cancel();
    final query = _search.text.trim();
    if (query.length < 2) {
      setState(() {
        _users = const [];
        _groups = const [];
        _searchError = null;
        _searching = false;
      });
      return;
    }
    _debounce =
        Timer(const Duration(milliseconds: 350), () => _runSearch(query));
  }

  Future<void> _loadConversations({bool silent = false}) async {
    if (!silent && mounted) setState(() => _loading = true);
    try {
      final response = await _client
          .get(Uri.parse('${widget.apiBase}/messages/conversations'),
              headers: _headers)
          .timeout(const Duration(seconds: 15));
      final decoded = jsonDecode(response.body);
      if (response.statusCode != 200 ||
          decoded is! Map ||
          decoded['ok'] != true) {
        if (decoded is Map && decoded['error'] == 'chat_needs_pusher') {
          if (mounted) {
            setState(() {
              _needsPusher = true;
              _loading = false;
            });
          }
          return;
        }
        throw StateError('conversations_unavailable');
      }
      final rows = (decoded['conversations'] as List? ?? const [])
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList();
      rows.sort((a, b) {
        final aPinned = a['pinnedAt'] != null;
        final bPinned = b['pinnedAt'] != null;
        if (aPinned != bPinned) return aPinned ? -1 : 1;
        return (b['lastMessageAt'] ?? '')
            .toString()
            .compareTo((a['lastMessageAt'] ?? '').toString());
      });
      if (!mounted) return;
      setState(() {
        _conversations = rows;
        _error = null;
      });
      _syncUnreadTab();
    } catch (_) {
      if (mounted && !silent) setState(() => _error = 'تعذر تحميل الرسائل');
    } finally {
      if (mounted && !silent) setState(() => _loading = false);
    }
  }

  Future<void> _loadConfig() async {
    try {
      final config = await ChatApi(
              accessToken: widget.accessToken,
              apiBase: widget.apiBase,
              client: _client)
          .config();
      if (!mounted) return;
      setState(() {
        _supportName = config.supportName;
        _supportAvatarUrl = config.supportAvatarUrl;
      });
    } on ChatApiException catch (e) {
      if (e.needsPusher && mounted) setState(() => _needsPusher = true);
    } catch (_) {}
  }

  Future<void> _openSupport() async {
    for (final conversation in _conversations) {
      final kind = (conversation['kind'] ?? '').toString();
      if (kind == 'support' || kind == 'official') {
        _openConversation(conversation);
        return;
      }
    }
    try {
      final id = await ChatApi(
              accessToken: widget.accessToken,
              apiBase: widget.apiBase,
              client: _client)
          .createConversation({'kind': 'support'});
      if (!mounted) return;
      _openConversation({
        'id': id,
        'kind': 'support',
        'displayName':
            _supportName.isEmpty ? ChatStrings.officialTeam : _supportName,
        'avatarUrl': _supportAvatarUrl,
      });
      _loadConversations(silent: true);
    } on ChatApiException catch (e) {
      if (mounted) {
        setState(() {
          _needsPusher = e.needsPusher;
          _error = e.needsPusher ? null : e.message;
        });
      }
    }
  }

  void _syncUnreadTab() {
    final hasUnread = _conversations
        .any((item) => ((item['unreadCount'] as num?)?.toInt() ?? 0) > 0);
    if (hasUnread && _tabs.length == 1) {
      final previous = _tabs;
      _tabs = TabController(length: 2, vsync: this);
      previous.dispose();
      setState(() {});
    } else if (!hasUnread && _tabs.length == 2) {
      final previous = _tabs;
      _tabs = TabController(length: 1, vsync: this);
      previous.dispose();
      setState(() {});
    }
  }

  Future<void> _runSearch(String query) async {
    if (!mounted || _search.text.trim() != query) return;
    setState(() {
      _searching = true;
      _searchError = null;
    });
    try {
      final response = await _client
          .get(
              Uri.parse(
                  '${widget.apiBase}/messages/search?q=${Uri.encodeQueryComponent(query)}'),
              headers: _headers)
          .timeout(const Duration(seconds: 12));
      final decoded = jsonDecode(response.body);
      if (response.statusCode != 200 ||
          decoded is! Map ||
          decoded['ok'] != true) {
        throw StateError('search_unavailable');
      }
      if (!mounted || _search.text.trim() != query) return;
      setState(() {
        _users = (decoded['users'] as List? ?? const [])
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList(growable: false);
        _groups = (decoded['groups'] as List? ?? const [])
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList(growable: false);
      });
    } catch (_) {
      if (mounted) setState(() => _searchError = 'تعذر البحث الآن');
    } finally {
      if (mounted) setState(() => _searching = false);
    }
  }

  String _title(Map<String, dynamic> item) =>
      (item['displayName'] ?? item['title'] ?? 'محادثة').toString();

  void _openConversation(Map<String, dynamic> conversation) {
    if (widget.onOpenConversation != null) {
      widget.onOpenConversation!(conversation);
      return;
    }
    final id =
        (conversation['id'] ?? conversation['conversationId'] ?? '').toString();
    if (id.isEmpty) {
      showCenteredNotification(
        context,
        const SnackBar(content: Text('تعذر فتح هذه المحادثة')),
      );
      return;
    }
    Navigator.of(context)
        .push(MaterialPageRoute<void>(
          builder: (_) => MessagesPage(
            accessToken: widget.accessToken,
            conversationId: id,
            title: _title(conversation),
            avatarUrl: (conversation['avatarUrl'] ?? '').toString(),
            otherUserId: (conversation['otherUserId'] ?? '').toString(),
            kind: (conversation['kind'] ?? 'direct').toString(),
            apiBase: widget.apiBase,
          ),
        ))
        .then((_) => _loadConversations(silent: true));
  }

  void _openProfile(Map<String, dynamic> conversation) {
    if (widget.onOpenProfile != null) {
      widget.onOpenProfile!(conversation);
      return;
    }
    final userId = (conversation['otherUserId'] ?? conversation['userId'] ?? '')
        .toString();
    if (userId.isEmpty) {
      showCenteredNotification(
        context,
        const SnackBar(content: Text('تعذر فتح الملف الشخصي')),
      );
      return;
    }
    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => PublicProfilePage(
        name: _title(conversation),
        userId: userId,
        accessToken: widget.accessToken,
        userCode: (conversation['userCode'] ?? '').toString(),
        photoUrl: (conversation['avatarUrl'] ?? '').toString(),
      ),
    ));
  }

  Future<void> _startDirectChat(Map<String, dynamic> user) async {
    if (_creatingConversation) return;
    setState(() => _creatingConversation = true);
    try {
      final response = await _client
          .post(
            Uri.parse('${widget.apiBase}/messages/conversations'),
            headers: _headers,
            body: jsonEncode({'recipientId': user['userId']}),
          )
          .timeout(const Duration(seconds: 15));
      final decoded = jsonDecode(response.body);
      if ((response.statusCode != 200 && response.statusCode != 201) ||
          decoded is! Map ||
          decoded['ok'] != true ||
          decoded['conversationId'] == null) {
        throw StateError(decoded is Map
            ? (decoded['message'] ?? decoded['error']).toString()
            : 'تعذر بدء المحادثة');
      }
      if (!mounted) return;
      _search.clear();
      FocusScope.of(context).unfocus();
      _openConversation({
        'id': decoded['conversationId'],
        'kind': 'direct',
        'displayName': user['name'],
        'otherUserId': user['userId'],
        'userCode': user['userCode'],
        'avatarUrl': user['avatarUrl'],
      });
      _loadConversations(silent: true);
    } catch (error) {
      if (mounted)
        setState(() => _searchError = 'تعذر بدء المحادثة، حاول مرة أخرى');
    } finally {
      if (mounted) setState(() => _creatingConversation = false);
    }
  }

  Future<void> _openGroup(Map<String, dynamic> group) async {
    _openConversation({
      'id': group['conversationId'],
      'kind': 'group',
      'title': group['title'],
      'avatarUrl': '',
    });
  }

  Future<void> _conversationAction(
    Map<String, dynamic> conversation,
    Future<void> Function(ChatApi api, String id) action,
  ) async {
    final id = (conversation['id'] ?? '').toString();
    if (id.isEmpty) return;
    try {
      await action(
          ChatApi(
              accessToken: widget.accessToken,
              apiBase: widget.apiBase,
              client: _client),
          id);
      _loadConversations(silent: true);
    } on ChatApiException catch (e) {
      if (mounted) {
        setState(() {
          _needsPusher = e.needsPusher;
          _error = e.needsPusher ? null : e.message;
        });
      }
    }
  }

  void _showConversationActions(Map<String, dynamic> conversation) {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: HL.card,
      builder: (sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: Icon(Icons.chat_bubble_outline, color: HL.primary),
              title: Text('فتح المحادثة', style: TextStyle(color: HL.text)),
              onTap: () {
                Navigator.pop(sheetContext);
                _openConversation(conversation);
              },
            ),
            ListTile(
              leading: Icon(Icons.push_pin_outlined, color: HL.textSecondary),
              title: Text(
                  conversation['pinnedAt'] != null
                      ? ChatStrings.unpinChat
                      : ChatStrings.pinChat,
                  style: TextStyle(color: HL.text)),
              onTap: () async {
                Navigator.pop(sheetContext);
                await _conversationAction(
                    conversation,
                    (api, id) =>
                        api.pin(id, conversation['pinnedAt'] == null));
              },
            ),
            ListTile(
              leading: Icon(
                  conversation['muted'] == true
                      ? Icons.volume_up_outlined
                      : Icons.volume_off_outlined,
                  color: HL.textSecondary),
              title: Text(
                  conversation['muted'] == true
                      ? ChatStrings.unmuteChat
                      : ChatStrings.muteChat,
                  style: TextStyle(color: HL.text)),
              onTap: () async {
                Navigator.pop(sheetContext);
                await _conversationAction(conversation,
                    (api, id) => api.mute(id, conversation['muted'] != true));
              },
            ),
            ListTile(
              leading:
                  const Icon(Icons.delete_outline, color: Color(0xFFE53E4D)),
              title:
                  Text(ChatStrings.clearChat, style: TextStyle(color: HL.text)),
              onTap: () async {
                Navigator.pop(sheetContext);
                await _conversationAction(
                    conversation, (api, id) => api.clear(id));
              },
            ),
            ListTile(
              leading: const Icon(Icons.delete_forever_outlined,
                  color: Color(0xFFE53E4D)),
              title: Text(ChatStrings.deleteChat,
                  style: TextStyle(color: HL.text)),
              onTap: () async {
                Navigator.pop(sheetContext);
                await _conversationAction(
                    conversation, (api, id) => api.deleteConversation(id));
              },
            ),
          ],
        ),
      ),
    );
  }

  void _showMoreMenu() {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: HL.card,
      builder: (sheetContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: SafeArea(
          child: ListTile(
            leading: Icon(Icons.image_outlined, color: HL.text),
            title: Text(ChatStrings.mediaSettings,
                style: TextStyle(color: HL.text)),
            onTap: () {
              Navigator.pop(sheetContext);
              Navigator.push(
                context,
                MaterialPageRoute(
                    builder: (_) => const _MediaSettingsScreen()),
              );
            },
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final searching = _search.text.trim().length >= 2;
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        floatingActionButton: searching
            ? null
            : FloatingActionButton.small(
                key: const ValueKey('chats_new_chat_button'),
                onPressed: () {
                  _search.clear();
                  _searchFocus.requestFocus();
                },
                backgroundColor: HL.primary,
                foregroundColor: HL.onPrimary,
                tooltip: 'محادثة جديدة',
                child: const Icon(Icons.chat_rounded),
              ),
        body: Column(
          children: [
            const SizedBox(height: 12),
            SizedBox(
              height: 48,
              child: Row(
                children: [
                  Expanded(
                    child: TabBar(
                      controller: _tabs,
                      isScrollable: true,
                      tabAlignment: TabAlignment.start,
                      dividerHeight: 0,
                      overlayColor: WidgetStateColor.transparent,
                      indicatorSize: TabBarIndicatorSize.label,
                      indicator: UnderlineTabIndicator(
                        borderSide: BorderSide(color: HL.primary, width: 4),
                        insets: const EdgeInsets.only(bottom: 2),
                        borderRadius: BorderRadius.circular(20),
                      ),
                      labelPadding:
                          const EdgeInsetsDirectional.only(start: 16, end: 16),
                      labelColor: HL.primary,
                      unselectedLabelColor: HL.textSecondary,
                      labelStyle: const TextStyle(
                          fontSize: 18, fontWeight: FontWeight.w700),
                      tabs: _tabs.length == 2
                          ? const [Tab(text: 'الكل'), Tab(text: 'غير مقروءة')]
                          : const [Tab(text: 'الكل')],
                    ),
                  ),
                  IconButton(
                    key: const ValueKey('chats_more_button'),
                    icon: Icon(Icons.more_vert, color: HL.text),
                    tooltip: 'المزيد',
                    onPressed: _showMoreMenu,
                  ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 10),
              child: TextField(
                key: const ValueKey('chats_chat_search_field'),
                controller: _search,
                focusNode: _searchFocus,
                textInputAction: TextInputAction.search,
                style: TextStyle(color: HL.text),
                decoration: InputDecoration(
                  hintText: 'ابحث عن شخص أو مجموعة',
                  prefixIcon:
                      Icon(Icons.search_rounded, color: HL.textSecondary),
                  suffixIcon: _searching
                      ? const Padding(
                          padding: EdgeInsets.all(14),
                          child: SizedBox(
                              width: 16,
                              height: 16,
                              child: CircularProgressIndicator(strokeWidth: 2)))
                      : _search.text.isNotEmpty
                          ? IconButton(
                              icon: const Icon(Icons.close_rounded),
                              onPressed: _search.clear)
                          : null,
                  filled: true,
                  fillColor: HL.surfaceAlt,
                  border: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(22),
                    borderSide: BorderSide.none,
                  ),
                  contentPadding:
                      const EdgeInsets.symmetric(horizontal: 18, vertical: 12),
                ),
              ),
            ),
            Expanded(
                child: _needsPusher
                    ? _buildUnavailable()
                    : searching
                        ? _buildSearchResults()
                        : _buildConversations()),
          ],
        ),
      ),
    );
  }

  Widget _buildUnavailable() {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 84,
              height: 84,
              decoration:
                  BoxDecoration(color: HL.primary, shape: BoxShape.circle),
              child: Padding(
                padding: const EdgeInsets.all(20),
                child: Image.asset(ChatAssets.chats, color: HL.onPrimary),
              ),
            ),
            const SizedBox(height: 16),
            Text(ChatStrings.unavailable,
                style: TextStyle(
                    color: HL.text,
                    fontSize: 17,
                    fontWeight: FontWeight.w800)),
            const SizedBox(height: 6),
            Text(ChatStrings.unavailableHint,
                style: TextStyle(color: HL.textSecondary)),
          ],
        ),
      ),
    );
  }

  Widget _supportRow() {
    final name =
        _supportName.isEmpty ? ChatStrings.officialTeam : _supportName;
    return InkWell(
      key: const ValueKey('chats_support_row'),
      onTap: _openSupport,
      child: SizedBox(
        height: 70,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
          child: Row(
            children: [
              if (_supportAvatarUrl.isNotEmpty)
                HappyNetworkAvatar(url: _supportAvatarUrl, size: 52)
              else
                Container(
                  width: 52,
                  height: 52,
                  decoration: BoxDecoration(
                      color: HL.primary, shape: BoxShape.circle),
                  child: Padding(
                    padding: const EdgeInsets.all(12),
                    child: Image.asset(ChatAssets.chats, color: HL.onPrimary),
                  ),
                ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Row(
                      children: [
                        Flexible(
                          child: Text(name,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                  color: HL.text,
                                  fontSize: 16,
                                  fontWeight: FontWeight.w700)),
                        ),
                        const SizedBox(width: 6),
                        Container(
                          padding: const EdgeInsets.symmetric(
                              horizontal: 7, vertical: 2),
                          decoration: BoxDecoration(
                            color: HL.primary.withOpacity(.15),
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: Text(ChatStrings.officialTeam,
                              style: TextStyle(
                                  color: HL.primary,
                                  fontSize: 10,
                                  fontWeight: FontWeight.w800)),
                        ),
                      ],
                    ),
                    const SizedBox(height: 4),
                    Text('تواصل مع الإدارة',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style:
                            TextStyle(color: HL.textSecondary, fontSize: 13)),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildConversations() {
    return TabBarView(
      controller: _tabs,
      children: _tabs.length == 2
          ? [
              _conversationList(_conversations, showSupport: true),
              _conversationList(_conversations.where(_isUnread).toList())
            ]
          : [_conversationList(_conversations, showSupport: true)],
    );
  }

  bool _isUnread(Map<String, dynamic> item) =>
      ((item['unreadCount'] as num?)?.toInt() ?? 0) > 0;

  Widget _conversationList(List<Map<String, dynamic>> conversations,
      {bool showSupport = false}) {
    if (_loading && _conversations.isEmpty)
      return const Center(child: CircularProgressIndicator());
    return RefreshIndicator(
      color: HL.primary,
      backgroundColor: HL.card,
      onRefresh: () => _loadConversations(),
      child: _error != null && _conversations.isEmpty
          ? ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              children: [
                const SizedBox(height: 80),
                Icon(Icons.chat_bubble_outline_rounded,
                    size: 60, color: HL.textSecondary),
                Text(_error!,
                    textAlign: TextAlign.center,
                    style: TextStyle(color: HL.textSecondary)),
                TextButton(
                    onPressed: () => _loadConversations(),
                    child: Text('إعادة المحاولة',
                        style: TextStyle(color: HL.primary))),
              ],
            )
          : conversations.isEmpty && !showSupport
              ? ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  children: [
                    const SizedBox(height: 80),
                    Center(
                      child: Container(
                        width: 84,
                        height: 84,
                        decoration: BoxDecoration(
                            color: HL.primary, shape: BoxShape.circle),
                        child: Padding(
                          padding: const EdgeInsets.all(20),
                          child:
                              Image.asset(ChatAssets.chats, color: HL.onPrimary),
                        ),
                      ),
                    ),
                    const SizedBox(height: 12),
                    Text(ChatStrings.noChats,
                        textAlign: TextAlign.center,
                        style:
                            TextStyle(color: HL.textSecondary, fontSize: 16)),
                  ],
                )
              : ListView.builder(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.only(bottom: 72),
                  itemCount: conversations.length + (showSupport ? 1 : 0),
                  itemBuilder: (context, index) {
                    if (showSupport && index == 0) return _supportRow();
                    final conversation =
                        conversations[index - (showSupport ? 1 : 0)];
                    final unread =
                        ((conversation['unreadCount'] as num?)?.toInt() ?? 0);
                    final kind = (conversation['kind'] ?? 'direct').toString();
                    return ListTile(
                      key: ValueKey(
                          'chats_conversation_${conversation['id']}'),
                      onTap: () => _openConversation(conversation),
                      onLongPress: () => _showConversationActions(conversation),
                      leading: GestureDetector(
                        key: ValueKey(
                            'chats_conversation_avatar_${conversation['id']}'),
                        onTap: kind == 'direct'
                            ? () => _openProfile(conversation)
                            : () => _openConversation(conversation),
                        child: HappyNetworkAvatar(
                          url: (conversation['avatarUrl'] ?? '').toString(),
                          size: 52,
                          fallback: Icon(
                              kind == 'group'
                                  ? Icons.groups_rounded
                                  : Icons.person_rounded,
                              color: HL.primary),
                        ),
                      ),
                      title: Text(_title(conversation),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                              color: HL.text,
                              fontSize: 16,
                              fontWeight: unread > 0
                                  ? FontWeight.w700
                                  : FontWeight.w400)),
                      subtitle: Text(
                          conversation['lastMessageDeleted'] == true
                              ? ChatStrings.messageWasDeleted
                              : '${conversation['lastMessageMine'] == true ? '${ChatStrings.you}: ' : ''}${(conversation['lastMessage'] ?? 'ابدأ المحادثة الآن')}',
                          
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style:
                              TextStyle(color: HL.textSecondary, fontSize: 13)),
                      trailing: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        crossAxisAlignment: CrossAxisAlignment.end,
                        children: [
                          Text(
                              _relativeTime((conversation['lastMessageAt'] ??
                                      conversation['updatedAt'] ??
                                      '')
                                  .toString()),
                              style: TextStyle(
                                  color: unread > 0 &&
                                          conversation['muted'] != true
                                      ? HL.primary
                                      : HL.textSecondary,
                                  fontSize: 11)),
                          const SizedBox(height: 6),
                          Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              if (conversation['muted'] == true)
                                Icon(Icons.volume_off_rounded,
                                    size: 15, color: HL.textSecondary),
                              if (conversation['pinnedAt'] != null)
                                Icon(Icons.push_pin,
                                    size: 16, color: HL.textSecondary),
                              if (unread > 0) ...[
                                const SizedBox(width: 4),
                                Container(
                                  constraints:
                                      const BoxConstraints(minWidth: 20),
                                  padding: const EdgeInsets.symmetric(
                                      horizontal: 6, vertical: 2),
                                  decoration: BoxDecoration(
                                      color: conversation['muted'] == true
                                          ? HL.textSecondary
                                          : HL.primary,
                                      borderRadius: BorderRadius.circular(12)),
                                  child: Text(unread > 99 ? '99+' : '$unread',
                                      textAlign: TextAlign.center,
                                      style: TextStyle(
                                          color: HL.onPrimary,
                                          fontSize: 11,
                                          fontWeight: FontWeight.bold)),
                                ),
                              ],
                            ],
                          ),
                        ],
                      ),
                    );
                  },
                ),
    );
  }

  Widget _buildSearchResults() {
    if (_searchError != null) {
      return Center(
          child:
              Text(_searchError!, style: TextStyle(color: HL.textSecondary)));
    }
    if (_searching && _users.isEmpty && _groups.isEmpty) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_users.isEmpty && _groups.isEmpty) {
      return Center(
          child:
              Text('لا توجد نتائج', style: TextStyle(color: HL.textSecondary)));
    }
    return ListView(
      children: [
        ..._users.map((user) => ListTile(
              key: ValueKey('chats_search_user_${user['userId']}'),
              leading: GestureDetector(
                onTap: () => _openProfile({
                  'otherUserId': user['userId'],
                  'displayName': user['name'],
                  'userCode': user['userCode'],
                  'avatarUrl': user['avatarUrl'],
                }),
                child: HappyNetworkAvatar(
                  url: (user['avatarUrl'] ?? '').toString(),
                  size: 46,
                  fallback: Icon(Icons.person_rounded, color: HL.primary),
                ),
              ),
              title: Text((user['name'] ?? 'مستخدم').toString(),
                  style: TextStyle(color: HL.text)),
              subtitle: Text('ID: ${user['userCode'] ?? ''}',
                  style: TextStyle(color: HL.textSecondary)),
              trailing: _creatingConversation
                  ? const SizedBox(
                      width: 20,
                      height: 20,
                      child: CircularProgressIndicator(strokeWidth: 2))
                  : Icon(Icons.chat_bubble_outline_rounded, color: HL.primary),
              onTap: () => _startDirectChat(user),
            )),
        ..._groups.map((group) => ListTile(
              key: ValueKey('chats_search_group_${group['conversationId']}'),
              leading: Icon(Icons.groups_rounded, color: HL.primary, size: 42),
              title: Text((group['title'] ?? 'مجموعة').toString(),
                  style: TextStyle(color: HL.text)),
              subtitle: Text('${group['memberCount'] ?? 0} أعضاء',
                  style: TextStyle(color: HL.textSecondary)),
              onTap: () => _openGroup(group),
            )),
      ],
    );
  }

  String _relativeTime(String value) {
    final date = DateTime.tryParse(value)?.toLocal();
    if (date == null) return '';
    final diff = DateTime.now().difference(date);
    if (diff.inMinutes < 1) return 'الآن';
    if (diff.inMinutes < 60) return '${diff.inMinutes} د';
    if (diff.inHours < 24) return '${diff.inHours} س';
    if (diff.inDays < 7) return '${diff.inDays} ي';
    return '${date.day}/${date.month}';
  }
}


/// إعدادات الوسائط كما في حزمة chat (media_settings_screen.dart):
/// التحميل التلقائي للصور والفيديو ومتى يتم، محفوظة محليًا.
class _MediaSettingsScreen extends StatefulWidget {
  const _MediaSettingsScreen();

  @override
  State<_MediaSettingsScreen> createState() => _MediaSettingsScreenState();
}

class _MediaSettingsScreenState extends State<_MediaSettingsScreen> {
  bool _autoPhotos = true;
  bool _autoVideos = false;
  String _policy = 'always';
  bool _loaded = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final prefs = await SharedPreferences.getInstance();
    if (!mounted) return;
    setState(() {
      _autoPhotos = prefs.getBool('chat_auto_download_photos') ?? true;
      _autoVideos = prefs.getBool('chat_auto_download_videos') ?? false;
      _policy = prefs.getString('chat_media_network_policy') ?? 'always';
      _loaded = true;
    });
  }

  Future<void> _setAuto(String key, bool value) async {
    setState(() {
      if (key == 'chat_auto_download_photos') {
        _autoPhotos = value;
      } else {
        _autoVideos = value;
      }
    });
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool(key, value);
  }

  Future<void> _setPolicy(String value) async {
    setState(() => _policy = value);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('chat_media_network_policy', value);
  }

  Widget _section(String text) => Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(16, 16, 16, 4),
        child: Text(text,
            style: TextStyle(
                color: HL.text, fontSize: 15, fontWeight: FontWeight.w700)),
      );

  Widget _switchTile(Key key, String title, String subtitle, bool value,
          ValueChanged<bool> onChanged) =>
      Container(
        key: key,
        margin: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
        decoration: BoxDecoration(
            color: HL.surfaceAlt, borderRadius: BorderRadius.circular(12)),
        child: Row(children: [
          Expanded(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                Text(title, style: TextStyle(color: HL.text, fontSize: 16)),
                Text(subtitle,
                    style: TextStyle(color: HL.textSecondary, fontSize: 13)),
              ])),
          Switch(value: value, onChanged: onChanged),
        ]),
      );

  Widget _radioTile(String title, String subtitle, String value) {
    final selected = _policy == value;
    return InkWell(
      onTap: () => _setPolicy(value),
      child: Container(
        margin: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        decoration: BoxDecoration(
          color: selected ? HL.primary.withValues(alpha: 0.10) : HL.surfaceAlt,
          borderRadius: BorderRadius.circular(12),
          border: Border.all(
              color: selected ? HL.primary : Colors.transparent),
        ),
        child: Row(children: [
          Icon(
              selected
                  ? Icons.radio_button_checked
                  : Icons.radio_button_off,
              color: selected ? HL.primary : HL.textSecondary,
              size: 22),
          const SizedBox(width: 12),
          Expanded(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                Text(title, style: TextStyle(color: HL.text, fontSize: 16)),
                Text(subtitle,
                    style: TextStyle(color: HL.textSecondary, fontSize: 13)),
              ])),
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        appBar: AppBar(
          backgroundColor: HL.background,
          foregroundColor: HL.text,
          elevation: 0,
          title: Text(ChatStrings.mediaSettings),
        ),
        body: !_loaded
            ? const Center(child: CircularProgressIndicator())
            : ListView(
                padding: const EdgeInsets.symmetric(vertical: 8),
                children: [
                  _section('التحميل التلقائي'),
                  _switchTile(
                    const ValueKey('auto_download_photos'),
                    'تحميل تلقائي للصور',
                    _autoPhotos
                        ? 'الصور تُحمَّل تلقائيًا'
                        : 'يجب الضغط على الوسائط لتحميلها (يوفّر المزيد من البيانات)',
                    _autoPhotos,
                    (v) => _setAuto('chat_auto_download_photos', v),
                  ),
                  _switchTile(
                    const ValueKey('auto_download_videos'),
                    'تحميل تلقائي للفيديو',
                    _autoVideos
                        ? 'الفيديوهات تُحمَّل تلقائيًا'
                        : 'يجب الضغط على الوسائط لتحميلها (يوفّر المزيد من البيانات)',
                    _autoVideos,
                    (v) => _setAuto('chat_auto_download_videos', v),
                  ),
                  Padding(
                    padding: const EdgeInsets.symmetric(
                        horizontal: 16, vertical: 4),
                    child: Text('الرسائل الصوتية تُحمَّل تلقائيًا دائمًا',
                        style:
                            TextStyle(color: HL.textSecondary, fontSize: 13)),
                  ),
                  if (_autoPhotos || _autoVideos) ...[
                    _section('متى يتم التحميل التلقائي'),
                    _radioTile('دائمًا', 'Wi-Fi + بيانات الجوال', 'always'),
                    _radioTile('Wi-Fi فقط', 'يوفّر بيانات الجوال', 'wifiOnly'),
                    _radioTile('بيانات الجوال فقط',
                        'مفيد إذا كان Wi-Fi محدودًا', 'mobileOnly'),
                  ],
                ],
              ),
      ),
    );
  }
}
