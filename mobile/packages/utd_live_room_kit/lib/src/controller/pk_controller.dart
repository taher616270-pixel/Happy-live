import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:utd_media_client/utd_media_client.dart';

import '../api/pk_api.dart';
import '../models/pk_battle_model.dart';
import 'utd_room_controller.dart';
import '../core/log.dart';
import '../core/constants.dart';
import '../models/video_quality.dart';

/// Random-match lifecycle for the "random PK" flow. Bind a matching dialog to
/// [UTDPkController.matchState]: show it on [matching], dismiss on any other
/// state (`matched` continues into the normal battle flow via
/// [UTDPkController.battle]).
enum UTDPkMatchState {
  /// Not in the queue.
  idle,

  /// Waiting in the engine's match queue.
  matching,

  /// Paired — the battle is ACTIVE and [UTDPkController.battle] carries it.
  matched,

  /// The queue TTL elapsed with no pairing (engine pushed `_pk_match_timeout`).
  timeout,

  /// The host cancelled via [UTDPkController.cancelRandomMatch].
  cancelled,
}

/// Drives the **PK battle** feature on top of a connected [UTDRoomController].
///
/// The engine owns the battle lifecycle and the score; this controller:
///  - sends invite/accept/reject/cancel/end via [UTDPkApi],
///  - mirrors the live battle state from the `_pk_*` data channel messages into
///    [battle] / [incomingInvite] (what the prebuilt UI binds to), and
///  - performs the **SFU-native dual-publish**: on activation each host opens a
///    SECOND [Room] into the OPPONENT's room and republishes their own camera +
///    mic there, so both audiences see both hosts as ordinary tracks.
///
/// ### Why the split layout needs no cross-room rendering
/// The cross-room token is minted with the host's OWN home identity (see
/// `pkManager.mintCrossRoomToken`). So a host dual-publishing into the opponent's
/// room appears there under their real identity — and in EVERY participant's
/// local room both battling hosts are present as tracks. The UI simply renders
/// `cameraTrackFor(host_a)` beside `cameraTrackFor(host_b)`. The second [Room] is
/// an outbound publish pipe only; it is never rendered.
///
/// ### The shared-native-camera hazard (why the fork has `markDetached`)
/// A phone can open its physical camera once (Android Camera2 forbids twice) and
/// the native `MediaStreamTrack` cannot be cloned on mobile. So the cross-room
/// video/audio tracks SHARE the home camera/mic's native handles. Tearing the
/// cross Room down must never call `mediaStreamTrack.stop()` on those shared
/// handles or the home broadcast goes dark. The fork's [Track.markDetached]
/// makes a wrapper's `stop()`/`dispose()` skip the native teardown; the cross
/// Room is also built with `stopLocalTrackOnUnpublish: false` as defense in
/// depth. Together, cross-room teardown is safe for the home camera.
class UTDPkController {
  final UTDRoomController _room;
  UTDPkApi _api;

  UTDPkController(this._room, this._api);

  /// Rebind to a freshly built API client. initApi() rebuilds every API client
  /// (and can run more than once — default hosts first, then the app's real
  /// hosts); the controller instance is deliberately kept across re-inits so a
  /// live battle's dual-publish survives, but it must NOT keep calling through
  /// the stale client (wrong host / no credentials).
  // ignore: use_setters_to_change_properties
  void updateApi(UTDPkApi api) {
    _api = api;
  }

  /// The current battle touching this room (any status), or null when there is
  /// none. Rebuilt from every `_pk_update` / `_pk_score` message and REST call.
  /// Terminal states are published too so the UI can show the result, then clear
  /// itself. Bind the split layout + score bar to this.
  final ValueNotifier<UTDPkBattle?> battle = ValueNotifier<UTDPkBattle?>(null);

  /// A pending invite addressed to THIS host (status `inviting`), or null. The
  /// prebuilt accept/reject dialog binds to this; [acceptInvite] / [rejectInvite]
  /// answer it.
  final ValueNotifier<UTDPkBattle?> incomingInvite =
      ValueNotifier<UTDPkBattle?>(null);

  /// Random-match state — see [UTDPkMatchState]. Terminal values (`matched`,
  /// [UTDPkMatchState.timeout], [UTDPkMatchState.cancelled]) stay until the next
  /// [requestRandomMatch]; treat them as one-shot signals when driving a dialog.
  final ValueNotifier<UTDPkMatchState> matchState =
      ValueNotifier<UTDPkMatchState>(UTDPkMatchState.idle);

  StreamSubscription<Map<String, dynamic>>? _dataSub;

  /// The outbound cross-room publish pipe (this host's camera+mic in the
  /// opponent's room), or null when not battling / not a host.
  Room? _crossRoom;
  LocalVideoTrack? _crossVideo;
  LocalAudioTrack? _crossAudio;

  /// WHICH battle the live cross-room publish belongs to.
  ///
  /// Teardown used to fire on any terminal `_pk_*` message, with nothing
  /// comparing ids: a `_pk_cancelled` for a battle that ended 30 seconds ago
  /// killed the connection of the battle running NOW. That message is broadcast
  /// to both rooms, so both hosts lost the cross-room link in the same instant —
  /// server-side each side showed a successful join followed one second later by
  /// `CLIENT_REQUEST_LEAVE`, which is the app asking to leave, not an eviction
  /// (an eviction logs `SERVICE_REQUEST_REMOVE_PARTICIPANT`, and the same log
  /// carries both, so the two are distinguishable). Reported with the exact line
  /// by an integrating team, 2026-09-22.
  ///
  /// Stamped when the publish goes live and cleared when it is torn down, so a
  /// terminal message for any OTHER battle is ignored.
  String? _dualBattleId;

  /// The ONE subscription that keeps the cross-room copies alive.
  ///
  /// It carries two jobs that both land on the ROOM's emitter, never the
  /// track's: an un-mute of our own camera or mic (re-wrap the cross-room copy
  /// onto the fresh native handle), and a camera published for the FIRST time
  /// mid-battle. A host who has never
  /// switched their camera on in this session has no camera publication at all,
  /// so there is nothing to attach to — and turning it on for the first time
  /// mid-battle creates a brand new publication that no watcher would ever see.
  /// The opponent would keep a blank tile for the rest of the battle while the
  /// host's own preview showed a working camera.
  EventsListener<RoomEvent>? _homeRoomSub;

  /// Re-entrancy guard: dual-publish start is async and can be triggered from
  /// several signals (accept response, `_pk_accepted`, `_pk_update` active,
  /// rejoin state read) — only the first wins until it completes or tears down.
  bool _startingDual = false;

  bool _disposed = false;

  String get _localId => _room.localIdentity ?? '';

  /// The ENGINE room name of the home room — what every `/api/v1/pk` call must
  /// send. NOT `roomManager.room.name`: the SFU reports the PREFIXED name
  /// (`p<appId>_<room>`, added by the engine at token mint) while the engine's
  /// PK routes look rooms up by the RAW `room_name` — sending the prefixed
  /// form 404s every PK call. Primary source: the `roomName` the app passed to
  /// [UTDRoomController.connect] (same one the stage API uses). Fallback for
  /// callers that connected without it: strip the `p<digits>_` prefix from the
  /// SFU name (inverse of the engine's `prefixRoom`).
  String? get _homeRoomName {
    final raw = _room.engineRoomName;
    if (raw != null && raw.isNotEmpty) return raw;
    final sfu = _room.roomManager.room?.name;
    if (sfu == null || sfu.isEmpty) return null;
    return sfu.replaceFirst(RegExp(r'^p\d+_'), '');
  }

  /// Whether a cross-room dual-publish is currently live.
  bool get isDualPublishing => _crossRoom != null;

  /// Refuse a host-only PK action before it reaches the network.
  ///
  /// `POST /pk`, `POST /pk/match` and `DELETE /pk/match` are all gated on the
  /// engine by `requireRoomHost`: anyone who is not the room's verified owner
  /// gets a 403. Firing them from a viewer's device is an app bug, and it used
  /// to be an INVISIBLE one — the rejection was caught and written to a
  /// debug-only log. Production had logged **3,488** such rejections before
  /// anyone looked, 3,261 of them from one project and still arriving daily.
  ///
  /// Refusing here costs the viewer nothing (the call could never have
  /// succeeded) and turns a silent 403 storm into one line the integrator can
  /// actually read.
  bool _hostOnly(String action) {
    if (_room.isLocalHost) return true;
    utdIntegrationError(
      'UTDPkController.$action() is host-only and this device is not the room '
      'host, so the request was NOT sent (the engine answers 403 to anyone '
      'else). Gate your PK controls on UTDRoomController.isLocalHost.',
    );
    return false;
  }

  // ---------------------------------------------------------------------------
  // Lifecycle (wired by UTDRoomController.connect / leave / dispose)
  // ---------------------------------------------------------------------------

  /// Begin mirroring `_pk_*` data messages into [battle] / [incomingInvite].
  /// Idempotent. Call once the room is connected.
  void start() {
    if (_disposed) return;
    _dataSub?.cancel();
    _dataSub = _room.dataStream.listen(_onData);
  }

  /// Read the live battle for this room on join, so a late-joining audience
  /// renders an in-progress battle and a host rejoining mid-battle resumes its
  /// dual-publish. Best-effort — a missing battle or a transient error is a
  /// no-op. Call after [start] once connected.
  Future<void> refreshFromRoomState() async {
    if (_disposed) return;
    final room = _homeRoomName;
    if (room == null) return;
    try {
      final res = await _api.roomState(roomName: room);
      // The room may have been left/disposed while the request was in flight —
      // writing a disposed ValueNotifier throws.
      if (_disposed) return;
      final raw = res['battle'];
      if (raw is Map<String, dynamic>) {
        final b = UTDPkBattle.fromJson(raw);
        battle.value = b;
        if (b.status == UTDPkStatus.active) {
          await _maybeStartDualPublish(b);
        }
      }
    } catch (e) {
      utdLog(() => '[UTDPkController] refreshFromRoomState failed (non-fatal): $e');
    }
  }

  /// Stop mirroring and tear down any cross-room publish. Called from
  /// [UTDRoomController.leave]; the home camera is never stopped by this.
  Future<void> stop() async {
    _dataSub?.cancel();
    _dataSub = null;
    if (!_disposed) {
      incomingInvite.value = null;
      battle.value = null;
      matchState.value = UTDPkMatchState.idle;
    }
    await _stopDualPublish();
  }

  // ---------------------------------------------------------------------------
  // Host actions
  // ---------------------------------------------------------------------------

  /// Invite [targetRoomName]'s host to battle. The caller must be this room's
  /// host (the engine rejects otherwise). Returns the created battle (status
  /// `inviting`) or null when the room isn't ready. Throws on REST error so the
  /// UI can surface 403/404/409/422.
  Future<UTDPkBattle?> invite(
    String targetRoomName, {
    int? durationSeconds,
    Map<String, dynamic>? metadata,
  }) async {
    final room = _homeRoomName;
    if (room == null) return null;
    if (!_hostOnly('invite')) return null;
    final res = await _api.invite(
      roomName: room,
      targetRoomName: targetRoomName,
      durationSeconds: durationSeconds,
      metadata: metadata,
    );
    final b = UTDPkBattle.fromJson(res);
    if (_disposed) return b; // left the room mid-request — notifier is gone
    battle.value = b;
    return b;
  }

  /// Accept the pending [incomingInvite]. The engine activates the battle and
  /// returns THIS host's cross-room token; dual-publish starts immediately.
  Future<UTDPkBattle?> acceptInvite() async {
    final inv = incomingInvite.value;
    if (inv == null) return null;
    final res = await _api.accept(battleId: inv.battleId);
    if (_disposed) return null; // left the room mid-request — notifiers are gone
    incomingInvite.value = null;
    final b = UTDPkBattle.fromJson(res);
    battle.value = b;
    final cross = UTDPkCrossRoom.fromJson(res);
    await _maybeStartDualPublish(b, cross: cross.isValid ? cross : null);
    return b;
  }

  /// Enter the app-wide random-match queue. Resolves to:
  ///  - a battle (already ACTIVE) when a waiting host was paired instantly —
  ///    dual-publish starts right away, same as an accepted invite;
  ///  - null when queued ([matchState] goes [UTDPkMatchState.matching]; a
  ///    `_pk_matched` push, `_pk_match_timeout`, or [cancelRandomMatch] follows).
  /// Throws on REST error (403/404/409/422) so the UI can surface it; the
  /// state is reset to idle on throw.
  ///
  /// [durationSeconds] is the APP's product decision (the engine only clamps
  /// to sanity bounds). On pairing, the FIRST-queued host's duration wins.
  Future<UTDPkBattle?> requestRandomMatch({int? durationSeconds}) async {
    final room = _homeRoomName;
    if (room == null) return null;
    if (!_hostOnly('requestRandomMatch')) return null;
    matchState.value = UTDPkMatchState.matching;
    Map<String, dynamic> res;
    try {
      res = await _api.requestMatch(
        roomName: room,
        durationSeconds: durationSeconds,
      );
    } catch (e) {
      if (!_disposed) matchState.value = UTDPkMatchState.idle;
      rethrow;
    }
    if (_disposed) return null;

    if (res['status'] == 'waiting') return null; // queued — pushes drive the rest

    // Instant pairing: the response is a full ACTIVE battle + our cross token.
    matchState.value = UTDPkMatchState.matched;
    final b = UTDPkBattle.fromJson(res);
    battle.value = b;
    final cross = UTDPkCrossRoom.fromJson(res);
    await _maybeStartDualPublish(b, cross: cross.isValid ? cross : null);
    return b;
  }

  /// Leave the random-match queue. Safe to call whether or not still queued —
  /// if a pairing already won the race, the engine reports `not_queued` and the
  /// `_pk_matched` push (already in flight) proceeds into the battle flow.
  Future<void> cancelRandomMatch() async {
    final room = _homeRoomName;
    if (room == null) return;
    if (!_hostOnly('cancelRandomMatch')) return;
    try {
      final res = await _api.cancelMatch(roomName: room);
      if (_disposed) return;
      if (res['status'] == 'cancelled') {
        matchState.value = UTDPkMatchState.cancelled;
      }
      // not_queued: either never queued (leave state as-is) or a concurrent
      // match won — `_pk_matched` will set [matched].
    } catch (e) {
      // Not diagnostics: a cancel that fails leaves this host QUEUED, so the
      // next opponent to look for a match pairs with a room whose host already
      // walked away. The integrator has to be able to see that happen.
      utdIntegrationError('UTDPkController.cancelRandomMatch() failed: $e — '
          'this room may still be queued for a random match.');
    }
  }

  /// Decline the pending [incomingInvite].
  Future<void> rejectInvite() async {
    final inv = incomingInvite.value;
    if (inv == null) return;
    incomingInvite.value = null;
    try {
      await _api.reject(battleId: inv.battleId);
    } catch (e) {
      utdLog(() => '[UTDPkController] rejectInvite failed: $e');
    }
  }

  /// Withdraw an invite this host sent that is still pending.
  Future<void> cancelInvite() async {
    final b = battle.value;
    if (b == null || b.status != UTDPkStatus.inviting) return;
    try {
      await _api.cancel(battleId: b.battleId);
    } catch (e) {
      utdLog(() => '[UTDPkController] cancelInvite failed: $e');
    }
  }

  /// End the active battle early (either participating host may). The engine
  /// computes the winner and broadcasts the terminal update.
  Future<void> endBattle() async {
    final b = battle.value;
    if (b == null || b.status != UTDPkStatus.active) return;
    try {
      await _api.end(battleId: b.battleId);
    } catch (e) {
      utdLog(() => '[UTDPkController] endBattle failed: $e');
    }
  }

  // ---------------------------------------------------------------------------
  // Data channel → state
  // ---------------------------------------------------------------------------

  void _onData(Map<String, dynamic> data) {
    if (_disposed) return;
    final type = data['type'];
    if (type is! String || !type.startsWith('_pk_')) return;

    final raw = data['battle'];
    final b = raw is Map<String, dynamic> ? UTDPkBattle.fromJson(raw) : null;

    switch (type) {
      case '_pk_invitation':
        // Sent targeted to the invited host only; guard by side regardless.
        if (b != null && b.sideOf(_localId) == 'b') {
          incomingInvite.value = b;
        }
        break;

      case '_pk_accepted':
        // Targeted to the inviter (host A). Carries A's cross-room token.
        if (b != null) {
          incomingInvite.value = null;
          battle.value = b;
          final cross = UTDPkCrossRoom.fromJson(data);
          _maybeStartDualPublish(b, cross: cross.isValid ? cross : null);
        }
        break;

      case '_pk_matched':
        // Targeted to the host who was WAITING in the random-match queue —
        // carries their cross-room token. The battle is already ACTIVE.
        if (b != null) {
          matchState.value = UTDPkMatchState.matched;
          battle.value = b;
          final cross = UTDPkCrossRoom.fromJson(data);
          _maybeStartDualPublish(b, cross: cross.isValid ? cross : null);
        }
        break;

      case '_pk_match_timeout':
        // The queue TTL elapsed with no pairing — close the matching dialog.
        if (matchState.value == UTDPkMatchState.matching) {
          matchState.value = UTDPkMatchState.timeout;
        }
        break;

      case '_pk_rejected':
      case '_pk_cancelled':
        incomingInvite.value = null;
        if (b != null && !_isStaleBattle(b)) battle.value = b;
        _teardownIfTerminal(b);
        break;

      case '_pk_update':
      case '_pk_score':
        if (b != null) {
          if (_isStaleBattle(b)) {
            _teardownIfTerminal(b);
            break;
          }
          battle.value = b;
          if (b.status == UTDPkStatus.active) {
            _maybeStartDualPublish(b);
          } else {
            _teardownIfTerminal(b);
          }
        }
        break;
    }
  }

  /// Tear down the cross-room publish ONLY when [b] is the battle it belongs to
  /// and that battle has actually finished.
  ///
  /// Two things deliberately do NOT tear down any more:
  ///   * `b == null` — a payload with no `battle` says nothing about which
  ///     battle ended, and tearing down on it meant a malformed or unrelated
  ///     message could kill a live link.
  ///   * a terminal battle whose id is not [_dualBattleId] — that is an older
  ///     battle finishing its own lifecycle, not this one.
  void _teardownIfTerminal(UTDPkBattle? b) {
    if (b == null || !b.status.isTerminal) return;
    final live = _dualBattleId;
    if (live != null && b.battleId != live) return;
    unawaited(_stopDualPublish());
  }

  /// Accept battle state only from the battle in play.
  ///
  /// `battle.value = b` was unconditional, so a `_pk_cancelled` for a stale
  /// battle overwrote the live one in the UI state — the score panel then read
  /// a cancelled battle while a real one was running.
  bool _isStaleBattle(UTDPkBattle b) {
    final live = _dualBattleId ?? battle.value?.battleId;
    if (live == null || b.battleId == live) return false;
    // A terminal message for a different battle is stale; a non-terminal one is
    // a NEW battle taking over, which must be allowed through.
    return b.status.isTerminal;
  }

  // ---------------------------------------------------------------------------
  // Dual-publish (SFU-native cross-room)
  // ---------------------------------------------------------------------------

  /// Ensure this host is dual-publishing into the opponent's room for [b].
  /// No-op for audiences, when already publishing, or when [b] is not active.
  /// When [cross] is null (e.g. host A missed the `_pk_accepted` push, or a host
  /// rejoined mid-battle), the token is re-fetched via the engine.
  Future<void> _maybeStartDualPublish(
    UTDPkBattle b, {
    UTDPkCrossRoom? cross,
  }) async {
    if (_disposed) return;
    if (b.status != UTDPkStatus.active) return;
    if (!b.isHost(_localId)) return;
    if (_crossRoom != null || _startingDual) return;

    _startingDual = true;
    try {
      cross ??= await _fetchCrossToken(b.battleId);
      if (cross == null || !cross.isValid) {
        utdLog(() => '[UTDPkController] no valid cross-room token — dual-publish skipped');
        return;
      }
      // A late signal can arrive after teardown/dispose; re-check under the guard.
      if (_disposed || _crossRoom != null) return;
      await _startDualPublish(cross, b.battleId);
    } finally {
      _startingDual = false;
    }
  }

  Future<UTDPkCrossRoom?> _fetchCrossToken(String battleId) async {
    try {
      final res = await _api.crossRoomToken(battleId: battleId);
      final c = UTDPkCrossRoom.fromJson(res);
      return c.isValid ? c : null;
    } catch (e) {
      utdLog(() => '[UTDPkController] crossRoomToken fetch failed: $e');
      return null;
    }
  }

  /// Open the second [Room] into the opponent's room and republish the home
  /// camera + mic there. The published tracks SHARE the home native handles and
  /// are marked detached so teardown never stops the home camera.
  Future<void> _startDualPublish(UTDPkCrossRoom cross, String battleId) async {
    // NOT a precondition any more. Bailing out here meant a host whose camera was
    // off at the moment the battle opened published NOTHING into the opponent's
    // room — not even their voice — and the battle ran with one side silent and
    // blank. The camera is optional; the connection is not.
    final home = _homeCamera;

    final crossRoom = Room(
      roomOptions: const RoomOptions(
        adaptiveStream: true,
        dynacast: true,
        // Matching the home room, which is the whole rule here: the opponent's
        // audience is listening to the same voice and must not get a thinner
        // copy of it. The host does pay it twice — 48 kbps against the 1-2 Mbps
        // of video they are already sending twice.
        defaultAudioPublishOptions: AudioPublishOptions(
          encoding: AudioEncoding.presetMusic,
          dtx: true,
        ),
        // Defense in depth: keep removePublishedTrack from stopping the shared
        // native track. The detached flag below is the primary guarantee.
        stopLocalTrackOnUnpublish: false,
      ),
    );

    try {
      // PUBLISH-ONLY. The default connect subscribes to everything in the room
      // it joins, and this device is already receiving all of it: the opponent
      // dual-publishes into OUR home room, which is where both panes render
      // from (`controller.cameraTrackFor`). Subscribing here delivered the
      // opponent's microphone a SECOND time, over a second connection with its
      // own jitter — so each host heard the other twice, a few tens of
      // milliseconds apart. That is not acoustic echo and no echo canceller
      // can remove it: it is the same voice arriving down two paths. It is
      // what users reported as echo that got worse with every battle, and it
      // also pulled the opponent's full video stream down a second time for
      // nothing.
      await crossRoom.connect(
        cross.url,
        cross.token,
        connectOptions: const ConnectOptions(autoSubscribe: false),
      );
    } catch (e) {
      // No session came up at all — nothing to salvage or isolate. Release-
      // visible on purpose: this looked EXACTLY like the stale-teardown bug
      // from the outside — join, then gone a second later, on both sides —
      // and telling them apart from a device log was impossible while the
      // only line was [utdLog] (kDebugMode-only, absent from every build a
      // user actually runs).
      utdIntegrationError('[UTDPkController] dual-publish connect failed: $e');
      await _safeDisposeRoom(crossRoom);
      return;
    }
    if (_disposed) {
      // Torn down mid-connect — release the fresh session, keep the home camera.
      await _safeDisposeRoom(crossRoom);
      return;
    }
    // The session is live from here: a per-track publish failure below must
    // never take it down, so [_crossRoom] / [_dualBattleId] are committed
    // before either track is attempted.
    _crossRoom = crossRoom;
    _dualBattleId = battleId;
    _watchHomeRoom();

    // Only publish the camera if it is actually CAPTURING right now.
    //
    // `_homeCamera` returns the publication's track, which still exists while
    // the host has their camera switched off — muted, with its native track
    // stopped. Wrapping that gave the opponent's room a publication fed by a
    // dead handle: the native side rejects it with "track is null" out of
    // `addTransceiver`. Previously that exception rolled the WHOLE cross-room
    // session back via `_stopDualPublish()`, so a camera whose source had
    // already ended took the mic — and the opponent's connection — down with
    // it. Now the publish attempt is isolated: a failure here only skips the
    // video for this pass.
    //
    // When the camera comes back, [_watchHomeRoom] publishes it then. The
    // voice goes out either way — that is the part that must never wait.
    final publishCamera = home != null && !home.muted;
    if (publishCamera) {
      try {
        // ignore: invalid_use_of_internal_member
        final crossVideo = LocalVideoTrack(
          TrackSource.camera,
          home.mediaStream,
          home.mediaStreamTrack,
          home.currentOptions,
        );
        // ignore: invalid_use_of_internal_member
        crossVideo.markDetached();
        // A PK doubles the host's uplink: the same camera is published into two
        // rooms at once. Publishing it twice at the home tier meant ~4.6 Mbps out
        // of one phone at the old HD default, with nothing compensating for it.
        //
        // The cross-room copy goes out ONE tier lower, which costs nothing
        // visually: during a battle the host occupies half the screen, so the
        // opposing room's viewers see this stream at half the width they would
        // otherwise.
        await crossRoom.localParticipant?.publishVideoTrack(
          crossVideo,
          publishOptions: VideoPublishOptions(
            videoEncoding: _room.videoQuality.lower.parameters.encoding,
            videoSimulcastLayers: _room.videoQuality.lower.simulcastLayers,
            videoCodec: UTDConstants.defaultVideoCodec,
            backupVideoCodec: const BackupVideoCodec(
              enabled: true,
              codec: UTDConstants.backupVideoCodec,
            ),
          ),
        );
        _crossVideo = crossVideo;
      } catch (e) {
        // One failed track must not cost the opponent the other one — log and
        // move on; the mic below still gets a chance.
        utdIntegrationError(
            '[UTDPkController] cross-room camera publish failed: $e — video deferred');
      }
    } else {
      utdLog(() => '[UTDPkController] home camera is off — cross-room video '
          'deferred until it comes back');
    }

    // Mic: the SAME guard the camera gets above, which it never had. A mic
    // muted the old way (before `utd_media_client` 2.12.0 the default, and still the
    // behavior when the server kill switch is on) has its native handle
    // stopped exactly like a camera switched off does — `LocalTrack.mute()`
    // runs `stop()` before `updateMuted(true, ...)` either way — so
    // `mic.muted` is the same signal `home.muted` already is above. Since 2.12.0 a mute keeps
    // the capture open and `mic.muted` stays the right guard (a muted track publishes silence). Publishing
    // through it anyway threw "track is null" out of `addTransceiver`, and
    // because that exception used to tear down the whole cross-room session,
    // a muted mic took an already-live opponent camera down with it. Measured
    // 2026-09-30: 5/5 on one project, 24/81 on another, both `CLIENT_INITIATED`
    // in the same second as the join server-side.
    //
    // When the mic comes back, [_watchHomeRoom]'s `TrackUnmutedEvent` handler
    // re-wraps it via [_republishCrossAudio] — already wired, never reached
    // for this case because the exception used to kill the session first.
    final mic = _homeMic;
    final publishMic = mic != null && !mic.muted;
    if (publishMic) {
      try {
        // ignore: invalid_use_of_internal_member
        final crossAudio = LocalAudioTrack(
          TrackSource.microphone,
          mic.mediaStream,
          mic.mediaStreamTrack,
          mic.currentOptions,
        );
        // ignore: invalid_use_of_internal_member
        crossAudio.markDetached();
        await crossRoom.localParticipant?.publishAudioTrack(crossAudio);
        _crossAudio = crossAudio;
      } catch (e) {
        utdIntegrationError(
            '[UTDPkController] cross-room mic publish failed: $e — audio deferred');
      }
    } else {
      utdLog(() => '[UTDPkController] home mic is muted — cross-room audio '
          'deferred until it unmutes');
    }

    utdLog(() => '[UTDPkController] dual-publish live → ${cross.roomName}');
  }

  /// Re-wrap the cross-room microphone after the host un-mutes.
  ///
  /// The cross copy wraps the home mic's NATIVE handle — it has to, because a
  /// phone opens the microphone once and the handle cannot be cloned. Muting the
  /// home mic runs `LocalTrack.mute()`, which in the old mute (before `utd_media_client` 2.12.0, or
  /// with the server kill switch on) calls `stop()` on the home track, and that stops the shared native
  /// track and disposes its stream. The `isDetached` guard protects the cross
  /// WRAPPER from stopping the handle itself — it does not protect the handle
  /// from the OWNER stopping it.
  ///
  /// Un-muting then calls `restartTrack()`: a fresh `getUserMedia` plus
  /// `replaceTrack` on the HOME sender only. The cross room keeps publishing the
  /// dead handle, so the opponent hears nothing, and only the next battle (which
  /// re-reads the mic) brings the voice back. Measured by an integrating team on
  /// an SM-A175F: 79-83 kbps still leaving the device while the opponent heard
  /// silence — the device was sending, just not down this pipe.
  ///
  /// So: on every un-mute of the home mic, swap the cross publication for a new
  /// wrapper around the new handle.
  /// Re-wrap the cross-room CAMERA after the host turns theirs back on.
  ///
  /// Exactly the microphone story, and it was left out of that fix: the cross
  /// video wrapper holds the home camera's native handle as it was when the
  /// battle started. Turning the camera off stops that handle; turning it back on
  /// runs `restartTrack()`, which builds a NEW native track and calls
  /// `replaceTrack` on the HOME sender only. The cross-room sender keeps pushing
  /// the stopped one.
  ///
  /// Nothing about that is visible from the server: the cross publication is
  /// never unpublished, so its span stays open and its track id never changes —
  /// production showed one continuous cross-room video span across three battles
  /// while the OS camera log showed four disconnect/reconnect cycles inside them.
  /// What the opponent's room receives is the last frame before the toggle,
  /// frozen. Measured on two devices by an integrating team, 2026-09-23: each
  /// host's own preview live, each host's remote tile frozen, in both directions.
  /// Catch a camera published for the first time DURING a battle.
  ///
  /// `TrackUnmutedEvent` is built in `LocalTrackPublication._onTrackMuteUpdated`
  /// and sent to `[participant.events, participant.room.events]` — never to the
  /// track's own emitter. Subscribing to the track, which is what 3.8.5 through
  /// 3.8.10 did, meant every cross-room re-wrap was dead code: shipped four
  /// times, described as fixed in four changelogs, and unable to run once. The
  /// integrator who kept reporting that the signature had not moved across three
  /// releases was reading it correctly.
  void _watchHomeRoom() {
    _homeRoomSub?.dispose();
    final room = _room.roomManager.room;
    if (room == null) return;
    final localId = _localId;
    _homeRoomSub = room.createListener()
      // A camera published for the first time mid-battle.
      ..on<LocalTrackPublishedEvent>((e) {
        if (_crossRoom == null) return;
        if (e.publication.source == TrackSource.camera) {
          unawaited(_republishCrossVideo());
        } else if (e.publication.source == TrackSource.microphone) {
          unawaited(_republishCrossAudio());
        }
      })
      // ...and the un-mute that this controller could never see before. The
      // event carries the participant, so it is filtered to OUR OWN tracks:
      // a remote participant un-muting must not re-publish anything of ours.
      ..on<TrackUnmutedEvent>((e) {
        if (_crossRoom == null) return;
        if (e.participant.identity != localId) return;
        if (e.publication.source == TrackSource.camera) {
          unawaited(_republishCrossVideo());
        } else if (e.publication.source == TrackSource.microphone) {
          unawaited(_republishCrossAudio());
        }
      });
  }

  /// Swap the cross-room camera publication onto the home camera's CURRENT
  /// handle. No-op when there is no live cross publish, or when the handle did
  /// not actually change.
  Future<void> _republishCrossVideo() async {
    final room = _crossRoom;
    final stale = _crossVideo;
    if (room == null) return;
    final home = _homeCamera;
    if (home == null) return;
    // Same rule as the start path: never wrap a camera that is not capturing.
    // Without this, a mute arriving between the publish event and this call
    // would re-create exactly the dead-handle publication this method exists to
    // replace.
    if (home.muted) return;
    if (stale != null && identical(stale.mediaStreamTrack, home.mediaStreamTrack)) {
      return;
    }
    try {
      final sid = stale?.sid;
      if (sid != null) await room.localParticipant?.removePublishedTrack(sid);
      // ignore: invalid_use_of_internal_member
      final fresh = LocalVideoTrack(
        TrackSource.camera,
        home.mediaStream,
        home.mediaStreamTrack,
        home.currentOptions,
      );
      // ignore: invalid_use_of_internal_member
      fresh.markDetached();
      await room.localParticipant?.publishVideoTrack(
        fresh,
        publishOptions: VideoPublishOptions(
          videoEncoding: _room.videoQuality.lower.parameters.encoding,
          videoSimulcastLayers: _room.videoQuality.lower.simulcastLayers,
          videoCodec: UTDConstants.defaultVideoCodec,
          backupVideoCodec: const BackupVideoCodec(
            enabled: true,
            codec: UTDConstants.backupVideoCodec,
          ),
        ),
      );
      _crossVideo = fresh;
      utdLog(() => '[UTDPkController] cross-room camera re-wrapped after toggle');
    } catch (e) {
      // Left unhandled, the opponent's room keeps a frozen frame with nothing
      // anywhere saying so — which is precisely how this went unnoticed.
      utdIntegrationError('[UTDPkController] cross-room camera re-publish failed: $e');
    }
  }

  /// Swap the cross-room mic publication onto the home mic's CURRENT handle.
  /// No-op when there is no live cross publish.
  Future<void> _republishCrossAudio() async {
    final room = _crossRoom;
    final stale = _crossAudio;
    if (room == null) return;
    final mic = _homeMic;
    if (mic == null) return;
    // Already on the live handle (no restart happened) — nothing to do.
    if (stale != null && identical(stale.mediaStreamTrack, mic.mediaStreamTrack)) {
      return;
    }
    try {
      final sid = stale?.sid;
      if (sid != null) await room.localParticipant?.removePublishedTrack(sid);
      // ignore: invalid_use_of_internal_member
      final fresh = LocalAudioTrack(
        TrackSource.microphone,
        mic.mediaStream,
        mic.mediaStreamTrack,
        mic.currentOptions,
      );
      // ignore: invalid_use_of_internal_member
      fresh.markDetached();
      await room.localParticipant?.publishAudioTrack(fresh);
      _crossAudio = fresh;
      utdLog(() => '[UTDPkController] cross-room mic re-wrapped after unmute');
    } catch (e) {
      // The opponent goes on hearing silence if this fails, which is exactly the
      // symptom that took a two-device session to find — so it is release-visible.
      utdIntegrationError('[UTDPkController] cross-room mic re-publish failed: $e');
    }
  }

  /// Tear down the cross-room publish. Unpublishes the detached tracks (proper
  /// SFU removeTrack + renegotiate) then disconnects/disposes the second Room.
  /// The shared home camera/mic native handles are never stopped.
  Future<void> _stopDualPublish() async {
    final room = _crossRoom;
    final video = _crossVideo;
    final audio = _crossAudio;
    _crossRoom = null;
    _crossVideo = null;
    _crossAudio = null;
    _dualBattleId = null;
    _homeRoomSub?.dispose();
    _homeRoomSub = null;
    if (room == null) return;

    try {
      final lp = room.localParticipant;
      if (lp != null) {
        for (final track in [video, audio]) {
          final sid = track?.sid;
          if (sid != null) {
            await lp.removePublishedTrack(sid);
          }
        }
      }
    } catch (e) {
      utdLog(() => '[UTDPkController] cross-room unpublish failed (non-fatal): $e');
    }
    await _safeDisposeRoom(room);
    utdLog(() => '[UTDPkController] dual-publish stopped');
  }

  Future<void> _safeDisposeRoom(Room room) async {
    try {
      await room.disconnect();
    } catch (e) {
      utdLog(() => '[UTDPkController] cross-room disconnect failed (non-fatal): $e');
    }
    try {
      await room.dispose();
    } catch (e) {
      utdLog(() => '[UTDPkController] cross-room dispose failed (non-fatal): $e');
    }
  }

  LocalVideoTrack? get _homeCamera {
    final lp = _room.roomManager.localParticipant;
    final t = lp?.getTrackPublicationBySource(TrackSource.camera)?.track;
    return t is LocalVideoTrack ? t : null;
  }

  LocalAudioTrack? get _homeMic {
    final lp = _room.roomManager.localParticipant;
    final t = lp?.getTrackPublicationBySource(TrackSource.microphone)?.track;
    return t is LocalAudioTrack ? t : null;
  }

  void dispose() {
    if (_disposed) return;
    _disposed = true;
    _dataSub?.cancel();
    _dataSub = null;
    // Cancelled here as well as in _stopDualPublish: that one is fire-and-forget,
    // and a mic event delivered in the gap would touch disposed notifiers.
    _homeRoomSub?.dispose();
    _homeRoomSub = null;
    // Fire-and-forget: dispose is synchronous, but the shared-native guard makes
    // this safe even if it races the home camera teardown.
    unawaited(_stopDualPublish());
    battle.dispose();
    incomingInvite.dispose();
    matchState.dispose();
  }
}
