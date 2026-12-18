import 'dart:convert';

import 'package:http/http.dart' as http;

import 'chat_models.dart';

/// عميل API الشات — نفس نمط الصفحات الحالية: http + توكن Bearer + base URL.
class ChatApi {
  ChatApi({
    required this.accessToken,
    this.apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
    ),
    http.Client? client,
  }) : _client = client ?? http.Client();

  final String accessToken;
  final String apiBase;
  final http.Client _client;

  Map<String, String> get _headers => {
        'Authorization': 'Bearer $accessToken',
        'Content-Type': 'application/json',
      };

  Future<Map<String, dynamic>> _request(
    String method,
    String path, {
    Map<String, dynamic>? body,
  }) async {
    final uri = Uri.parse('$apiBase$path');
    final http.Response response;
    try {
      response = await switch (method) {
        'POST' => _client.post(uri, headers: _headers, body: jsonEncode(body ?? {})),
        'PATCH' => _client.patch(uri, headers: _headers, body: jsonEncode(body ?? {})),
        'PUT' => _client.put(uri, headers: _headers, body: jsonEncode(body ?? {})),
        'DELETE' => _client.delete(uri, headers: _headers),
        _ => _client.get(uri, headers: _headers),
      }
          .timeout(const Duration(seconds: 20));
    } catch (_) {
      throw const ChatApiException('لا يوجد اتصال بالإنترنت. تحقق من الاتصال وحاول مرة أخرى');
    }
    dynamic decoded;
    try {
      decoded = jsonDecode(response.body);
    } catch (_) {
      decoded = null;
    }
    if (decoded is! Map || response.statusCode >= 400 || decoded['ok'] == false) {
      final map = decoded is Map ? decoded : const {};
      final code = (map['error'] ?? '').toString();
      throw ChatApiException(
        code == 'chat_needs_pusher'
            ? 'الدردشة غير متاحة حاليًا'
            : (map['message'] ?? map['error'] ?? 'تعذر تنفيذ الطلب').toString(),
        status: response.statusCode,
        code: code,
      );
    }
    return Map<String, dynamic>.from(decoded);
  }

  Future<ChatConfig> config() async =>
      ChatConfig.fromJson(await _request('GET', '/chat/config'));

  Future<List<ChatConversation>> conversations() async {
    final data = await _request('GET', '/messages/conversations');
    final rows = (data['conversations'] as List? ?? const [])
        .whereType<Map>()
        .map((e) => ChatConversation.fromJson(Map<String, dynamic>.from(e)))
        .toList();
    rows.sort((a, b) {
      if (a.isPinned != b.isPinned) return a.isPinned ? -1 : 1;
      return b.lastMessageAt.compareTo(a.lastMessageAt);
    });
    return rows;
  }

  Future<String> createConversation(Map<String, dynamic> body) async {
    final data = await _request('POST', '/messages/conversations', body: body);
    final id = (data['conversationId'] ??
            (data['conversation'] is Map
                ? (data['conversation'] as Map)['id']
                : null) ??
            data['id'] ??
            '')
        .toString();
    if (id.isEmpty) throw const ChatApiException('تعذر بدء المحادثة');
    return id;
  }

  Future<({List<Map<String, dynamic>> users, List<Map<String, dynamic>> groups})>
      search(String query) async {
    final data = await _request(
        'GET', '/messages/search?q=${Uri.encodeQueryComponent(query)}');
    List<Map<String, dynamic>> rows(String key) =>
        (data[key] as List? ?? const [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList(growable: false);
    return (users: rows('users'), groups: rows('groups'));
  }

  String _conv(String id) =>
      '/messages/conversations/${Uri.encodeComponent(id)}';

  Future<({String currentUserId, List<ChatMessage> messages, List<dynamic> participants})>
      messages(
    String conversationId, {
    int? beforeSeq,
    int? sinceSeq,
    int limit = 100,
  }) async {
    final params = <String>[
      'limit=$limit',
      if (beforeSeq != null) 'before_seq=$beforeSeq',
      if (sinceSeq != null) 'since_seq=$sinceSeq',
    ].join('&');
    final data = await _request('GET', '${_conv(conversationId)}/messages?$params');
    final rows = (data['messages'] as List? ?? const [])
        .whereType<Map>()
        .map((e) => ChatMessage.fromJson(Map<String, dynamic>.from(e)))
        .toList();
    rows.sort((a, b) {
      final seq = (a.serverSeq ?? 1 << 62).compareTo(b.serverSeq ?? 1 << 62);
      if (seq != 0) return seq;
      return (a.createdAt ?? DateTime(0)).compareTo(b.createdAt ?? DateTime(0));
    });
    return (
      currentUserId: (data['currentUserId'] ?? '').toString(),
      messages: rows,
      participants: (data['participants'] as List?) ?? const [],
    );
  }

  Future<ChatMessage?> sendMessage(
    String conversationId, {
    required String text,
    String kind = 'text',
    String? mediaUrl,
    Map<String, dynamic>? mediaMeta,
    required String clientKey,
    String? replyToId,
  }) async {
    final data = await _request('POST', '${_conv(conversationId)}/messages', body: {
      'text': text,
      'kind': kind,
      if (mediaUrl != null) 'mediaUrl': mediaUrl,
      if (mediaMeta != null) 'mediaMeta': mediaMeta,
      'clientKey': clientKey,
      if (replyToId != null) 'replyToId': replyToId,
    });
    if (data['message'] is Map) {
      return ChatMessage.fromJson(
          Map<String, dynamic>.from(data['message'] as Map));
    }
    return null;
  }

  Future<void> markRead(String conversationId, int? lastReadSeq) =>
      _request('PATCH', '${_conv(conversationId)}/read',
          body: {if (lastReadSeq != null) 'lastReadSeq': lastReadSeq});

  Future<void> pin(String conversationId, bool pinned) =>
      _request('POST', '${_conv(conversationId)}/pin', body: {'pinned': pinned});

  Future<void> clear(String conversationId) =>
      _request('POST', '${_conv(conversationId)}/clear');

  Future<void> deleteConversation(String conversationId) =>
      _request('DELETE', _conv(conversationId));

  Future<void> mute(String conversationId, bool muted) =>
      _request('POST', '${_conv(conversationId)}/mute', body: {'muted': muted});

  Future<void> editMessage(String id, String text) =>
      _request('PUT', '/messages/${Uri.encodeComponent(id)}', body: {'text': text});

  Future<void> deleteMessage(String id, {required bool forAll}) => _request(
      'DELETE',
      '/messages/${Uri.encodeComponent(id)}?scope=${forAll ? 'all' : 'me'}');

  Future<void> react(String id, String emoji) => _request(
      'POST', '/messages/${Uri.encodeComponent(id)}/reactions',
      body: {'emoji': emoji});

  Future<void> report(
    String conversationId, {
    required String reason,
    required List<String> messageIds,
    String? reportedUserId,
  }) =>
      _request('POST', '${_conv(conversationId)}/report', body: {
        'reason': reason,
        'messageIds': messageIds,
        if (reportedUserId != null) 'reportedUserId': reportedUserId,
      });
}
