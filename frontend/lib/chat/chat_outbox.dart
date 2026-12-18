import 'dart:convert';
import 'dart:math';

import 'package:shared_preferences/shared_preferences.dart';

/// قائمة إرسال/مزامنة محلية: كل رسالة صادرة تحمل clientKey ثابتًا حتى
/// يؤكدها الخادم بـ serverSeq، فلا تتكرر عند إعادة المحاولة بعد انقطاع.
class ChatOutboxEntry {
  const ChatOutboxEntry({
    required this.conversationId,
    required this.clientKey,
    required this.text,
    required this.kind,
    this.mediaUrl,
    this.replyToId,
    required this.createdAt,
  });

  final String conversationId;
  final String clientKey;
  final String text;
  final String kind;
  final String? mediaUrl;
  final String? replyToId;
  final String createdAt;

  Map<String, dynamic> toJson() => {
        'conversationId': conversationId,
        'clientKey': clientKey,
        'text': text,
        'kind': kind,
        'mediaUrl': mediaUrl,
        'replyToId': replyToId,
        'createdAt': createdAt,
      };

  factory ChatOutboxEntry.fromJson(Map<String, dynamic> json) =>
      ChatOutboxEntry(
        conversationId: (json['conversationId'] ?? '').toString(),
        clientKey: (json['clientKey'] ?? '').toString(),
        text: (json['text'] ?? '').toString(),
        kind: (json['kind'] ?? 'text').toString(),
        mediaUrl: json['mediaUrl']?.toString(),
        replyToId: json['replyToId']?.toString(),
        createdAt: (json['createdAt'] ?? '').toString(),
      );
}

abstract final class ChatOutbox {
  static const String _key = 'happy_chat_outbox_v1';
  static final Random _random = Random.secure();

  static String newClientKey() {
    final bytes = List<int>.generate(16, (_) => _random.nextInt(256));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    final hex = bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join();
    return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-'
        '${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
  }

  static Future<List<ChatOutboxEntry>> load(String conversationId) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final raw = prefs.getString(_key);
      if (raw == null || raw.isEmpty) return const [];
      final decoded = jsonDecode(raw);
      if (decoded is! List) return const [];
      return decoded
          .whereType<Map>()
          .map((e) => ChatOutboxEntry.fromJson(Map<String, dynamic>.from(e)))
          .where((e) => e.conversationId == conversationId && e.clientKey.isNotEmpty)
          .toList(growable: false);
    } catch (_) {
      return const [];
    }
  }

  static Future<void> _saveAll(List<ChatOutboxEntry> entries) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(
          _key, jsonEncode([for (final e in entries) e.toJson()]));
    } catch (_) {}
  }

  static Future<List<ChatOutboxEntry>> _loadAll() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final raw = prefs.getString(_key);
      if (raw == null || raw.isEmpty) return [];
      final decoded = jsonDecode(raw);
      if (decoded is! List) return [];
      return decoded
          .whereType<Map>()
          .map((e) => ChatOutboxEntry.fromJson(Map<String, dynamic>.from(e)))
          .toList();
    } catch (_) {
      return [];
    }
  }

  static Future<void> add(ChatOutboxEntry entry) async {
    final all = await _loadAll();
    all.removeWhere((e) => e.clientKey == entry.clientKey);
    all.add(entry);
    await _saveAll(all);
  }

  static Future<void> remove(String clientKey) async {
    final all = await _loadAll();
    all.removeWhere((e) => e.clientKey == clientKey);
    await _saveAll(all);
  }
}
