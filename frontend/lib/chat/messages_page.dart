/// شاشة المحادثة بشكل حزمة chat 1.21.52 الأصلية (messages_page.dart،
/// المسار /messages_page): فقاعات، رد/تعديل/حذف لي وللجميع/تفاعل/
/// بلاغ/حظر، إرفاق صورة، مؤشر كتابة وحضور عبر Pusher، وإرسال
/// متفائل مع إعادة إرسال عند الفشل — مربوطة بقاعدة البيانات.
import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';

import 'chat_api.dart';
import 'chat_assets.dart';
import 'chat_models.dart';
import 'chat_outbox.dart';
import 'pusher_bridge.dart';
import '../theme/app_themes.dart';
import '../widgets/centered_notification.dart';
import '../widgets/happy_network_image.dart';

/// شاشة المحادثة بشكل حزمة الشات الأصلية: رأس بالصورة والاسم وحالة
/// الكتابة/الاتصال، فقاعات بالوقت وحالة الإرسال والرد والريأكشن،
/// وشريط كتابة بالإرفاق والإرسال. المزامنة بـ Pusher عند توفره
/// وبالـ polling حسب serverSeq دائمًا.
class MessagesPage extends StatefulWidget {
  const MessagesPage({
    super.key,
    required this.accessToken,
    required this.conversationId,
    required this.title,
    this.avatarUrl = '',
    this.otherUserId = '',
    this.kind = 'direct',
    this.apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
    ),
  });

  final String accessToken;
  final String conversationId;
  final String title;
  final String avatarUrl;
  final String otherUserId;
  final String kind;
  final String apiBase;

  static const String apiBaseDefault =
      'https://happy-live-api.taher616270.workers.dev/api/v1';

  bool get isSupport => kind == 'support' || kind == 'official';

  @override
  State<MessagesPage> createState() => _MessagesPageState();
}

class _MessagesPageState extends State<MessagesPage> {
  late final ChatApi _api =
      ChatApi(accessToken: widget.accessToken, apiBase: widget.apiBase);
  final TextEditingController _input = TextEditingController();
  final ScrollController _scroll = ScrollController();
  Timer? _pollTimer;
  Timer? _pusherTimer;
  Timer? _typingTimer;
  bool _loading = true;
  bool _sending = false;
  bool _uploading = false;
  bool _needsPusher = false;
  bool _peerTyping = false;
  bool _peerOnline = false;
  String? _error;
  String _currentUserId = '';
  String _connection = '';
  ChatConfig? _config;
  ChatMessage? _replyTo;
  List<ChatMessage> _messages = [];

  int? get _lastSeq {
    int? seq;
    for (final m in _messages) {
      if (m.serverSeq != null && (seq == null || m.serverSeq! > seq)) {
        seq = m.serverSeq;
      }
    }
    return seq;
  }

  @override
  void initState() {
    super.initState();
    _input.addListener(_onInputChanged);
    _bootstrap();
    _pollTimer =
        Timer.periodic(const Duration(seconds: 3), (_) => _sync());
    _pusherTimer = Timer.periodic(
        const Duration(milliseconds: 700), (_) => _drainPusher());
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _pusherTimer?.cancel();
    _typingTimer?.cancel();
    if (_currentUserId.isNotEmpty && widget.otherUserId.isNotEmpty) {
      ChatPusherBridge.unsubscribe(
          ChatChannels.dm(_currentUserId, widget.otherUserId));
      ChatPusherBridge.unsubscribe(
          ChatChannels.presence(_currentUserId, widget.otherUserId));
      ChatPusherBridge.unsubscribe(
          ChatChannels.typing(_currentUserId, widget.otherUserId));
    }
    _input.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _bootstrap() async {
    try {
      _config = await _api.config();
    } on ChatApiException catch (e) {
      if (e.needsPusher) {
        if (mounted) {
          setState(() {
            _needsPusher = true;
            _loading = false;
          });
        }
        return;
      }
    } catch (_) {}
    await _loadInitial();
    await _restoreOutbox();
    _connectPusher();
  }

  void _connectPusher() {
    final config = _config;
    if (config == null ||
        !config.pusherConfigured ||
        config.pusherKey.isEmpty ||
        _currentUserId.isEmpty) {
      return;
    }
    final state = ChatPusherBridge.connect(
      key: config.pusherKey,
      cluster: config.pusherCluster,
      authEndpoint: '${widget.apiBase}/chat/pusher/auth',
      token: widget.accessToken,
    );
    if (mounted) setState(() => _connection = state);
    ChatPusherBridge.subscribe(ChatChannels.user(_currentUserId));
    if (widget.otherUserId.isNotEmpty) {
      ChatPusherBridge.subscribe(
          ChatChannels.dm(_currentUserId, widget.otherUserId));
      ChatPusherBridge.subscribe(
          ChatChannels.presence(_currentUserId, widget.otherUserId));
      ChatPusherBridge.subscribe(
          ChatChannels.typing(_currentUserId, widget.otherUserId));
    }
  }

  void _drainPusher() {
    final events = ChatPusherBridge.drainEvents();
    if (events.isEmpty) return;
    var changed = false;
    for (final event in events) {
      final name = (event['event'] ?? '').toString();
      final data = event['data'];
      if (name == 'connection' && data is Map) {
        final state = (data['state'] ?? '').toString();
        if (mounted && state != _connection) {
          setState(() => _connection = state);
        }
        if (state == 'connected') _sync();
      } else if (name == 'client-typing') {
        if (mounted) {
          setState(() => _peerTyping = true);
          _typingTimer?.cancel();
          _typingTimer = Timer(const Duration(seconds: 3), () {
            if (mounted) setState(() => _peerTyping = false);
          });
        }
      } else if (name.contains('member_added') ||
          name == 'pusher:subscription_succeeded') {
        if (mounted) setState(() => _peerOnline = true);
      } else if (name.contains('member_removed')) {
        if (mounted) setState(() => _peerOnline = false);
      } else if (name.contains('message') ||
          name.contains('chat-updated') ||
          name.contains('deleted') ||
          name.contains('edited') ||
          name.contains('reacted') ||
          name.contains('seen')) {
        changed = true;
      }
    }
    if (changed) _sync();
  }

  void _onInputChanged() {
    if (mounted) setState(() {});
    if (_currentUserId.isNotEmpty && widget.otherUserId.isNotEmpty) {
      ChatPusherBridge.triggerTyping(
          ChatChannels.typing(_currentUserId, widget.otherUserId),
          _currentUserId);
    }
  }

  Future<void> _loadInitial() async {
    try {
      final result = await _api.messages(widget.conversationId, limit: 100);
      if (!mounted) return;
      setState(() {
        _currentUserId = result.currentUserId;
        _messages = result.messages;
        _loading = false;
        _error = null;
      });
      _markRead();
      _scrollToLatest();
    } on ChatApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _needsPusher = e.needsPusher;
        _error = e.needsPusher ? null : e.message;
      });
    }
  }

  Future<void> _restoreOutbox() async {
    final entries = await ChatOutbox.load(widget.conversationId);
    if (entries.isEmpty || !mounted) return;
    setState(() {
      for (final entry in entries) {
        if (_messages.any((m) => m.clientKey == entry.clientKey)) {
          ChatOutbox.remove(entry.clientKey);
          continue;
        }
        _messages.add(ChatMessage(
          id: 'local-${entry.clientKey}',
          senderId: _currentUserId,
          senderName: '',
          senderAvatar: '',
          kind: entry.kind,
          text: entry.text,
          mediaUrl: entry.mediaUrl ?? '',
          serverSeq: null,
          clientKey: entry.clientKey,
          replyToId: entry.replyToId,
          createdAt: DateTime.tryParse(entry.createdAt)?.toLocal(),
          sendState: ChatSendState.failed,
        ));
      }
    });
  }

  Future<void> _sync() async {
    if (_needsPusher) return;
    try {
      final result = await _api.messages(widget.conversationId,
          sinceSeq: _lastSeq, limit: 100);
      if (!mounted) return;
      final next = [..._messages];
      var changed = false;
      for (final incoming in result.messages) {
        final byId = next.indexWhere((m) => m.id == incoming.id);
        if (byId >= 0) {
          if (next[byId].text != incoming.text ||
              next[byId].isDeleted != incoming.isDeleted ||
              next[byId].reactions.length != incoming.reactions.length) {
            next[byId] = incoming;
            changed = true;
          }
          continue;
        }
        final byKey = incoming.clientKey.isEmpty
            ? -1
            : next.indexWhere((m) => m.clientKey == incoming.clientKey);
        if (byKey >= 0) {
          next[byKey] = incoming;
          ChatOutbox.remove(incoming.clientKey);
        } else {
          next.add(incoming);
        }
        changed = true;
      }
      if (changed) {
        next.sort((a, b) {
          final seq =
              (a.serverSeq ?? 1 << 62).compareTo(b.serverSeq ?? 1 << 62);
          if (seq != 0) return seq;
          return (a.createdAt ?? DateTime(0))
              .compareTo(b.createdAt ?? DateTime(0));
        });
        setState(() {
          _messages = next;
          if (result.currentUserId.isNotEmpty) {
            _currentUserId = result.currentUserId;
          }
        });
        _markRead();
        _scrollToLatest();
      }
    } on ChatApiException catch (e) {
      if (e.needsPusher && mounted) setState(() => _needsPusher = true);
    } catch (_) {}
  }

  void _markRead() {
    final seq = _lastSeq;
    if (seq != null) {
      _api.markRead(widget.conversationId, seq).catchError((_) {});
    }
  }

  void _scrollToLatest() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) {
        _scroll.jumpTo(_scroll.position.maxScrollExtent);
      }
    });
  }

  Future<void> _send({String? mediaUrl}) async {
    final text = _input.text.trim();
    if ((text.isEmpty && mediaUrl == null) || _sending) return;
    final clientKey = ChatOutbox.newClientKey();
    final replyToId = _replyTo?.id;
    final local = ChatMessage(
      id: 'local-$clientKey',
      senderId: _currentUserId,
      senderName: '',
      senderAvatar: '',
      kind: mediaUrl != null ? 'image' : 'text',
      text: text,
      mediaUrl: mediaUrl ?? '',
      serverSeq: null,
      clientKey: clientKey,
      replyToId: replyToId,
      createdAt: DateTime.now(),
      sendState: ChatSendState.sending,
    );
    await ChatOutbox.add(ChatOutboxEntry(
      conversationId: widget.conversationId,
      clientKey: clientKey,
      text: text,
      kind: local.kind,
      mediaUrl: mediaUrl,
      replyToId: replyToId,
      createdAt: DateTime.now().toUtc().toIso8601String(),
    ));
    if (!mounted) return;
    setState(() {
      _sending = true;
      _messages.add(local);
      _replyTo = null;
    });
    _input.clear();
    _scrollToLatest();
    try {
      final sent = await _api.sendMessage(
        widget.conversationId,
        text: text,
        kind: local.kind,
        mediaUrl: mediaUrl,
        clientKey: clientKey,
        replyToId: replyToId,
      );
      await ChatOutbox.remove(clientKey);
      if (!mounted) return;
      setState(() {
        final index = _messages.indexWhere((m) => m.clientKey == clientKey);
        if (index >= 0) {
          _messages[index] =
              sent ?? local.copyWith(sendState: ChatSendState.sent);
        }
      });
      _sync();
    } on ChatApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _needsPusher = e.needsPusher;
        final index = _messages.indexWhere((m) => m.clientKey == clientKey);
        if (index >= 0) {
          _messages[index] =
              _messages[index].copyWith(sendState: ChatSendState.failed);
        }
      });
      if (!e.needsPusher) _notify(e.message);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _resend(ChatMessage message) async {
    setState(() => _messages.removeWhere((m) => m.clientKey == message.clientKey));
    _input.text = message.text;
    await _send(mediaUrl: message.mediaUrl.isEmpty ? null : message.mediaUrl);
  }

  Future<void> _pickAndSendImage() async {
    if (_uploading) return;
    try {
      final picked = await ImagePicker().pickImage(
        source: ImageSource.gallery,
        imageQuality: 84,
        maxWidth: 1920,
        maxHeight: 1920,
      );
      if (picked == null) return;
      final bytes = await picked.readAsBytes();
      if (bytes.isEmpty) throw Exception('تعذر قراءة الصورة المحددة');
      if (bytes.length > 10 * 1024 * 1024) {
        throw Exception('حجم الصورة يتجاوز 10 ميجابايت');
      }
      if (!mounted) return;
      setState(() => _uploading = true);
      final headers = {
        'Authorization': 'Bearer ${widget.accessToken}',
        'Content-Type': 'application/json',
      };
      final authResponse = await http
          .get(Uri.parse('${widget.apiBase}/imagekit/auth'), headers: headers)
          .timeout(const Duration(seconds: 10));
      final authData = jsonDecode(authResponse.body);
      if (authResponse.statusCode != 200 ||
          authData is! Map ||
          authData['token'] == null ||
          authData['signature'] == null ||
          authData['expire'] == null ||
          authData['publicKey'] == null) {
        throw Exception('تعذر تجهيز رفع الصورة');
      }
      final uploadRequest = http.MultipartRequest(
          'POST', Uri.parse('https://upload.imagekit.io/api/v1/files/upload'));
      uploadRequest.fields.addAll({
        'fileName': picked.name,
        'folder': '/happy-live/chat',
        'useUniqueFileName': 'true',
        'publicKey': authData['publicKey'].toString(),
        'token': authData['token'].toString(),
        'expire': authData['expire'].toString(),
        'signature': authData['signature'].toString(),
      });
      uploadRequest.files.add(
          http.MultipartFile.fromBytes('file', bytes, filename: picked.name));
      final uploadResponse = await http.Response.fromStream(
          await uploadRequest.send().timeout(const Duration(seconds: 60)));
      final uploadData = jsonDecode(uploadResponse.body);
      final imageUrl =
          uploadData is Map ? (uploadData['url'] ?? '').toString() : '';
      if (uploadResponse.statusCode != 200 || !imageUrl.startsWith('https://')) {
        throw Exception('فشل رفع الصورة');
      }
      await _send(mediaUrl: imageUrl);
    } catch (error) {
      if (mounted) _notify(error.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  void _notify(String message) {
    showCenteredNotification(context, SnackBar(content: Text(message)));
  }

  Future<void> _messageActions(ChatMessage message) async {
    final mine = message.senderId == _currentUserId;
    await showModalBottomSheet<void>(
      context: context,
      backgroundColor: HL.card,
      shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 10),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceEvenly,
                children: [
                  for (final emoji in ['❤️', '😂', '😮', '😢', '🙏', '👍'])
                    InkWell(
                      onTap: () async {
                        Navigator.pop(sheetContext);
                        try {
                          await _api.react(message.id, emoji);
                          _sync();
                        } on ChatApiException catch (e) {
                          if (mounted) _notify(e.message);
                        }
                      },
                      child: Padding(
                        padding: const EdgeInsets.all(6),
                        child:
                            Text(emoji, style: const TextStyle(fontSize: 26)),
                      ),
                    ),
                ],
              ),
            ),
            ListTile(
              leading: Icon(Icons.reply_rounded, color: HL.primary),
              title: Text(ChatStrings.reply, style: TextStyle(color: HL.text)),
              onTap: () {
                Navigator.pop(sheetContext);
                setState(() => _replyTo = message);
              },
            ),
            if (message.text.isNotEmpty)
              ListTile(
                leading: Icon(Icons.copy_rounded, color: HL.textSecondary),
                title: Text(ChatStrings.copy, style: TextStyle(color: HL.text)),
                onTap: () {
                  Navigator.pop(sheetContext);
                  Clipboard.setData(ClipboardData(text: message.text));
                  _notify(ChatStrings.copied);
                },
              ),
            if (mine && !message.isDeleted)
              ListTile(
                leading: Icon(Icons.edit_rounded, color: HL.textSecondary),
                title: Text(ChatStrings.edit, style: TextStyle(color: HL.text)),
                onTap: () {
                  Navigator.pop(sheetContext);
                  _editMessage(message);
                },
              ),
            ListTile(
              leading:
                  const Icon(Icons.delete_outline, color: Colors.redAccent),
              title: Text(ChatStrings.deleteForMe,
                  style: TextStyle(color: HL.text)),
              onTap: () {
                Navigator.pop(sheetContext);
                _deleteMessage(message, forAll: false);
              },
            ),
            if (mine)
              ListTile(
                leading: const Icon(Icons.delete_forever_outlined,
                    color: Colors.redAccent),
                title: Text(ChatStrings.deleteForAll,
                    style: TextStyle(color: HL.text)),
                onTap: () {
                  Navigator.pop(sheetContext);
                  _deleteMessage(message, forAll: true);
                },
              ),
            if (!mine)
              ListTile(
                leading: Icon(Icons.flag_outlined, color: HL.textSecondary),
                title: Text(ChatStrings.reportUser,
                    style: TextStyle(color: HL.text)),
                onTap: () {
                  Navigator.pop(sheetContext);
                  _report(message);
                },
              ),
          ],
        ),
      ),
    );
  }

  Future<void> _editMessage(ChatMessage message) async {
    final controller = TextEditingController(text: message.text);
    final saved = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: AlertDialog(
          title: const Text(ChatStrings.editMessage),
          content: TextField(
            controller: controller,
            autofocus: true,
            minLines: 1,
            maxLines: 5,
            decoration: const InputDecoration(hintText: 'اكتب الرسالة'),
          ),
          actions: [
            TextButton(
                onPressed: () => Navigator.pop(dialogContext, false),
                child: const Text('إلغاء')),
            TextButton(
                onPressed: () => Navigator.pop(dialogContext, true),
                child: const Text(ChatStrings.saveChanges)),
          ],
        ),
      ),
    );
    if (saved != true || controller.text.trim().isEmpty) return;
    try {
      await _api.editMessage(message.id, controller.text.trim());
      if (mounted) {
        setState(() {
          final index = _messages.indexWhere((m) => m.id == message.id);
          if (index >= 0) {
            _messages[index] = _messages[index].copyWith(
              text: controller.text.trim(),
              editedAt: DateTime.now().toUtc().toIso8601String(),
            );
          }
        });
      }
    } on ChatApiException catch (e) {
      if (mounted) _notify(e.message);
    }
  }

  Future<void> _deleteMessage(ChatMessage message,
      {required bool forAll}) async {
    try {
      await _api.deleteMessage(message.id, forAll: forAll);
      if (!mounted) return;
      setState(() {
        if (forAll) {
          final index = _messages.indexWhere((m) => m.id == message.id);
          if (index >= 0) {
            _messages[index] = _messages[index].copyWith(
                deletedForAllAt: DateTime.now().toUtc().toIso8601String());
          }
        } else {
          _messages.removeWhere((m) => m.id == message.id);
        }
      });
    } on ChatApiException catch (e) {
      if (mounted) _notify(e.message);
    }
  }

  Future<void> _report(ChatMessage message) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: AlertDialog(
          title: const Text(ChatStrings.report),
          content: const Text(ChatStrings.reportExplain),
          actions: [
            TextButton(
                onPressed: () => Navigator.pop(dialogContext, false),
                child: const Text('إلغاء')),
            TextButton(
                onPressed: () => Navigator.pop(dialogContext, true),
                child: const Text(ChatStrings.report)),
          ],
        ),
      ),
    );
    if (confirmed != true) return;
    final lastFive = _messages
        .where((m) => !m.id.startsWith('local-'))
        .toList()
        .reversed
        .take(5)
        .map((m) => m.id)
        .toList();
    try {
      await _api.report(
        widget.conversationId,
        reason: 'other',
        messageIds: lastFive.isEmpty ? [message.id] : lastFive,
        reportedUserId:
            widget.otherUserId.isEmpty ? message.senderId : widget.otherUserId,
      );
      if (mounted) _notify(ChatStrings.reportSent);
    } on ChatApiException catch (e) {
      if (mounted) _notify(e.message);
    }
  }

  String _timeLabel(DateTime? date) {
    if (date == null) return '';
    final hour = date.hour % 12 == 0 ? 12 : date.hour % 12;
    final minute = date.minute.toString().padLeft(2, '0');
    return '$hour:$minute ${date.hour >= 12 ? 'م' : 'ص'}';
  }

  String _dayLabel(DateTime date) {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final day = DateTime(date.year, date.month, date.day);
    if (day == today) return 'اليوم';
    if (day == today.subtract(const Duration(days: 1))) return 'أمس';
    return '${date.year}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';
  }

  ChatMessage? _byId(String? id) {
    if (id == null) return null;
    for (final m in _messages) {
      if (m.id == id) return m;
    }
    return null;
  }

  Widget _bubble(ChatMessage message) {
    final mine = message.senderId == _currentUserId;
    final quoted = _byId(message.replyToId);
    final reactions = <String, int>{};
    for (final r in message.reactions) {
      reactions[r.emoji] = (reactions[r.emoji] ?? 0) + 1;
    }
    return Align(
      alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
      child: GestureDetector(
        onLongPress: () => _messageActions(message),
        child: Container(
          constraints:
              BoxConstraints(maxWidth: MediaQuery.of(context).size.width * .78),
          margin: EdgeInsets.only(bottom: reactions.isEmpty ? 9 : 16),
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
          decoration: BoxDecoration(
            color: mine ? HL.c(0xFFFFE8B2) : Colors.white,
            borderRadius: BorderRadius.only(
              topLeft: const Radius.circular(17),
              topRight: const Radius.circular(17),
              bottomLeft: Radius.circular(mine ? 17 : 4),
              bottomRight: Radius.circular(mine ? 4 : 17),
            ),
            boxShadow: [
              BoxShadow(
                  color: Colors.black.withOpacity(.05),
                  blurRadius: 4,
                  offset: const Offset(0, 1))
            ],
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (!mine &&
                  widget.kind == 'group' &&
                  message.senderName.isNotEmpty)
                Padding(
                  padding: const EdgeInsets.only(bottom: 3),
                  child: Text(message.senderName,
                      style: TextStyle(
                          color: HL.primary,
                          fontSize: 12,
                          fontWeight: FontWeight.w800)),
                ),
              if (quoted != null)
                Container(
                  margin: const EdgeInsets.only(bottom: 6),
                  padding:
                      const EdgeInsets.symmetric(horizontal: 9, vertical: 6),
                  decoration: BoxDecoration(
                    color: Colors.black.withOpacity(.06),
                    borderRadius: BorderRadius.circular(9),
                    border:
                        Border(right: BorderSide(color: HL.primary, width: 3)),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(
                          quoted.senderId == _currentUserId
                              ? ChatStrings.you
                              : widget.title,
                          style: TextStyle(
                              color: HL.primary,
                              fontSize: 11,
                              fontWeight: FontWeight.w800)),
                      Text(
                          quoted.isImage && quoted.text.isEmpty
                              ? 'صورة'
                              : quoted.text,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                              color: Color(0xFF666666), fontSize: 12)),
                    ],
                  ),
                ),
              if (message.isDeleted)
                Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.do_disturb,
                        size: 17, color: Color(0xFF999999)),
                    const SizedBox(width: 6),
                    Text(
                      mine
                          ? ChatStrings.deletedThisMessage
                          : ChatStrings.messageWasDeleted,
                      style: const TextStyle(
                          color: Color(0xFF888888),
                          fontSize: 13,
                          fontStyle: FontStyle.italic),
                    ),
                  ],
                )
              else ...[
                if (message.mediaUrl.isNotEmpty)
                  ClipRRect(
                    borderRadius: BorderRadius.circular(12),
                    child: Image.network(
                      message.mediaUrl,
                      width: 230,
                      height: 180,
                      fit: BoxFit.cover,
                      errorBuilder: (_, __, ___) => const SizedBox(
                        width: 230,
                        height: 90,
                        child: Center(
                            child: Icon(Icons.broken_image_outlined,
                                color: Colors.black38)),
                      ),
                    ),
                  ),
                if (message.text.isNotEmpty)
                  Padding(
                    padding: EdgeInsets.only(
                        top: message.mediaUrl.isNotEmpty ? 6 : 0),
                    child: Text(
                      message.text,
                      style: TextStyle(
                          color: HL.c(0xFF292929), fontSize: 14, height: 1.45),
                    ),
                  ),
              ],
              const SizedBox(height: 3),
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (message.isEdited && !message.isDeleted)
                    Text('${ChatStrings.edited} · ',
                        style: const TextStyle(
                            color: Color(0xFF999999), fontSize: 10)),
                  Text(_timeLabel(message.createdAt),
                      style: const TextStyle(
                          color: Color(0xFF999999), fontSize: 10)),
                  if (mine) ...[
                    const SizedBox(width: 4),
                    if (message.sendState == ChatSendState.sending)
                      const Icon(Icons.schedule_rounded,
                          size: 13, color: Color(0xFF999999))
                    else if (message.sendState == ChatSendState.failed)
                      InkWell(
                        onTap: () => _resend(message),
                        child: const Icon(Icons.error_outline_rounded,
                            size: 15, color: Colors.redAccent),
                      )
                    else
                      Icon(Icons.done_all_rounded, size: 15, color: HL.primary),
                  ],
                ],
              ),
              if (reactions.isNotEmpty)
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Wrap(
                    spacing: 4,
                    children: [
                      for (final entry in reactions.entries)
                        Container(
                          padding: const EdgeInsets.symmetric(
                              horizontal: 7, vertical: 2),
                          decoration: BoxDecoration(
                            color: Colors.white,
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(color: const Color(0xFFE5E0D5)),
                          ),
                          child: Text(
                              entry.value > 1
                                  ? '${entry.key} ${entry.value}'
                                  : entry.key,
                              style: const TextStyle(fontSize: 12)),
                        ),
                    ],
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final subtitle = _needsPusher
        ? ChatStrings.unavailable
        : _peerTyping
            ? ChatStrings.typing
            : widget.isSupport
                ? ChatStrings.officialTeam
                : _peerOnline
                    ? ChatStrings.online
                    : _connection.isNotEmpty && _connection != 'connected'
                        ? ChatStrings.waitingConnection
                        : '';
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: const Color(0xFFF8F5EC),
        appBar: AppBar(
          backgroundColor: Colors.white,
          foregroundColor: HL.c(0xFF1E2233),
          elevation: 0.5,
          titleSpacing: 0,
          title: Row(
            children: [
              if (widget.isSupport && widget.avatarUrl.isEmpty)
                Container(
                  width: 40,
                  height: 40,
                  decoration:
                      BoxDecoration(color: HL.primary, shape: BoxShape.circle),
                  child: Padding(
                    padding: const EdgeInsets.all(8),
                    child: Image.asset(ChatAssets.chats, color: HL.onPrimary),
                  ),
                )
              else
                HappyNetworkAvatar(
                  url: widget.avatarUrl,
                  size: 40,
                  fallback: Icon(
                      widget.kind == 'group'
                          ? Icons.groups_rounded
                          : Icons.person_rounded,
                      color: HL.primary),
                ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Row(
                      children: [
                        Flexible(
                          child: Text(
                            widget.title,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                                fontSize: 16, fontWeight: FontWeight.w900),
                          ),
                        ),
                        if (widget.isSupport) ...[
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
                      ],
                    ),
                    if (subtitle.isNotEmpty)
                      Text(subtitle,
                          style: TextStyle(
                              color: _peerTyping || _peerOnline
                                  ? HL.primary
                                  : const Color(0xFF888888),
                              fontSize: 11)),
                  ],
                ),
              ),
            ],
          ),
        ),
        body: _needsPusher
            ? Center(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Container(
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
                      const SizedBox(height: 16),
                      const Text(ChatStrings.unavailable,
                          style: TextStyle(
                              fontSize: 17, fontWeight: FontWeight.w800)),
                      const SizedBox(height: 6),
                      const Text(ChatStrings.unavailableHint,
                          style: TextStyle(color: Color(0xFF888888))),
                    ],
                  ),
                ),
              )
            : Column(
                children: [
                  Expanded(
                    child: _loading
                        ? const Center(child: CircularProgressIndicator())
                        : _error != null && _messages.isEmpty
                            ? Center(
                                child: Padding(
                                  padding: const EdgeInsets.all(24),
                                  child: Column(
                                    mainAxisSize: MainAxisSize.min,
                                    children: [
                                      Text(_error!,
                                          textAlign: TextAlign.center),
                                      const SizedBox(height: 12),
                                      OutlinedButton(
                                        onPressed: _loadInitial,
                                        child: const Text(ChatStrings.tryAgain),
                                      ),
                                    ],
                                  ),
                                ),
                              )
                            : _messages.isEmpty
                                ? const Center(
                                    child: Text(ChatStrings.startChat,
                                        style: TextStyle(
                                            color: Color(0xFF888888))))
                                : ListView.builder(
                                    controller: _scroll,
                                    padding:
                                        const EdgeInsets.fromLTRB(14, 16, 14, 8),
                                    itemCount: _messages.length,
                                    itemBuilder: (context, index) {
                                      final message = _messages[index];
                                      final date = message.createdAt;
                                      final previous = index > 0
                                          ? _messages[index - 1].createdAt
                                          : null;
                                      final newDay = date != null &&
                                          (previous == null ||
                                              _dayLabel(date) !=
                                                  _dayLabel(previous));
                                      return Column(
                                        mainAxisSize: MainAxisSize.min,
                                        children: [
                                          if (newDay)
                                            Padding(
                                              padding: const EdgeInsets.only(
                                                  top: 6, bottom: 12),
                                              child: Center(
                                                child: Container(
                                                  padding: const EdgeInsets
                                                      .symmetric(
                                                      horizontal: 12,
                                                      vertical: 4),
                                                  decoration: BoxDecoration(
                                                    color: Colors.white,
                                                    borderRadius:
                                                        BorderRadius.circular(
                                                            12),
                                                  ),
                                                  child: Text(_dayLabel(date),
                                                      style: const TextStyle(
                                                          color:
                                                              Color(0xFF888888),
                                                          fontSize: 11)),
                                                ),
                                              ),
                                            ),
                                          _bubble(message),
                                        ],
                                      );
                                    },
                                  ),
                  ),
                  if (_peerTyping)
                    const Padding(
                      padding: EdgeInsets.fromLTRB(18, 2, 18, 6),
                      child: Align(
                        alignment: Alignment.centerLeft,
                        child: Text(ChatStrings.typing,
                            style: TextStyle(
                                color: Color(0xFF888888), fontSize: 12)),
                      ),
                    ),
                  if (_replyTo != null)
                    Container(
                      color: Colors.white,
                      padding: const EdgeInsets.fromLTRB(16, 8, 8, 0),
                      child: Row(
                        children: [
                          Container(width: 3, height: 34, color: HL.primary),
                          const SizedBox(width: 9),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Text(
                                    _replyTo!.senderId == _currentUserId
                                        ? ChatStrings.you
                                        : widget.title,
                                    style: TextStyle(
                                        color: HL.primary,
                                        fontSize: 12,
                                        fontWeight: FontWeight.w800)),
                                Text(
                                    _replyTo!.text.isEmpty
                                        ? 'صورة'
                                        : _replyTo!.text,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                        color: Color(0xFF666666), fontSize: 12)),
                              ],
                            ),
                          ),
                          IconButton(
                            onPressed: () => setState(() => _replyTo = null),
                            icon: const Icon(Icons.close_rounded, size: 19),
                          ),
                        ],
                      ),
                    ),
                  SafeArea(
                    top: false,
                    child: Container(
                      padding: const EdgeInsets.fromLTRB(10, 8, 10, 8),
                      color: Colors.white,
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.end,
                        children: [
                          IconButton(
                            tooltip: ChatStrings.attach,
                            onPressed: _uploading ? null : _pickAndSendImage,
                            icon: _uploading
                                ? const SizedBox(
                                    width: 20,
                                    height: 20,
                                    child: CircularProgressIndicator(
                                        strokeWidth: 2))
                                : Icon(Icons.attach_file_rounded,
                                    color: HL.primary),
                          ),
                          Expanded(
                            child: TextField(
                              controller: _input,
                              minLines: 1,
                              maxLines: 5,
                              textInputAction: TextInputAction.newline,
                              decoration: InputDecoration(
                                hintText: ChatStrings.typeMessage,
                                filled: true,
                                fillColor: const Color(0xFFF5F3EE),
                                contentPadding: const EdgeInsets.symmetric(
                                    horizontal: 16, vertical: 12),
                                border: OutlineInputBorder(
                                  borderRadius: BorderRadius.circular(24),
                                  borderSide: BorderSide.none,
                                ),
                              ),
                            ),
                          ),
                          const SizedBox(width: 8),
                          SizedBox(
                            width: 46,
                            height: 46,
                            child: Material(
                              color: HL.c(0xFFD9A93C),
                              shape: const CircleBorder(),
                              child: InkWell(
                                customBorder: const CircleBorder(),
                                onTap: _sending
                                    ? null
                                    : () {
                                        if (_input.text.trim().isNotEmpty) {
                                          _send();
                                        }
                                      },
                                child: Center(
                                  child: _sending
                                      ? const SizedBox(
                                          width: 19,
                                          height: 19,
                                          child: CircularProgressIndicator(
                                              strokeWidth: 2,
                                              color: Colors.white))
                                      : Icon(
                                          _input.text.trim().isEmpty
                                              ? Icons.mic_rounded
                                              : Icons.send_rounded,
                                          color: Colors.white,
                                          size: 21),
                                ),
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
      ),
    );
  }
}
