part of '../utd_room_controller.dart';

/// Join (prepare, prime, connect) and leave orchestration of [UTDRoomController].
mixin _UTDJoinLeave on _UTDSurface {
  /// Who holds each of [roles] (host, admin), from the engine's by-role lists (a participant's metadata is not believed). Null when the engine
  /// could not be asked (no role is believed then).
  Future<Map<String, String>?> _fetchListedRoles(Set<String> roles) async {
    final out = <String, String>{};
    for (final role in roles) {
      for (var page = 1; page <= 3; page++) {
        final r = await _host.listByRole(role, page: page, perPage: 100);
        if (r == null) return null;
        for (final u in r.data) {
          if (u.identity.isNotEmpty) out[u.identity] = role;
        }
        if (page >= r.totalPages) break;
      }
    }
    return out;
  }

  /// Pre-connect seat priming: point the seat controller at [roomName] and
  /// seed the grid BEFORE the RTC connect so the room body can render real
  /// occupants while the WSS/ICE establishment is still in flight. When the
  /// token response embedded a [snapshot] it is applied with zero extra round
  /// trips; otherwise a GET /seats fires in parallel with the dial. Safe to
  /// call only after a successful token response (the ban check lives on the
  /// token POST). The metadata read at connect and the `_seat_update` stream
  /// remain authoritative — stale results are generation-guarded inside the
  /// seat controller.
  void primeSeats({
    required String roomName,
    required int seatCount,
    Map<String, dynamic>? snapshot,
  }) {
    final api = _apis.seatApi;
    if (api == null) return;
    seatController.setSeatApi(api, roomName);
    // The sync listener must exist BEFORE the snapshot apply sets modeId, so
    // the pre-connect body renders the right layout (and the dedup-swallowed
    // write bug can't occur — see _ensureModeIdSync).
    _ensureModeIdSync();
    unawaited(
      seatController.prepareSeats(seatCount: seatCount, snapshot: snapshot),
    );
  }

  /// Teardown of a PREVIOUS controller's room, started early (see
  /// [prepareConnect]) so it overlaps the token round trip instead of
  /// serializing ahead of the RTC dial on a room switch.
  late final sdk.UTDJoinFlow _join = sdk.UTDJoinFlow(
    room: _roomManager.session,
    resumeTimeout: UTDConstants.sessionResumeTimeout,
    isDisposed: () => _disposed,
  );

  /// Starts tearing down any previous room controller NOW so the teardown runs
  /// concurrently with the caller's token fetch; [connect] awaits it before
  /// dialing. Idempotent and cheap when there is nothing to clean up. Note the
  /// (deliberate) semantic on a room switch: the old room starts closing as
  /// soon as the new join begins, even if that join later fails — entering a
  /// new room is an explicit choice to leave the old one.
  void prepareConnect() {
    // A join starts here (the token round trip follows). A leave() between
    // now and connect() cancels it — see [connect].
    _join.prepare(cleanupPrevious: _cleanupPreviousRoom);
    // Install the media-mode audio overrides NOW, in parallel with the token
    // fetch, instead of only inside _roomManager.connect() (which runs after
    // the token POST, serially ahead of the RTC dial). enableMediaMode() kicks
    // off an async native audio-session round trip (iOS setSpeakerphoneOn →
    // configureNativeAudio activating the AVAudioSession; Android media config):
    // doing it here lets that native latency overlap the token round trip and
    // leaves the session already warm when the first remote track subscribes —
    // so a joiner hears the room sooner. Idempotent: room_manager.connect()
    // still calls it (the invariant "media mode is installed before connect"
    // holds even when prepareConnect() was not called), and a second call is a
    // cheap no-op reassignment of the same overrides.
    UTDAudioMode.enableMediaMode();
  }

  Future<void> connect({
    required String url,
    required String token,
    int seatCount = 9,
    bool enableMicOnJoin = false,
    bool useSpeaker = true,
    Map<String, String> userAttributes = const {},
    String? roomName,
  }) async {
    // The order of the join (a leave during the token mint, resuming the room we are already in, the bounded teardowns, the dial and a
    // leave during it) is the SDK's [sdk.UTDJoinFlow]; what a join resets and wires in this UI follows.
    final outcome = await _join.join(
      url: url,
      token: token,
      roomName: roomName,
      currentRoomName: _joinedRoomName ?? _roomManager.currentRoomName,
      dial: () => _joinDial(url, token, roomName),
      onJoining: () {
        // An app-initiated join re-arms recovery for the new session. A dial that comes FROM recovery must not clear a stop that
        // arrived while it ran. Once per SESSION: a redial after a drop is the same session.
        if (!_roomManager.isRejoining) _attrsRefusalReported = false;
        _lastJoin = _UTDJoinRequest(
          roomName: roomName,
          seatCount: seatCount,
          enableMicOnJoin: enableMicOnJoin,
          useSpeaker: useSpeaker,
          userAttributes: userAttributes,
        );
        // Disarm the previous session's reconnection force-exit while THIS connect owns the failure handling (the per-attempt
        // timeout can outlast the handler's threshold). initSeats re-arms a fresh handler after connect succeeds.
        seatController.suspendReconnectionHandling();
      },
      cleanupPrevious: _cleanupPreviousRoom,
      // Drain any in-flight mic publish BEFORE the old session is closed (mirrors leave()): a publish caught mid-flight hits
      // addTransceiver with a disposed track.
      beforeSelfDisconnect: mediaController.cancelPendingPublish,
      beforeDial: () => _beforeDial(roomName),
    );
    if (outcome != sdk.UTDJoinOutcome.joined) return;
    _joinedRoomName = roomName;
    UTDRoomController._activeController = this as UTDRoomController;
    _wiring.listenActiveSpeakers();
    _wiring.bindSignals();

    // Configure seat API with room name if available
    if (_apis.seatApi != null && roomName != null) {
      seatController.setSeatApi(_apis.seatApi!, roomName);
    } else if (_apis.seatApi != null && _roomManager.room?.name != null) {
      seatController.setSeatApi(_apis.seatApi!, _roomManager.room!.name!);
    }

    // Sync currentMode whenever seatController.modeId changes. Must be wired
    // BEFORE initSeats (which reads room metadata synchronously and may set
    // modeId.value immediately) and must run an initial sync, because a
    // pre-connect snapshot (primeSeats) may have set modeId already.
    _ensureModeIdSync();

    seatController.initSeats(seatCount);

    // Wire the invitation handler so _speaker_invitation events
    // trigger the full accept/decline + takeSeat + mic flow
    seatController.setInvitationHandler(
      (data) => handleIncomingInvitation(data),
    );

    chatController.startListening();
    // Listen for RTC mute/unmute events so the controls-bar mic icon
    // reflects host/admin server-side mutes, not just local toggles.
    mediaController.startListening();

    // Unawaited for EVERY join: awaiting it only delayed the caller's UI (for hosts, behind mic capture and the OS
    // permission dialog). See [utdJoinAudioSetup].
    unawaited(utdJoinAudioSetup(
      media: mediaController,
      seats: seatController,
      roomManager: _roomManager,
      useSpeaker: useSpeaker,
      enableMicOnJoin: enableMicOnJoin,
      userAttributes: userAttributes,
      onAttributeWriteFailure: _noteAttributeWriteFailure,
    ));

    _roster.seeder.fetch = _fetchListedRoles;
    _roster.listen();
    // Mic state is event-driven now: the media controller already receives every
    // TrackMuted/TrackUnmuted, so the index rides those instead of a sweep.
    mediaController.onParticipantMicChanged = _mic.onTrackMuteChanged;

    // Seat enrichment resolves occupants through the index instead of scanning
    // the whole remote list once per occupied seat.
    seatController.participantResolver = (identity) {
      final f = _roster.registry.byIdentity(identity);
      if (f == null) return null;
      return (name: f.name, attributes: f.attributes);
    };

    // The rendered mute set is scoped to the CURRENT seat occupants, so a seat
    // change alters which identities it covers — and taking a seat fires no mic
    // event of its own. Without this a new occupant's mic icon stayed wrong
    // until the next recovery tick; the old 300ms sweep hid that by recomputing
    // everything constantly. Re-registered per connect, torn down with the poll.
    _mic.listenToSeats();

    _roster.seed();
    utdLog(() => '👤 [VISITORS] initial participants: ${_roster.registry.length}');
    _roster.emit();

    _quality.restart(roomName);

    // Start polling mic mute state from RTC participants
    _mic.start();

    // Observe app lifecycle so an app kill (detached) frees the seat + disconnects.
    // Owned by the controller (not the room widget) so it keeps working while the
    // room is minimized — the widget is disposed in that state, the controller isn't.
    _registerLifecycleWatcher();
  }

  /// What a new session resets before it dials: the subscriptions and listeners of the last one, the per-session chat state.
  void _beforeDial(String? roomName) {
    // Re-entrancy guard: if connect() is called again on this same instance
    // without an intervening leave(), cancel the previous participant
    // subscriptions and remove the modeId listener first, otherwise they leak
    // and every participant/currentMode event fires twice.
    _roster.cancelSubscriptions();
    _wiring.cancelActiveSpeakers();
    _wiring.resetActiveSpeakers();
    if (_modeIdSyncListener != null) {
      seatController.modeId.removeListener(_modeIdSyncListener!);
      _modeIdSyncListener = null;
    }

    _banHandled = false;
    _roster.registry.clear();
    // Reset comment-lock state for the new session; the room metadata read in
    // initSeats below restores the authoritative value for this room.
    commentsLocked.value = false;
    _chatBans.apply(null);
    chatBanned.value = false;
    resetChatMute(roomName ?? _roomManager.room?.name);
    // The rate guard is per-session too: a new room must not inherit a gap or a
    // suppression count from the last one.
    _host.ops.resetCommentLockGuard();

    _applyRoomScopedReset(roomName ?? _roomManager.room?.name);
  }

  Future<void> _joinDial(String url, String token, String? roomName) =>
      _roomManager.connect(url, token, roomName: roomName);
  Future<void> _cleanupPreviousRoom() async {
    final previous = UTDRoomController._activeController;
    if (previous == null || previous == this) return;
    // The switch is committed (see [prepareConnect]): release the slot
    // synchronously, BEFORE any await, so a newer controller registering
    // itself mid-teardown can't be clobbered when this resumes.
    UTDRoomController._activeController = null;

    utdLog(() => 
      '[UTDRoomController] Cleaning up previous room before connecting',
    );
    try {
      if (previous.minimize.isMinimizing) {
        previous.minimize.dismiss();
      }
      await previous.pip.disarm();
      if (previous.isConnected) {
        await previous.leave();
      }
    } catch (e) {
      utdLog(() => '[UTDRoomController] Previous room cleanup error: $e');
    }
  }

  Future<void> leave() async {
    _join.noteLeave();
    unawaited(_mutedMic.closeCapture());
    unawaited(music.reset());
    _roomManager.cancelDial();
    // The app is ending this session on purpose: recovery stops here, and an
    // attempt already waiting on its backoff drops out at its next check.
    _roomManager.stopRecovery();
    // The user left: no token is renewed for him (the refresher stays; the next token arms it again).
    _tokenRefresher?.cancelSchedule();
    _clearLeave();
    if (UTDRoomController._activeController == this) UTDRoomController._activeController = null;
    _unregisterLifecycleWatcher();
    // Reset the background-video gate so a reused controller (room switch on
    // one instance) never starts the next session with video disabled.
    _videoPausedForBackground = false;
    // Authoritative teardown: make sure the minimize overlay state machine is
    // reset to idle. Some app exit paths (e.g. exitRoom while minimized) call
    // leave() without first going through minimize.close()/dismiss(), which
    // would otherwise leave the singleton machine stuck in `minimizing` and
    // every app-wide isMinimizing guard believing a room is still open.
    if (minimize.isMinimizing) minimize.dismiss();
    // Stop OS PiP auto-enter — once out of the room, backgrounding must not
    // trigger a system PiP window (enforces the "in-room only" requirement).
    await pip.disarm();
    _roster.registry.clear();
    _roster.cancelSubscriptions();
    _quality.stop();
    _mic.stop();
    _mic.detachSeats();
    _wiring.cancelActiveSpeakers();
    _wiring.resetActiveSpeakers();
    seatController.stopListening();
    chatController.stopListening();
    mediaController.stopListening();
    // Drain any in-flight mic publish BEFORE disconnecting: room.disconnect()
    // disposes the local tracks, and a publish caught mid-flight then hits the
    // SDK's addTransceiver with a disposed (null) track — the top live fatal.
    await mediaController.cancelPendingPublish();
    await _roomManager.disconnect();
    await mediaController.resetVoiceMode();
    mediaController.resetAudioOutput();
    // The local microphone went with the session. The mute listener was detached above, so nothing would clear this flag, and a
    // controller that joins again would start with a microphone it does not have.
    if (!_disposed) mediaController.isMicEnabled.value = false;
  }

  /// Best-effort free of the local user's seat via the UTD Stream API. Fire-and-
  /// forget with a short timeout so it never blocks teardown; on a true outage the
  /// POST fails fast and the server (participant_left webhook + seat reconciler)
  /// frees the seat authoritatively. No-op when we don't currently hold a seat.
  void _leaveSeatBestEffort() {
    final id = localIdentity;
    if (id == null) return;
    if (seatController.getSeatIndexByUserId(id) < 0) return;
    unawaited(
      seatController
          .leaveSeat(id)
          .timeout(const Duration(seconds: 2), onTimeout: () => false)
          .catchError((_) => false),
    );
  }
}
