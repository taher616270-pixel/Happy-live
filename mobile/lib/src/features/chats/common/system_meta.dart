import 'dart:convert';

/// Who a system event of a room is about. The server tells an event by ids (the author is whoever did it, the people it names
/// are in the meta), so the line is written when it is shown, in the reader's language, with the live name of each person.
class ChatSystemMeta {
  final int? userId;
  final List<int> userIds;
  final int? to;
  final Map<int, String> names;

  const ChatSystemMeta({this.userId, this.userIds = const [], this.to, this.names = const {}});

  static const ChatSystemMeta empty = ChatSystemMeta();

  static int? _int(Object? v) => v is int ? v : int.tryParse('${v ?? ''}');

  static ChatSystemMeta parse(Object? raw) {
    Object? decoded = raw;
    if (raw is String) {
      if (raw.isEmpty) return empty;
      try {
        decoded = jsonDecode(raw);
      } catch (_) {
        return empty;
      }
    }
    if (decoded is! Map) return empty;
    final names = <int, String>{};
    final rawNames = decoded['names'];
    if (rawNames is List) {
      for (final entry in rawNames) {
        if (entry is! Map) continue;
        final id = _int(entry['id']);
        final name = '${entry['name'] ?? ''}'.trim();
        if (id != null && name.isNotEmpty) names[id] = name;
      }
    }
    final ids = decoded['user_ids'];
    return ChatSystemMeta(
      userId: _int(decoded['user_id']),
      userIds: ids is List ? [for (final i in ids) if (_int(i) != null) _int(i)!] : const [],
      to: _int(decoded['to']),
      names: names,
    );
  }

  /// The event's subject: who was promoted, removed, muted, who joined, who is the new owner.
  int? subjectOf(String? event) => event == 'owner_transferred' ? to : userId;

  /// Live names win (a person renames), the one the server wrote with the event covers people no longer in the room.
  String nameOf(int? id, String Function(int id) live) {
    if (id == null) return '';
    final now = live(id).trim();
    return now.isNotEmpty ? now : (names[id] ?? '');
  }
}

/// The people a system line is about, ready to be written: [name] for an event about one person, [names] for people added together.
class ChatSystemSubjects {
  final String name;
  final List<String> names;

  const ChatSystemSubjects({this.name = '', this.names = const []});

  /// [authorId] covers events about the author themselves (joined, left) that carry no meta, as the older ones did.
  factory ChatSystemSubjects.of(String? event, ChatSystemMeta meta, {int? authorId, required String Function(int id) live}) {
    if (event == 'members_joined') {
      return ChatSystemSubjects(names: [for (final id in meta.userIds) meta.nameOf(id, live)].where((n) => n.isNotEmpty).toList());
    }
    final selfEvent = event == 'member_joined' || event == 'member_left';
    final id = meta.subjectOf(event) ?? (selfEvent ? authorId : null);
    return ChatSystemSubjects(name: meta.nameOf(id, live));
  }
}
