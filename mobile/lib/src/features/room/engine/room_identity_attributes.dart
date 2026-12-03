import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:general/src/core/index.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart' show UTDParticipant, UTDRoomController;

/// What the room's session offers to read about who is in it (the kit's participants and their attributes). Read only.
abstract interface class RoomAttributesSource {
  bool get isConnected;

  /// Everyone in the room now, with the attributes each one holds.
  List<UTDParticipant> get participants;

  /// A new list whenever someone joins, leaves or has an attribute rewritten.
  Stream<List<UTDParticipant>> get participantsStream;

  /// Notifies when the session connects or loses its connection.
  Listenable get connection;
}

/// The kit's room controller as a [RoomAttributesSource].
class UtdRoomAttributesSource implements RoomAttributesSource {
  UtdRoomAttributesSource(this._controller);

  final UTDRoomController _controller;

  @override
  bool get isConnected => _controller.isConnected;

  @override
  List<UTDParticipant> get participants => _controller.participants;

  @override
  Stream<List<UTDParticipant>> get participantsStream => _controller.participantsStream;

  @override
  Listenable get connection => _controller.connectionState;
}

/// The identity attributes the room's session already holds for the people in it (the server writes them into the session the person joined
/// with): the identity rows in the room are drawn from them with no read of the server.
///
/// One provider for the whole app, registered once; it follows the room's controller ([follow]): attached while a controller exists (so a
/// minimized room and its restore keep working), released when the room closes. It holds nothing about a person once the session is gone.
class RoomIdentityAttributes implements IdentityAttributeProvider {
  RoomIdentityAttributes();

  static final RoomIdentityAttributes instance = RoomIdentityAttributes();

  @override
  String get id => 'room.session';

  @override
  int get order => 100;

  @override
  String? get feature => null;

  RoomAttributesSource? _source;
  Map<String, Map<String, String>> _known = {};
  StreamSubscription<List<UTDParticipant>>? _sub;
  final StreamController<String> _changes = StreamController<String>.broadcast(sync: true);

  @override
  Stream<String> get changes => _changes.stream;

  static VoidCallback? _stopFollowing;

  /// Registers the provider and keeps it on the room's controller. Called by the room's module; calling it again (a restart, a test) replaces
  /// the first follow, never doubles it.
  static void register(ValueListenable<UTDRoomController?> controller) {
    _stopFollowing?.call();
    identityAttributeProviders.register(instance);
    _stopFollowing = instance.follow<UTDRoomController>(controller, UtdRoomAttributesSource.new);
  }

  /// Whether a session is attached (tests, diagnostics).
  bool get isAttached => _source != null;

  @override
  Map<String, String>? attributesOf(String userId) {
    final source = _source;
    if (source == null || !source.isConnected) return null;
    return _known[userId];
  }

  /// Starts reading [source]; a session attached before is released first (its people are announced as changed).
  void attach(RoomAttributesSource source) {
    detach();
    _source = source;
    _known = _snapshot(source);
    try {
      source.connection.addListener(_onConnection);
      _sub = source.participantsStream.listen(_onList, onError: (Object _) {});
    } catch (_) {
      // a controller already torn down cannot be listened to: nothing is held for it
      _release();
    }
  }

  /// The session is gone (the room closed or another one replaced it): everyone it held is announced as changed, so the rows read the server.
  void detach() {
    final held = _known.keys.toList();
    _release();
    for (final user in held) {
      _changes.add(user);
    }
  }

  void _release() {
    final source = _source;
    _source = null;
    _known = {};
    _sub?.cancel();
    _sub = null;
    if (source != null) {
      try {
        source.connection.removeListener(_onConnection);
      } catch (error) {
        debugPrint('room identity: the session listener could not be removed: $error');
      }
    }
  }

  /// Keeps this provider attached to whatever session [controller] holds: attached when one appears, released when it goes. [adapt] builds
  /// the source of a session. Returns the call that stops following.
  VoidCallback follow<T>(ValueListenable<T?> controller, RoomAttributesSource Function(T) adapt) {
    void sync() {
      final current = controller.value;
      if (current == null) {
        detach();
      } else {
        attach(adapt(current));
      }
    }

    controller.addListener(sync);
    sync();
    return () {
      controller.removeListener(sync);
      detach();
    };
  }

  void _onConnection() {
    final source = _source;
    if (source == null) return;
    if (source.isConnected) {
      // back up: everyone is told again, the rows are built from the attributes once more
      final before = _known.keys.toSet();
      _known = _snapshot(source);
      for (final user in {...before, ..._known.keys}) {
        _changes.add(user);
      }
    } else {
      // while it is down nothing is answered: every row is told, and reads the server
      for (final user in _known.keys.toList()) {
        _changes.add(user);
      }
    }
  }

  void _onList(List<UTDParticipant> list) => _apply(list);

  void _apply(List<UTDParticipant> list) {
    final next = {for (final p in list) p.id: Map<String, String>.of(p.attributes)};
    final changed = <String>[
      for (final entry in next.entries)
        if (!mapEquals(_known[entry.key], entry.value)) entry.key,
      for (final user in _known.keys)
        if (!next.containsKey(user)) user,
    ];
    _known = next;
    for (final user in changed) {
      _changes.add(user);
    }
  }

  static Map<String, Map<String, String>> _snapshot(RoomAttributesSource source) {
    try {
      return {for (final p in source.participants) p.id: Map<String, String>.of(p.attributes)};
    } catch (_) {
      return {};
    }
  }
}
