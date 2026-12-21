import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:permission_handler/permission_handler.dart';

import '../api/stage_api.dart';
import '../core/permission_prompt.dart';
import '../core/room_manager.dart';
import '../core/reconnection_handler.dart';
import '../models/seat_model.dart';
import '../core/log.dart';

/// Drives the live_stream **stage**: the host plus host-invited co-publishers.
///
/// `live_stream` is always the unbounded seatless stage. This controller keeps a
/// tile-shaped view of it ([seats]) for the existing tile UI — the host is
/// rendered separately (full-bleed), so [seats] only carries the GUEST
/// publishers, placed positionally at tile indices 1..N (capped to the layout
/// size; the engine imposes no cap). Publishing is decoupled from moderation:
/// the stage list is publishers only (host/guest); admins moderate without
/// publishing and never appear here.
///
/// Two sources of truth (mirroring the old seat sync):
/// 1. **Room metadata (`_stage`)** — read on join & reconnect.
/// 2. **Data messages (`_stage_update`)** — real-time updates while connected.
///
/// The class name is retained for API stability; internally it is the stage.
class UTDSeatController {
  static const _tag = '[UTDStage]';
  final UTDRoomManager _roomManager;
  StreamSubscription<Map<String, dynamic>>? _dataSub;

  /// The stage API client — set via [setStageApi].
  UTDStageApi? _stageApi;

  /// The media engine room name — needed for API calls.
  String? _roomId;

  /// Exposes the room ID for use by UTDRoomController stage helpers.
  String? get roomId => _roomId;

  /// Subscription to room metadata changes (live _stage sync).
  StreamSubscription<String>? _metadataSub;

  /// Reconnection handler — tiered reconnect strategy.
  UTDReconnectionHandler? _reconnectionHandler;

  UTDSeatController(this._roomManager);

  /// Configure the stage API and room name for backend calls.
  /// Must be called after `initApi` on [UTDRoomController].
  void setStageApi(UTDStageApi stageApi, String roomId) {
    _stageApi = stageApi;
    _roomId = roomId;
    utdLog(() => '$_tag setStageApi configured for room: $roomId');
  }

  /// Reactive tile view of the stage — index 0 is the (separately-rendered)
  /// host slot; indices 1..N are guest publishers.
  final ValueNotifier<List<SeatState>> seats = ValueNotifier([]);

  /// Publish-request mode. The stage is always request-to-publish (the host
  /// invites or approves), so this is fixed to 'request'; kept for the controls
  /// bar that gates the apply-to-speak button on it.
  final ValueNotifier<String> seatMode = ValueNotifier('request');

  /// Pending stage requests (for the host/admin queue). Built from transient
  /// `_stage_request` data messages — there is no persisted server queue.
  final ValueNotifier<List<SpeakerRequest>> pendingRequests = ValueNotifier([]);

  /// Whether the LOCAL user has a stage request outstanding. `_stage_request`
  /// is delivered only to host/admins, so the requester tracks its own pending
  /// state locally to flip the apply/cancel button. Cleared when the local user
  /// lands on stage or cancels.
  final ValueNotifier<bool> localStageRequested = ValueNotifier(false);

  final StreamController<List<SeatState>> _occupiedSeatsController =
      StreamController<List<SeatState>>.broadcast();
  VoidCallback? _seatsListener;

  /// Stream of occupied tiles — emits whenever the stage changes.
  Stream<List<SeatState>> get occupiedSeatsStream =>
      _occupiedSeatsController.stream;

  /// Stage event stream for the UIKit (`_stage_request`).
  final StreamController<Map<String, dynamic>> _stageEventController =
      StreamController<Map<String, dynamic>>.broadcast();

  Stream<Map<String, dynamic>> get speakerEventStream =>
      _stageEventController.stream;

  /// Callback invoked when a `_stage_request` event is received (host/admin).
  void Function(Map<String, dynamic> data)? onStageRequest;

  /// Callback invoked when a `_banned` event targets the local user.
  void Function(Map<String, dynamic> data)? onBanned;

  /// Callback invoked when a `_kicked` (`signed_in_elsewhere`) event targets the
  /// local user — the account started a session on another device (newest-wins).
  void Function(Map<String, dynamic> data)? onKicked;

  /// Callback invoked when a `_removed` event reaches the local user: the host or an admin removed him (`reason: kicked`, or
  /// `banned`). Sent just before the removal, so the reason is known when the disconnect lands.
  void Function(Map<String, dynamic> data)? onRemoved;

  /// Callback invoked when the host broadcasts `_live_ended` (the live is over).
  void Function()? onLiveEnded;

  /// Invoked with the room metadata's `_chat_bans` (identity -> end or null) on join and on
  /// every room-metadata change: who the server has banned from writing.
  void Function(Object? bannedIds)? onChatBanMetadata;

  /// Callback invoked when a `_role_change` event is received (for ANY user).
  void Function(Map<String, dynamic> data)? onRoleChanged;

  /// Callback invoked when the room has been disconnected long enough (>60s)
  /// that the reconnection handler gives up.
  void Function()? onForceExit;

  /// Tile-layout capacity (host slot + guest tiles). Guests beyond this are not
  /// shown (the package's UI cap; the engine stage is uncapped).
  int _seatCount = 4;

  /// Monotonic counter bumped on every [_applyStageState]. Lets awaited GET
  /// /stage paths detect that a fresher real-time apply landed during the await
  /// and skip a stale result.
  int _applyGeneration = 0;

  // ---------------------------------------------------------------------------
  // Initialization
  // ---------------------------------------------------------------------------

  /// Initialize the tile layout. Stage publishers are populated from room
  /// metadata (`_stage`) and `_stage_update` messages.
  void initSeats(int seatCount) {
    utdLog(() => '$_tag initSeats(seatCount: $seatCount)');
    // A new session starts with nobody banned from writing: this controller may be reused for another
    // room, and the list is read again from THAT room's metadata below (null = the key is not there).
    // Without it room A's list, and the local user's own flag, would follow him into room B.
    onChatBanMetadata?.call(null);
    // Idempotent re-init: a same-instance reconnect (connect() again without leave()) re-runs this.
    // Tear down the prior generation first so the old data/metadata subscriptions, the seats
    // listener, the connection-state listener and the reconnection handler are not orphaned (which
    // would double-fire stage events and leak). stopListening() is null-safe on the first call.
    stopListening();
    _seatCount = seatCount > 0 ? seatCount : 1;
    _departed.clear();
    _lastStage = null;
    seats.value = List.generate(_seatCount, (i) => SeatState(index: i));
    _seatsListener = () {
      if (_disposed) return;
      final occupied = seats.value.where((s) => s.isOccupied).toList();
      _occupiedSeatsController.add(occupied);
    };
    seats.addListener(_seatsListener!);
    _listenToBackendMessages();
    _listenToRoomMetadataChanges();
    _initReconnectionHandler();

    // Read initial stage state from room metadata.
    _readRoomMetadataStage();
  }

  // ---------------------------------------------------------------------------
  // Read stage state from Room Metadata (_stage)
  // ---------------------------------------------------------------------------

  void _readRoomMetadataStage() {
    if (!_roomManager.hasRoom) return;

    final metadataStr = _roomManager.roomMetadata;
    if (metadataStr == null || metadataStr.isEmpty) {
      _fetchStageFromApiOnce();
      return;
    }
    try {
      final meta = jsonDecode(metadataStr) as Map<String, dynamic>;
      onChatBanMetadata?.call(meta['_chat_bans']);
      final stageData = meta['_stage'] as Map<String, dynamic>?;
      if (stageData != null) {
        _applyStageState(stageData);
      } else {
        _fetchStageFromApiOnce();
      }
    } catch (e) {
      _fetchStageFromApiOnce();
    }
  }

  /// One-time fallback: fetch the stage from GET /stage when metadata is empty.
  Future<void> _fetchStageFromApiOnce() async {
    if (_stageApi == null || _roomId == null) return;
    try {
      final gen = _applyGeneration;
      final data = await _stageApi!.getStage(roomName: _roomId!);
      if (_applyGeneration == gen) _applyStageState(data);
    } catch (e) {
      utdLog(() => '$_tag _fetchStageFromApiOnce — error: $e');
    }
  }

  /// Re-sync the stage from room metadata. Call this on reconnect.
  void resyncFromMetadata() => _readRoomMetadataStage();

  // ---------------------------------------------------------------------------
  // Apply stage state (_stage_update or _stage metadata or GET /stage)
  // ---------------------------------------------------------------------------

  /// Applies the full stage state. All three sources share the shape
  /// `{ "members": [{ "identity": ..., "name": ..., "role": ... }] }`.
  void _applyStageState(Map<String, dynamic> data) {
    if (_disposed) return;
    _applyGeneration++;
    _lastStage = data;

    final rawMembers = (data['members'] as List<dynamic>?) ?? const [];
    // Publishers only (host + guests). The host fills the full-bleed tile and is
    // rendered separately, so it is excluded from the guest tile strip.
    final guests = <Map<String, dynamic>>[];
    for (final m in rawMembers) {
      if (m is! Map) continue;
      final role = m['role'] as String?;
      if (role == 'host') continue;
      if (_departed.contains(m['identity'])) continue; // he left the room: no tile, whatever a late snapshot says
      guests.add(m.cast<String, dynamic>());
    }

    final newSeats = List<SeatState>.generate(_seatCount, (i) {
      if (i == 0) return const SeatState(index: 0); // host slot (rendered separately)
      final gi = i - 1;
      if (gi < guests.length) {
        final m = guests[gi];
        return SeatState(
          index: i,
          occupantUserId: m['identity'] as String?,
          attributes: _attrsOf(m),
        );
      }
      return SeatState(index: i);
    });

    if (!listEquals(newSeats, seats.value)) {
      seats.value = newSeats;
    }

    // Drop any pending request that is now on stage, and clear the local
    // requester flag once the local user is publishing.
    final onStage = guests.map((m) => m['identity'] as String?).whereType<String>().toSet();
    if (pendingRequests.value.any((r) => onStage.contains(r.identity))) {
      pendingRequests.value =
          pendingRequests.value.where((r) => !onStage.contains(r.identity)).toList();
    }
    final me = _roomManager.localParticipant?.identity;
    if (me != null && onStage.contains(me) && localStageRequested.value) {
      localStageRequested.value = false;
    }
  }

  /// Test seam: applies a stage snapshot as the live paths do.
  @visibleForTesting
  void debugApplyStageState(Map<String, dynamic> data) => _applyStageState(data);

  /// People who left the room and whom the engine has not yet taken off the stage. A guest tile of one of them is shown empty whatever
  /// a snapshot says (a late `_stage_update`, sent before the engine saw the leave, still lists him). Cleared when he joins again, on
  /// a new room and after a reconnection (the stage is read again then).
  final Set<String> _departed = <String>{};

  /// The last stage snapshot applied, so a leave can redraw the tiles without a new push.
  Map<String, dynamic>? _lastStage;

  /// A participant left the room: his guest tile empties on this screen at once, without waiting for the engine's `_stage_update`, which
  /// can be late or lost. The local user is not touched, and the host's own leave is handled by the controller's grace window.
  void onParticipantLeft(String identity) {
    if (_disposed || identity.isEmpty || identity == _roomManager.localIdentity) return;
    // while OUR connection restarts, the media client reports everybody as gone and then as back: that is not a leave
    if (_roomManager.connectionState.value == UTDConnectionState.reconnecting) return;
    // the same identity can already be back (a new session joined before the old one's leave arrived)
    if (_roomManager.remoteParticipants.any((p) => p.identity == identity)) return;
    _departed.add(identity);
    _redrawFromLastStage();
  }

  /// A participant joined the room: his tile is shown again as the engine says (the next snapshot, or the last one if it still has him).
  void onParticipantJoined(String identity) {
    if (_disposed || !_departed.remove(identity)) return;
    _redrawFromLastStage();
  }

  void _redrawFromLastStage() {
    final last = _lastStage;
    if (last == null) return;
    final generation = _applyGeneration; // a redraw is not a fresher snapshot: it must not make an awaited GET /stage look stale
    _applyStageState(last);
    _applyGeneration = generation;
  }

  Map<String, String> _attrsOf(Map<String, dynamic> m) {
    final attrs = <String, String>{};
    final raw = m['attributes'];
    if (raw is Map) {
      for (final e in raw.entries) {
        if (e.value != null) attrs[e.key.toString()] = e.value.toString();
      }
    }
    final name = m['name'] as String?;
    if (name != null && name.isNotEmpty) attrs['name'] = name;
    return attrs;
  }

  // ---------------------------------------------------------------------------
  // Stage operations — call the REST API, let _stage_update settle the state
  // ---------------------------------------------------------------------------

  /// How the kit asks the user for the microphone (and, on Android, Bluetooth) permission when they ask to go on stage. `null` (the
  /// default): the kit calls `permission_handler` itself, one request at a time. Set it when your app routes its permission dialogs
  /// through one queue (see [UTDPermissionRequester]). The widget sets it from `UTDLiveRoomConfig.requestPermission`.
  UTDPermissionRequester? requestPermission;

  /// Asks for the microphone (and, on Android, Bluetooth) permission. Each request goes through the kit's one queue and never throws
  /// (3.11.1): a request that fails, for example while another dialog of the app is running, leaves the request to go on as if the
  /// prompt had been skipped.
  @visibleForTesting
  Future<void> requestStagePermissions() async {
    await utdAskPermission(Permission.microphone, requester: requestPermission, tag: _tag);
    if (defaultTargetPlatform == TargetPlatform.android) {
      await utdAskPermission(Permission.bluetoothConnect, requester: requestPermission, tag: _tag);
    }
  }

  /// The local viewer asks to go on stage (audience → request).
  Future<bool> requestStage() async {
    if (_stageApi == null || _roomId == null) return false;
    final me = _roomManager.localParticipant?.identity;
    if (me == null) return false;

    // Pre-grant the mic/BT permissions the guest will need once promoted, so the
    // jump to publishing is instant (mirrors the old takeSeat permission prep).
    await requestStagePermissions();

    try {
      await _stageApi!.requestStage(roomName: _roomId!, identity: me);
      if (_disposed) return false; // disposed during the await — don't touch the notifier
      localStageRequested.value = true;
      return true;
    } catch (e) {
      utdLog(() => '$_tag requestStage — error: $e');
      return false;
    }
  }

  /// Clear the local user's outstanding stage request (no server round-trip —
  /// the request is a transient host-side signal).
  void cancelLocalRequest() {
    localStageRequested.value = false;
  }

  /// Host/admin adds [targetIdentity] to the stage (grant publish).
  Future<bool> addToStage(String targetIdentity) async {
    if (_stageApi == null || _roomId == null) return false;
    final actor = _roomManager.localParticipant?.identity;
    if (actor == null) return false;
    try {
      await _stageApi!.addToStage(
        roomName: _roomId!,
        targetIdentity: targetIdentity,
        actorIdentity: actor,
      );
      removeRequest(targetIdentity);
      return true;
    } catch (e) {
      utdLog(() => '$_tag addToStage — error: $e');
      return false;
    }
  }


  /// Host/admin INVITES [targetIdentity] onto the stage — an ask, not a
  /// promotion. The target stays audience and receives a `_stage_invitation`;
  /// only their accept grants publish. [expiresIn] is the window the host app
  /// chooses (the engine clamps it to 10s..10min and enforces it).
  ///
  /// Returns the engine's response (with `invitation_id`), or null on failure.
  Future<Map<String, dynamic>?> inviteToStage(
    String targetIdentity, {
    Duration? expiresIn,
  }) async {
    if (_stageApi == null || _roomId == null) return null;
    final actor = _roomManager.localParticipant?.identity;
    if (actor == null) return null;
    try {
      final res = await _stageApi!.inviteToStage(
        roomName: _roomId!,
        identity: actor,
        targetIdentity: targetIdentity,
        expiresIn: expiresIn,
      );
      removeRequest(targetIdentity);
      return res;
    } catch (e) {
      utdLog(() => '$_tag inviteToStage — error: $e');
      return null;
    }
  }

  /// The invitee accepts. Only this promotes them; the publish grant arrives
  /// from the engine, which is what makes the kit enable their media.
  /// Throws on failure so the caller can distinguish an expired invitation
  /// (410) from a refusal.
  Future<Map<String, dynamic>> acceptStageInvitation(int invitationId) async {
    final actor = _roomManager.localParticipant?.identity;
    if (_stageApi == null || _roomId == null || actor == null) {
      throw StateError('stage API not configured');
    }
    return _stageApi!.acceptStageInvitation(
      roomName: _roomId!,
      invitationId: invitationId,
      identity: actor,
    );
  }

  /// The invitee refuses; they stay audience and the host is notified.
  Future<bool> declineStageInvitation(int invitationId) async {
    final actor = _roomManager.localParticipant?.identity;
    if (_stageApi == null || _roomId == null || actor == null) return false;
    try {
      await _stageApi!.declineStageInvitation(
        roomName: _roomId!,
        invitationId: invitationId,
        identity: actor,
      );
      return true;
    } catch (e) {
      utdLog(() => '$_tag declineStageInvitation — error: $e');
      return false;
    }
  }

  /// Host/admin removes the publisher occupying tile [index] from the stage.
  Future<bool> kickFromSeat(int index, {required String identity}) async {
    final occupant = (index >= 0 && index < seats.value.length)
        ? seats.value[index].occupantUserId
        : null;
    if (occupant == null) return false;
    return removeFromStage(occupant);
  }

  /// Host/admin removes [targetIdentity] from the stage (revoke publish).
  Future<bool> removeFromStage(String targetIdentity) async {
    if (_stageApi == null || _roomId == null) return false;
    final actor = _roomManager.localParticipant?.identity;
    if (actor == null) return false;
    try {
      await _stageApi!.removeFromStage(
        roomName: _roomId!,
        targetIdentity: targetIdentity,
        actorIdentity: actor,
      );
      return true;
    } catch (e) {
      utdLog(() => '$_tag removeFromStage — error: $e');
      return false;
    }
  }

  /// The local co-publisher steps down from the stage themselves.
  Future<bool> leaveSeat(String identity) async {
    if (_stageApi == null || _roomId == null) return false;
    try {
      await _stageApi!.leaveStage(roomName: _roomId!, identity: identity);
      return true;
    } catch (e) {
      utdLog(() => '$_tag leaveStage — error: $e');
      return false;
    }
  }

  /// Drop a pending request from the host queue (after approve/reject).
  void removeRequest(String identity) {
    if (!pendingRequests.value.any((r) => r.identity == identity)) return;
    pendingRequests.value =
        pendingRequests.value.where((r) => r.identity != identity).toList();
  }

  // ---------------------------------------------------------------------------
  // Query helpers
  // ---------------------------------------------------------------------------

  /// Tile index for [userId], or -1 if they are not a guest publisher.
  int getSeatIndexByUserId(String userId) {
    return seats.value.indexWhere((s) => s.occupantUserId == userId);
  }

  // ---------------------------------------------------------------------------
  // Room metadata live listener
  // ---------------------------------------------------------------------------

  void _listenToRoomMetadataChanges() {
    _metadataSub = _roomManager.roomMetadataStream.listen((metadataStr) {
      try {
        final meta = jsonDecode(metadataStr) as Map<String, dynamic>;
        onChatBanMetadata?.call(meta['_chat_bans']);
        final stageData = meta['_stage'] as Map<String, dynamic>?;
        if (stageData != null) _applyStageState(stageData);
      } catch (e) {
        utdLog(() => '$_tag room metadata change parse error: $e');
      }
    });
  }

  // ---------------------------------------------------------------------------
  // Reconnection Handler
  // ---------------------------------------------------------------------------

  void _initReconnectionHandler() {
    _reconnectionHandler = UTDReconnectionHandler(
      onLightSync: () async {
        _departed.clear(); // the engine's state read now is the truth again
        resyncFromMetadata();
      },
      onFullSync: () async {
        _departed.clear();
        resyncFromMetadata();
        if (_stageApi != null && _roomId != null) {
          final gen = _applyGeneration;
          try {
            final data = await _stageApi!.getStage(roomName: _roomId!);
            if (_applyGeneration == gen) _applyStageState(data);
          } catch (e) {
            utdLog(() => '$_tag reconnection full sync API error: $e');
          }
        }
      },
      onForceExit: () => onForceExit?.call(),
    );
    _roomManager.connectionState.addListener(_onConnectionStateChanged);
  }

  void _onConnectionStateChanged() {
    final state = _roomManager.connectionState.value;
    if (state == UTDConnectionState.reconnecting ||
        state == UTDConnectionState.disconnected) {
      _reconnectionHandler?.onDisconnected();
    } else if (state == UTDConnectionState.connected) {
      _reconnectionHandler?.onReconnected();
    }
  }

  // ---------------------------------------------------------------------------
  // Private — listen to backend data messages
  // ---------------------------------------------------------------------------

  void _listenToBackendMessages() {
    _dataSub = _roomManager.dataStream.listen((data) {
      if (_disposed) return;
      final type = data['type'] as String?;
      if (type == null) return;

      switch (type) {
        case '_stage_update':
          _applyStageState(data);
          break;
        case '_stage_request':
          _handleStageRequest(data);
          _stageEventController.add(data);
          onStageRequest?.call(data);
          break;
        case '_stage_invitation':
          // An invitation ASKS — the viewer is still audience until they
          // accept. The controller owns the ask/answer flow.
          _stageEventController.add(data);
          onStageInvitation?.call(data);
          break;
        case '_stage_invitation_accepted':
        case '_stage_invitation_declined':
          _stageEventController.add(data);
          onStageInvitationAnswered?.call(data);
          break;
        case '_stage_invitation_expired':
          // The host-chosen window closed with no answer. Sent to BOTH parties.
          _stageEventController.add(data);
          onStageInvitationExpired?.call(data);
          break;
        case '_banned':
          final target = data['identity'] as String?;
          final me = _roomManager.localParticipant?.identity;
          if (target == null || me == null || target == me) {
            onBanned?.call(data);
          }
          break;
        case '_kicked':
          onKicked?.call(data);
          break;
        case '_removed':
          onRemoved?.call(data);
          break;
        case '_role_change':
          onRoleChanged?.call(data);
          break;
        case '_live_ended':
          onLiveEnded?.call();
          break;
      }
    });
  }

  /// Fired on a targeted `_stage_invitation`: the host asked THIS user to go
  /// live. Wired by [UTDRoomController] to the ask/answer flow.
  void Function(Map<String, dynamic> data)? onStageInvitation;

  /// Fired on the host's side when an invitation is accepted or declined.
  void Function(Map<String, dynamic> data)? onStageInvitationAnswered;

  /// Fired on both sides when an invitation's window closes unanswered.
  void Function(Map<String, dynamic> data)? onStageInvitationExpired;

  /// Accumulate a transient `_stage_request` into the host-side pending queue
  /// (deduped; skipped if the requester is already on stage).
  void _handleStageRequest(Map<String, dynamic> data) {
    final identity = data['identity'] as String?;
    if (identity == null || identity.isEmpty) return;
    if (pendingRequests.value.any((r) => r.identity == identity)) return;
    if (getSeatIndexByUserId(identity) >= 0) return; // already publishing
    pendingRequests.value = [
      ...pendingRequests.value,
      SpeakerRequest(id: identity.hashCode, identity: identity),
    ];
  }

  void stopListening() {
    _dataSub?.cancel();
    _dataSub = null;
    _metadataSub?.cancel();
    _metadataSub = null;
    _roomManager.connectionState.removeListener(_onConnectionStateChanged);
    _reconnectionHandler?.dispose();
    _reconnectionHandler = null;
    if (_seatsListener != null) {
      seats.removeListener(_seatsListener!);
      _seatsListener = null;
    }
  }

  bool _disposed = false;

  void dispose() {
    if (_disposed) return;
    _disposed = true;
    utdLog(() => '$_tag dispose()');
    stopListening();
    _occupiedSeatsController.close();
    _stageEventController.close();
    seatMode.dispose();
    pendingRequests.dispose();
    localStageRequested.dispose();
    seats.dispose();
  }
}
