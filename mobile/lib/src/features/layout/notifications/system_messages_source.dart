import 'package:flutter/foundation.dart';
import 'package:general/src/core/constants/enums.dart';

/// One system message as the notifications page draws it.
@immutable
class SystemMessageLine {
  const SystemMessageLine({
    required this.title,
    required this.created,
    this.createdAt,
    required this.img,
    this.id = 0,
    this.content = '',
    this.url = '',
    this.isRead = true,
    this.fromUserId,
    this.kind = '',
    this.payload = const <String, dynamic>{},
  });

  final int id;

  /// A row with no title is not drawn (the sheet and the page skip it), so it is not counted either.
  bool get isShown => title != '';

  /// The full text; [title] is what the list draws.
  final String content;
  final String url;
  final bool isRead;

  final String title;
  final String created;

  /// When it was sent (local time); null when unknown.
  final DateTime? createdAt;
  final String img;
  final int? fromUserId;

  /// What the server tagged the row with and sent along (see [inboxRouteFor]); empty when it sent none.
  final String kind;
  final Map<String, dynamic> payload;

  @override
  bool operator ==(Object other) =>
      other is SystemMessageLine &&
      other.title == title &&
      other.created == created &&
      other.createdAt == createdAt &&
      other.img == img &&
      other.id == id &&
      other.content == content &&
      other.url == url &&
      other.isRead == isRead &&
      other.fromUserId == fromUserId &&
      other.kind == kind &&
      mapEquals(other.payload, payload);

  @override
  int get hashCode => Object.hash(title, created, createdAt, img, id, content, url, isRead, fromUserId, kind, payload.length);
}

/// A "mark all read" the server did not take: [message] is for the person, in their language. [seq] grows with every failure, so a
/// screen shows each one once and a second identical failure still shows.
@immutable
class SystemMessagesFailure {
  const SystemMessagesFailure(this.message, this.seq);

  final String message;
  final int seq;

  @override
  bool operator ==(Object other) => other is SystemMessagesFailure && other.message == message && other.seq == seq;

  @override
  int get hashCode => Object.hash(message, seq);
}

@immutable
class SystemMessagesSnapshot {
  const SystemMessagesSnapshot({
    this.state = RequestState.idle,
    this.lines = const [],
    this.loadMoreFailed = false,
    this.failure,
  });

  final RequestState state;
  final List<SystemMessageLine> lines;

  /// The page after the last one drawn failed to load: the list ends with a row that asks again.
  final bool loadMoreFailed;

  /// The last "mark all read" that failed, if any; the list itself stays as it was.
  final SystemMessagesFailure? failure;

  @override
  bool operator ==(Object other) =>
      other is SystemMessagesSnapshot &&
      other.state == state &&
      other.loadMoreFailed == loadMoreFailed &&
      other.failure == failure &&
      listEquals(other.lines, lines);

  @override
  int get hashCode => Object.hash(state, loadMoreFailed, failure, Object.hashAll(lines));

  /// How many of the lines that are drawn are still unread: the badge and the list read the same rows.
  int get unread => lines.where((l) => l.isShown && !l.isRead).length;
}

/// The unread count of whatever source is current, for a badge. It loads the inbox once when it is first listened to.
class SystemMessagesUnread extends ChangeNotifier implements ValueListenable<int> {
  SystemMessagesSource? _bound;
  int _value = 0;

  @override
  int get value => _value;

  void _sync() {
    final next = _bound?.snapshot.value.unread ?? 0;
    if (next == _value) return;
    _value = next;
    notifyListeners();
  }

  void _bind() {
    _bound?.snapshot.removeListener(_sync);
    final source = SystemMessagesSources.current;
    _bound = source;
    source.snapshot.addListener(_sync);
    if (SystemMessagesSources.available && !source.isLoaded) {
      source.load(showLoading: false);
    }
    _sync();
  }

  @override
  void addListener(VoidCallback listener) {
    final first = !hasListeners;
    super.addListener(listener);
    if (first) _bind();
  }

  @override
  void removeListener(VoidCallback listener) {
    super.removeListener(listener);
    if (!hasListeners) {
      _bound?.snapshot.removeListener(_sync);
      _bound = null;
    }
  }

  static final SystemMessagesUnread shared = SystemMessagesUnread();
}

/// Where the notifications page reads the app's system messages. The
/// feature that owns them provides this; a build without it gets an empty
/// list that never loads.
abstract interface class SystemMessagesSource {
  ValueListenable<SystemMessagesSnapshot> get snapshot;

  /// First page fetched (or being fetched) already.
  bool get isLoaded;

  /// [showLoading] false re-fetches under the list that is already drawn.
  void load({bool showLoading = true});

  void loadMore();

  /// The person opened message [id]: tells the server and marks the line read.
  Future<void> markOpened(int id);

  /// Marks every message read.
  Future<void> markAllRead();

  /// The line for [id], from the loaded list (fetched again once when it is not in it); null when it is not there.
  Future<SystemMessageLine?> lineOf(int id);
}

class _NoSystemMessages implements SystemMessagesSource {
  const _NoSystemMessages();

  static final ValueListenable<SystemMessagesSnapshot> _empty =
      ValueNotifier(const SystemMessagesSnapshot(state: RequestState.empty));

  @override
  ValueListenable<SystemMessagesSnapshot> get snapshot => _empty;

  @override
  bool get isLoaded => false;

  @override
  void load({bool showLoading = true}) {}

  @override
  void loadMore() {}

  @override
  Future<void> markOpened(int id) async {}

  @override
  Future<void> markAllRead() async {}

  @override
  Future<SystemMessageLine?> lineOf(int id) async => null;
}

abstract final class SystemMessagesSources {
  const SystemMessagesSources._();

  static const SystemMessagesSource none = _NoSystemMessages();

  static SystemMessagesSource _current = none;

  static bool get available => !identical(_current, none);

  static SystemMessagesSource get current => _current;

  /// Providing again replaces it (a container rebuild runs the modules again).
  static void provide(SystemMessagesSource source) => _current = source;

  static void clear() => _current = none;
}
