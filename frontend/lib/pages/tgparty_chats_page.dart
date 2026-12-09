import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../theme/app_themes.dart';
import '../widgets/feature_soon.dart';
import '../widgets/happy_network_image.dart';
import 'private_chat_page.dart';
import 'public_profile_page.dart';

/// TGParty's classic Chats tab: All / Unread, search, new chat and the
/// media-settings action, while using Happy Live conversations and profiles.
class TGPartyChatsPage extends StatefulWidget {
  const TGPartyChatsPage({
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
  State<TGPartyChatsPage> createState() => _TGPartyChatsPageState();
}

class _TGPartyChatsPageState extends State<TGPartyChatsPage>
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
        throw StateError('conversations_unavailable');
      }
      final rows = (decoded['conversations'] as List? ?? const [])
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList(growable: false);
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
      showFeatureSoon(context);
      return;
    }
    Navigator.of(context)
        .push(MaterialPageRoute<void>(
          builder: (_) => PrivateChatPage(
            accessToken: widget.accessToken,
            conversationId: id,
            title: _title(conversation),
            avatarUrl: (conversation['avatarUrl'] ?? '').toString(),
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
      showFeatureSoon(context);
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
              title: Text('تثبيت المحادثة', style: TextStyle(color: HL.text)),
              onTap: () {
                Navigator.pop(sheetContext);
                showFeatureSoon(context);
              },
            ),
            ListTile(
              leading:
                  const Icon(Icons.delete_outline, color: Colors.redAccent),
              title: Text('حذف المحادثة', style: TextStyle(color: HL.text)),
              onTap: () {
                Navigator.pop(sheetContext);
                showFeatureSoon(context);
              },
            ),
          ],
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
                key: const ValueKey('tgparty_new_chat_button'),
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
                  PopupMenuButton<String>(
                    key: const ValueKey('tgparty_chat_more_button'),
                    color: HL.card,
                    icon: Icon(Icons.more_vert_rounded, color: HL.primary),
                    onSelected: (_) => showFeatureSoon(context),
                    itemBuilder: (_) => [
                      PopupMenuItem<String>(
                        value: 'media',
                        child: Text('إعدادات الوسائط',
                            style: TextStyle(color: HL.text)),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 10),
              child: TextField(
                key: const ValueKey('tgparty_chat_search_field'),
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
                child:
                    searching ? _buildSearchResults() : _buildConversations()),
          ],
        ),
      ),
    );
  }

  Widget _buildConversations() {
    return TabBarView(
      controller: _tabs,
      children: _tabs.length == 2
          ? [
              _conversationList(_conversations),
              _conversationList(_conversations.where(_isUnread).toList())
            ]
          : [_conversationList(_conversations)],
    );
  }

  bool _isUnread(Map<String, dynamic> item) =>
      ((item['unreadCount'] as num?)?.toInt() ?? 0) > 0;

  Widget _conversationList(List<Map<String, dynamic>> conversations) {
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
          : conversations.isEmpty
              ? ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  children: [
                    const SizedBox(height: 80),
                    Icon(Icons.forum_outlined,
                        size: 64, color: HL.textSecondary),
                    const SizedBox(height: 12),
                    Text('لا توجد محادثات',
                        textAlign: TextAlign.center,
                        style:
                            TextStyle(color: HL.textSecondary, fontSize: 16)),
                  ],
                )
              : ListView.builder(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.only(bottom: 72),
                  itemCount: conversations.length,
                  itemBuilder: (context, index) {
                    final conversation = conversations[index];
                    final unread =
                        ((conversation['unreadCount'] as num?)?.toInt() ?? 0);
                    final kind = (conversation['kind'] ?? 'direct').toString();
                    return ListTile(
                      key: ValueKey(
                          'tgparty_conversation_${conversation['id']}'),
                      onTap: () => _openConversation(conversation),
                      onLongPress: () => _showConversationActions(conversation),
                      leading: GestureDetector(
                        key: ValueKey(
                            'tgparty_conversation_avatar_${conversation['id']}'),
                        onTap: kind == 'direct'
                            ? () => _openProfile(conversation)
                            : () => _openConversation(conversation),
                        child: HappyNetworkAvatar(
                          url: (conversation['avatarUrl'] ?? '').toString(),
                          size: 48,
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
                              color: HL.text, fontWeight: FontWeight.w600)),
                      subtitle: Text(
                          (conversation['lastMessage'] ?? 'ابدأ المحادثة الآن')
                              .toString(),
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
                                  color: HL.textSecondary, fontSize: 11)),
                          const SizedBox(height: 6),
                          if (unread > 0)
                            Container(
                              constraints: const BoxConstraints(minWidth: 20),
                              padding: const EdgeInsets.symmetric(
                                  horizontal: 6, vertical: 2),
                              decoration: BoxDecoration(
                                  color: HL.primary,
                                  borderRadius: BorderRadius.circular(12)),
                              child: Text('$unread',
                                  textAlign: TextAlign.center,
                                  style: TextStyle(
                                      color: HL.onPrimary,
                                      fontSize: 11,
                                      fontWeight: FontWeight.bold)),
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
              key: ValueKey('tgparty_search_user_${user['userId']}'),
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
              key: ValueKey('tgparty_search_group_${group['conversationId']}'),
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
