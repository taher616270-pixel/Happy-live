import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:utd_media_client/utd_media_client.dart';

import '../core/log.dart';
import '../core/participant_registry.dart';
import '../core/role_seeder.dart';
import '../core/room_feed.dart';
import '../models/participant_model.dart';
import '../models/role_model.dart';

/// The room's participant list: the index, the coalesced emit, the role badges and the four
/// participant-event subscriptions. Moved out of `UTDRoomController` unchanged in behaviour; the controller
/// keeps the public getters and delegates here.
class UTDRoster {
  UTDRoster({
    required UTDRoomFeed roomManager,
    required bool Function() isDisposed,
    required void Function(String identity) onParticipantLeft,
    void Function(String identity)? onParticipantJoined,
  })  : _roomManager = roomManager,
        _isDisposed = isDisposed,
        _onParticipantLeft = onParticipantLeft,
        _onParticipantJoined = onParticipantJoined {
    // a participant's metadata CLAIMING host or admin is a reason to ask the engine, never a role (see [UTDRoleSeeder] for what keeps that cheap)
    seeder = UTDRoleSeeder(registry: registry, isDisposed: () => _isDisposed() || _controller.isClosed, onChanged: scheduleEmit, localIdentity: () => _roomManager.localParticipant?.identity.toString());
  }

  /// Asks the engine who is host and who is admin when a participant claims it. The controller sets its `fetch`.
  late final UTDRoleSeeder seeder;

  final UTDRoomFeed _roomManager;
  final bool Function() _isDisposed;
  final void Function(String identity) _onParticipantLeft;
  final void Function(String identity)? _onParticipantJoined;

  /// The room's participant index. Every participant event updates ONE entry here; nothing rebuilds the room. Its
  /// role overlay (from `_role_change` and the list-by-role seed) lives inside it, so a departed user's role cannot
  /// outlive them.
  final UTDParticipantRegistry registry = UTDParticipantRegistry();

  final StreamController<List<UTDParticipant>> _controller = StreamController<List<UTDParticipant>>.broadcast();

  Stream<List<UTDParticipant>> get stream => _controller.stream;

  /// Cached identity→role map for the default seat grid's badges. Recomputed only when participants/roles actually
  /// change (the single [emit] funnel), not on every grid rebuild.
  final ValueNotifier<Map<String, String>> rolesNotifier = ValueNotifier<Map<String, String>>(const <String, String>{});

  bool _emitScheduled = false;
  StreamSubscription<Participant>? _joinedSub;
  StreamSubscription<Participant>? _leftSub;
  StreamSubscription<Participant>? _attributesSub;
  StreamSubscription<Participant>? _metadataSub;
  VoidCallback? _micHeldListener;

  bool get _closed => _isDisposed() || _controller.isClosed;

  /// The room's participants. Served from the index.
  List<UTDParticipant> get participants => registry.participants;

  /// identity → role, as the engine told it.
  Map<String, String> get roles => registry.roles;

  void refresh() {
    if (_closed) return;
    emit();
  }

  /// Asks for ONE notification after the current burst of events settles. A room filling up delivers joins in
  /// bursts; collapsing them into one microtask-deferred emit removes the rebuild storm at no latency cost.
  void scheduleEmit() {
    if (_isDisposed() || _emitScheduled) return;
    _emitScheduled = true;
    scheduleMicrotask(() {
      _emitScheduled = false;
      emit();
    });
  }

  /// Single funnel for participant-list + role-badge updates.
  void emit() {
    if (_closed) return;
    rolesNotifier.value = roles;
    _controller.add(participants);
  }

  /// Snapshots what the kit needs from an RTC participant. The ONLY place the room logic reads the SDK's
  /// participant type.
  static UTDParticipantFacts factsOf(Participant p) => UTDParticipantFacts(
        identity: p.identity.toString(),
        name: p.name,
        metadata: p.metadata,
        attributes: Map<String, String>.from(p.attributes),
        isMicEnabled: p.isMicrophoneEnabled(),
        isSpeaking: p.isSpeaking,
      );

  /// Seeds the index from the live room — on (re)connect only, never per event.
  void seed() {
    registry.clear();
    final local = _roomManager.localParticipant;
    if (local != null) registry.upsert(factsOf(local));
    for (final p in _roomManager.remoteParticipants) {
      try {
        registry.upsert(factsOf(p));
      } catch (_) {
        // Disposed mid-iteration by the SDK — it is gone from the room anyway.
      }
    }
  }

  /// Every handler updates ONE entry in the index and asks for a coalesced emit; a 300-person room costs the same
  /// per event as a 3-person one. Logs are gated because `participants.length` materializes the list.
  void listen() {
    cancelSubscriptions();
    _joinedSub = _roomManager.participantJoinedStream.listen((p) {
      if (_closed) return;
      registry.upsert(factsOf(p));
      _onParticipantJoined?.call(p.identity.toString());
      utdLog(() => '👤 [VISITORS] joined: ${p.identity} — total: ${registry.length}');
      scheduleEmit();
    });
    _leftSub = _roomManager.participantLeftStream.listen((p) {
      if (_closed) return;
      // The engine also cleans the seat (its participant_left webhook, then a `_seat_update`), but that can be late or lost, so the
      // seat controller empties this person's seat here too. Removing the entry also drops the role overlay, so a stale role cannot
      // outlive its owner.
      registry.remove(p.identity.toString());
      _onParticipantLeft(p.identity);
      utdLog(() => '👤 [VISITORS] left: ${p.identity} — total: ${registry.length}');
      scheduleEmit();
    });
    // Avatar / rank / frame updates are the app's most frequent write; upsert re-decodes metadata only when the
    // metadata itself changed.
    _attributesSub = _roomManager.participantAttributesChangedStream.listen((p) {
      if (_closed) return;
      registry.upsert(factsOf(p));
      scheduleEmit();
    });
    // Metadata is only read for a CLAIM of host/admin (a reason to ask the engine); the role badges come from the engine's answer.
    _metadataSub = _roomManager.participantMetadataChangedStream.listen((p) {
      if (_closed) return;
      registry.upsert(factsOf(p));
      scheduleEmit();
    });
    // A host who plays a song into the room is not muted for the server; the host says it in a message and the list shows it.
    final held = _roomManager.micMutedByMessage;
    void onHeld() {
      if (_closed) return;
      if (registry.setMicMutedByMessage(held.value)) scheduleEmit();
    }

    _micHeldListener = onHeld;
    held.addListener(onHeld);
    onHeld();
  }

  void cancelSubscriptions() {
    _joinedSub?.cancel();
    _leftSub?.cancel();
    _attributesSub?.cancel();
    _metadataSub?.cancel();
    _joinedSub = _leftSub = _attributesSub = _metadataSub = null;
    seeder.stop();
    final l = _micHeldListener;
    if (l != null) {
      _roomManager.micMutedByMessage.removeListener(l);
      _micHeldListener = null;
    }
  }

  /// The participant's role, as the ENGINE told it (the `_role_change` messages and the by-role lists), and `audience`, the default, for
  /// somebody in the room it said nothing about. `null` while a participant claims host or admin and the engine has not answered yet
  /// (unknown, not `audience`), and for somebody who is not in the room. A participant's own metadata is never read for it: every
  /// participant can write his own, so `role: host` in it proves nothing.
  String? roleOf(String identity) {
    final told = registry.roles[identity];
    if (told != null) return told;
    if (registry.hasPendingClaim(identity)) return null;
    return registry.byIdentity(identity) != null ? 'audience' : null;
  }

  /// All moderators currently IN the room — the host first, then admins, each carrying the attributes the app
  /// published for them.
  List<UTDRoomAdmin> get admins => adminsFrom(participants, roles);

  /// Pure core of [admins]: filters [all] down to host/admin using [roles] (identity → role), host first, then
  /// admins by name.
  static List<UTDRoomAdmin> adminsFrom(
    List<UTDParticipant> all,
    Map<String, String> roles, {
    bool includeHost = true,
  }) {
    final result = <UTDRoomAdmin>[];
    for (final p in all) {
      final role = roles[p.id];
      if (role != 'admin' && role != 'host') continue;
      if (role == 'host' && !includeHost) continue;
      result.add(UTDRoomAdmin(id: p.id, name: p.name, role: role!, attributes: p.attributes));
    }
    result.sort((a, b) {
      if (a.isHost != b.isHost) return a.isHost ? -1 : 1;
      return a.name.compareTo(b.name);
    });
    return result;
  }

  void dispose() {
    cancelSubscriptions();
    _controller.close();
    registry.clear();
    rolesNotifier.dispose();
  }
}
