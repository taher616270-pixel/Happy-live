part of '../utd_room_controller.dart';

/// API client setup and the connection warm-up of [UTDRoomController].
mixin _UTDApiSetup on _UTDSurface {
  /// Initializes the UTD Stream Engine API clients for the in-room operations (seats, speakers, bans, roles).
  ///
  /// Must be called before [connect]. [baseUrl] is the in-room engine host, e.g. "https://engine.udt-stream.com". Tokens do not come from
  /// the engine's hosts: they come from your server through [tokenProvider], and there is no app key.
  void initApi({
    String baseUrl = UTDApiClient.defaultBaseUrl,
    String? appId,
  }) {
    final engine = UTDApiClient.resolveBaseUrl(baseUrl);
    _apis.init(baseUrl: engine, appId: appId);
    _quality.api = _apis.qualityApi;
    // Recover from an expired user token on the in-room client: renew once,
    // replay the refused call. Installed on the in-room client ONLY — the token
    // client is where a renewal is minted, and letting a mint retry itself
    // would be a loop rather than a recovery.
    _tokenRefresher ??= UTDTokenRefresher(
      mint: _mintFreshToken,
      onToken: adoptTokenResponse,
      isRetryable: _isRenewalWorthRetrying,
    );
    _apis.apiClient!.setTokenExpiryHandler(_renewUserToken);
    // Re-apply the per-user bearer to the freshly built clients so no-backend credentials survive
    // a re-init (restore-from-minimize calls initApi() again without re-minting a token).
    if (_apis.lastUserToken != null) _apis.applyUserToken(_apis.lastUserToken!);
    // Fire-and-forget warm-up for the join that typically follows initApi
    // immediately: heat the device-id/device-info caches so the token POST
    // doesn't pay them serially. The token host is deliberately NOT prewarmed
    // here — a HEAD started in the same frame as the token POST steals the
    // pool's single warm socket from it; ahead-of-time prewarm is [warmUp].
    // Skipped when already connected (restore-from-minimize re-inits without a
    // new join).
    if (!isConnected) {
      unawaited(UTDDeviceId.resolve());
      unawaited(UTDDeviceInfoCollector.collect());
    }
    utdLog(() => 
      '[UTDRoomController] API initialized — engine: ${engine == UTDApiClient.defaultBaseUrl ? 'default' : 'custom'}, '
      '${appId != null ? ', appId: $appId' : ''}',
    );
  }
}
