import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/constants/enums.dart';

const String adminMessagesPlace = 'admin_messages';

@immutable
class AdminMessage {
  const AdminMessage({
    required this.id,
    this.title = '',
    this.content = '',
    this.img = '',
    this.url = '',
    this.createdAt = '',
    this.isRead = true,
  });

  factory AdminMessage.fromMap(Map<String, Object?> m) => AdminMessage(
        id: m['id'] is int ? m['id'] as int : int.tryParse('${m['id']}') ?? 0,
        title: '${m['title'] ?? ''}',
        content: '${m['content'] ?? ''}',
        img: '${m['img'] ?? ''}',
        url: '${m['url'] ?? ''}',
        createdAt: '${m['created_at'] ?? ''}',
        isRead: m['is_read'] == true || m['is_read'] == 1,
      );

  final int id;
  final String title;
  final String content;
  final String img;
  final String url;

  final String createdAt;
  final bool isRead;

  AdminMessage get asRead => AdminMessage(
      id: id, title: title, content: content, img: img, url: url, createdAt: createdAt, isRead: true);

  @override
  bool operator ==(Object other) =>
      other is AdminMessage &&
      other.id == id &&
      other.title == title &&
      other.content == content &&
      other.img == img &&
      other.url == url &&
      other.createdAt == createdAt &&
      other.isRead == isRead;

  @override
  int get hashCode => Object.hash(id, title, content, img, url, createdAt, isRead);
}

@immutable
class AdminMessagesSnapshot {
  const AdminMessagesSnapshot({
    this.state = RequestState.idle,
    this.messages = const [],
    this.unread = 0,
  });

  final RequestState state;

  final List<AdminMessage> messages;
  final int unread;

  @override
  bool operator ==(Object other) =>
      other is AdminMessagesSnapshot &&
      other.state == state &&
      other.unread == unread &&
      listEquals(other.messages, messages);

  @override
  int get hashCode => Object.hash(state, unread, Object.hashAll(messages));
}

class AdminMessagesFeed {
  final ValueNotifier<AdminMessagesSnapshot> snapshot = ValueNotifier(const AdminMessagesSnapshot());

  int _page = 0;
  bool _more = true;
  bool _busy = false;

  bool get available => Places.entry(adminMessagesPlace, 'customer_service') != null;

  Future<Map<String, Object?>?> _ask(String op, [Map<String, Object?> args = const {}]) =>
      Places.call(adminMessagesPlace, {'op': op, ...args});

  Future<void> load({bool showLoading = true}) async {
    if (!available || _busy) return;
    _busy = true;
    final before = snapshot.value;
    if (showLoading && before.messages.isEmpty) {
      snapshot.value = const AdminMessagesSnapshot(state: RequestState.loading);
    }
    final answer = await _ask('list', {'page': 1});
    _busy = false;
    if (answer == null || answer['ok'] != true) {
      snapshot.value = AdminMessagesSnapshot(
        state: before.messages.isEmpty ? RequestState.error : before.state,
        messages: before.messages,
        unread: before.unread,
      );
      return;
    }
    final list = _messages(answer);
    _page = 1;
    _more = list.length >= 10;
    snapshot.value = AdminMessagesSnapshot(
      state: list.isEmpty ? RequestState.empty : RequestState.loaded,
      messages: list,
      unread: _unread(answer),
    );
  }

  Future<void> loadMore() async {
    if (!available || _busy || !_more || _page == 0) return;
    _busy = true;
    final answer = await _ask('list', {'page': _page + 1});
    _busy = false;
    if (answer == null || answer['ok'] != true) return;
    final list = _messages(answer);
    _more = list.length >= 10;
    if (list.isEmpty) return;
    _page++;
    final known = {for (final m in snapshot.value.messages) m.id};
    snapshot.value = AdminMessagesSnapshot(
      state: RequestState.loaded,
      messages: [...snapshot.value.messages, for (final m in list) if (!known.contains(m.id)) m],
      unread: _unread(answer),
    );
  }

  Future<void> markRead() async {
    final before = snapshot.value;
    if (!available || before.unread == 0) return;
    snapshot.value = AdminMessagesSnapshot(
      state: before.state,
      messages: [for (final m in before.messages) m.asRead],
    );
    final answer = await _ask('markRead');
    if (answer == null || answer['ok'] != true) snapshot.value = before;
  }

  static List<AdminMessage> _messages(Map<String, Object?> answer) {
    final raw = answer['messages'];
    return [
      if (raw is List)
        for (final m in raw)
          if (m is Map<String, Object?>) AdminMessage.fromMap(m),
    ];
  }

  static int _unread(Map<String, Object?> answer) {
    final v = answer['unread'];
    return v is int ? v : int.tryParse('$v') ?? 0;
  }
}
