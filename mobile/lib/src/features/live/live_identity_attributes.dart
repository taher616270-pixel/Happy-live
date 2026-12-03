import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;

/// What the broadcast's identity provider reads from a session of the kit: read only (the people in it with the attributes the server wrote
/// into their token, when they come and go, and whether the session is connected).
abstract interface class LiveIdentitySession {
  List<live.UTDParticipant> get participants;
  Stream<List<live.UTDParticipant>> get participantsChanged;
  ValueListenable<live.UTDConnectionState> get connection;
}

/// The kit's own controller as a [LiveIdentitySession].
class KitIdentitySession implements LiveIdentitySession {
  KitIdentitySession(this._controller, {required List<live.UTDParticipant> Function(live.UTDRoomController) read}) : _read = read;
  final live.UTDRoomController _controller;
  final List<live.UTDParticipant> Function(live.UTDRoomController) _read;

  @override
  List<live.UTDParticipant> get participants => _read(_controller);
  @override
  Stream<List<live.UTDParticipant>> get participantsChanged => _controller.participantsStream;
  @override
  ValueListenable<live.UTDConnectionState> get connection => _controller.connectionState;
}

/// The identity attributes the people of a running broadcast joined with, served to the identity rows so they need no read of the server.
///
/// It follows the session it is given ([sessions]): while there is none, or it is not connected, [attributesOf] answers null; when it
/// ends or drops, every user it held is announced on [changes] (the directory then reads the server for them). Nothing is held after
/// [dispose], and a finished session leaves no listener behind.
class LiveIdentityAttributes implements IdentityAttributeProvider {
  LiveIdentityAttributes(this._sessions) {
    _sessions.addListener(_onSession);
    _onSession();
  }

  final ValueListenable<LiveIdentitySession?> _sessions;
  final StreamController<String> _changes = StreamController<String>.broadcast(sync: true);

  LiveIdentitySession? _session;
  StreamSubscription<List<live.UTDParticipant>>? _subscription;
  Map<String, Map<String, String>> _held = const {};

  @override
  String get id => 'live.attributes';
  @override
  int get order => 20;
  @override
  String? get feature => 'live';

  @override
  Stream<String> get changes => _changes.stream;

  @override
  Map<String, String>? attributesOf(String userId) => _held[userId];

  void _onSession() {
    final next = _sessions.value;
    if (identical(next, _session)) return;
    _detach();
    _session = next;
    if (next == null) return;
    _subscription = next.participantsChanged.listen((_) => _refresh(), onDone: _drop);
    next.connection.addListener(_refresh);
    _refresh();
  }

  void _refresh() {
    final session = _session;
    if (session == null) return;
    if (session.connection.value != live.UTDConnectionState.connected) {
      _drop();
      return;
    }
    final next = <String, Map<String, String>>{
      for (final p in session.participants)
        if (p.id.isNotEmpty) p.id: Map<String, String>.unmodifiable(p.attributes),
    };
    final old = _held;
    _held = next;
    for (final id in {...old.keys, ...next.keys}) {
      if (!mapEquals(old[id], next[id])) _announce(id);
    }
  }

  /// The session is not there to be asked any more: the users it held are announced so their rows leave the attributes.
  void _drop() {
    final old = _held;
    _held = const {};
    old.keys.forEach(_announce);
  }

  void _announce(String id) {
    if (!_changes.isClosed) _changes.add(id);
  }

  void _detach() {
    _subscription?.cancel();
    _subscription = null;
    _session?.connection.removeListener(_refresh);
    _session = null;
    _drop();
  }

  void dispose() {
    _sessions.removeListener(_onSession);
    _detach();
    _changes.close();
  }
}
