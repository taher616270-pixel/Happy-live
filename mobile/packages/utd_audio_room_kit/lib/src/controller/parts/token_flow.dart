part of '../utd_room_controller.dart';

/// Token requests, adoption, renewal and the terminal-refusal stop, split out of [UTDRoomController] (same class, same API).
mixin _UTDTokenFlow on _UTDSurface {
  /// Asks your [tokenProvider] for the token of a room, with what the kit needs (the user, the role and the seats it wants), and
  /// applies the answer (the per-user bearer on every in-room client, the renewal schedule, the RTC edge for the next join's prewarm).
  /// This is NOT a mint: the kit holds no key; your server mints. The arguments are kept, so a renewal or a redial asks the provider
  /// again with the same ones.
  Future<UTDTokenResponse> requestToken({
    required String identity,
    required String roomName,
    required String roomOwnerId,
    String type = 'audio_room',
    String? name,
    String role = 'audience',
    int? seatCount,
    String? seatMode,
    int? hostSeat,
    String? modeId,
    String? deviceModel,
    String? os,
    String? osVersion,
    String? appVersion,
    String? deviceId,
    String? imageUrl,
    Map<String, dynamic>? metadata,
    Map<String, String>? attributes,
    bool rejoin = false,
  }) async {
    final minted = await _tokenSource.request(
      UTDTokenRequest(
        identity: identity,
        roomName: roomName,
        roomOwnerId: roomOwnerId,
        type: type,
        name: name,
        role: role,
        seatCount: seatCount,
        seatMode: seatMode,
        hostSeat: hostSeat,
        modeId: modeId,
        deviceId: deviceId,
        imageUrl: imageUrl,
        metadata: metadata,
        attributes: attributes,
        rejoin: rejoin,
      ),
      deviceModel: deviceModel,
      os: os,
      osVersion: osVersion,
      appVersion: appVersion,
    );
    _syncRejoinProvider();
    return minted;
  }

  late final UTDTokenSource _tokenSource = UTDTokenSource(
    provider: () => tokenProvider,
    adopt: adoptTokenResponse,
    noteRefusal: _noteTerminalRefusal,
  );

  /// Adopts a token response that came from your server.
  ///
  /// Applies everything [requestToken] applies as side effects: the per-user
  /// bearer on all in-room API clients (seat/speaker/ban/role/comment calls
  /// authenticate as the verified user) and the RTC edge URL for next-join
  /// prewarm. Call after [initApi] and before [connect]; idempotent, so
  /// re-adopting the same response is harmless. Responses whose `user_token`
  /// is empty (legacy engines) leave the current bearer untouched.
  void adoptTokenResponse(UTDTokenResponse res) {
    _apis.applyUserToken(res.userToken);
    noteTokenChatMuted(res.chatMuted, res.roomName);
    _armLeave();
    // Renew before the engine starts refusing, not after: at 80% of the
    // token's life. Engines that send no lifetime schedule nothing, and the
    // expiry-refusal path still covers them.
    _tokenRefresher?.scheduleProactiveRefresh(res.userTokenExpiresIn);
    // Remember the RTC edge URL (stable per project+region) so the NEXT join
    // can pre-warm DNS/TLS to it in parallel with its token request.
    if (res.url.isNotEmpty) UTDConnectionPrewarm.rememberRtcUrl(res.url);
    // The audio engine is built once, at the first dial: the settings the engine chose for this handset (the noise suppression) must
    // reach it before. Later mints change nothing (the engine exists), and an app that set its own trial for the same key keeps it.
    sdk.UTDAudioMode.applyServerDisabledTrials(res.audioProfile); // the server's kill switches of EVERY answer: into the trials, and kept for the next engine build
    sdk.UTDAudioMode.applyDeviceProfile(sdk.UTDDeviceAudioProfile.tryParse(res.audioProfile));
  }

  /// Produces a fresh bearer for a call the engine refused as expired.
  /// Returns null when no token was asked for yet (nothing to replay) — the refusal then surfaces as it did before.
  Future<String?> _renewUserToken() async {
    final response = await _tokenRefresher?.refreshNow();
    final token = response?.userToken;
    return (token == null || token.isEmpty) ? null : token;
  }

  /// Whether a failed renewal is worth another attempt.
  ///
  /// A ban and a project without the service are the engine's final answer —
  /// waiting changes nothing, and re-asking is a request per user per backoff
  /// tick for a refusal we already have. A [StateError] is the kit saying it has
  /// no mint source at all. Everything else (timeout, 5xx, and 429 especially —
  /// backing off IS the answer to a rate limit) gets the backoff chain.
  bool _isRenewalWorthRetrying(Object error) {
    _noteTerminalRefusal(error);
    return !utdIsTerminalRefusal(error);
  }

  /// A refusal the engine called FINAL stops every loop this kit owns.
  ///
  /// A suspended project answers every token request with the same refusal, so
  /// the redial schedule — 30 seconds at its ceiling — became 120 knocks an
  /// hour per device for an answer already in hand: one suspended project was
  /// measured producing 5,489 of them. The dialer is stopped at the room
  /// manager, so an app that calls `connect()` in its own loop is stopped too.
  ///
  /// A [StateError] is NOT one of these: it means the kit has no way to mint a
  /// token right now, which the app can still fix by handing one over.
  void _noteTerminalRefusal(Object error) {
    if (_disposed) return;
    if (error is! UTDEngineRefusal || !error.isTerminal) return;
    _roomManager.stopRecovery();
    roomManager.stopDialing(error);
    utdLog(() => '[UTDRoomController] the engine gave a final answer '
        '(code: ${error.code ?? 'none'}) - no more dialing until the app '
        'starts a new join: ${error.message}');
    if (_dialingStopNotified) return;
    _dialingStopNotified = true;
    onDialingStopped?.call(error);
  }

  bool _dialingStopNotified = false;

  /// Called ONCE when the engine gives a refusal that no retry can change: a
  /// suspended project or client, a ban, or a product type the project never
  /// enabled. The kit has already stopped dialing when this fires.
  ///
  /// Without it the app is left with a spinner over a room that is never
  /// coming, which is what kept host apps re-asking — 5,489 token requests
  /// from one suspended project.
  ///
  /// Read [UTDEngineRefusal.isSuspension] before showing anything: a
  /// suspension is about the CUSTOMER'S account, and the refusal's own message
  /// is written for the developer ("settle the invoice and service resumes").
  /// Showing it to an end user turns a billing state into what looks like a
  /// personal ban.
  void Function(UTDEngineRefusal refusal)? onDialingStopped;

  /// Test seam: stores the arguments a later renewal or redial replays, as a first [requestToken] would.
  @visibleForTesting
  void debugSeedTokenRequest(UTDTokenRequest request) {
    _tokenSource.last = request;
    _syncRejoinProvider();
  }

  /// Replays the stored arguments through the PUBLIC [requestToken], so an app or test subclass that overrides it
  /// stays the one that mints (a renewal and a redial used to bypass it).
  Future<UTDTokenResponse> _mintFreshToken({bool rejoin = false}) => _tokenSource.mintFresh(
        rejoin: rejoin,
        replay: (l) => requestToken(
          identity: l.identity,
          roomName: l.roomName,
          roomOwnerId: l.roomOwnerId,
          type: l.type,
          name: l.name,
          role: l.role,
          seatCount: l.seatCount,
          seatMode: l.seatMode,
          hostSeat: l.hostSeat,
          modeId: l.modeId,
          deviceId: l.deviceId,
          imageUrl: l.imageUrl,
          metadata: l.metadata,
          attributes: l.attributes,
          rejoin: l.rejoin,
        ),
      );
}
