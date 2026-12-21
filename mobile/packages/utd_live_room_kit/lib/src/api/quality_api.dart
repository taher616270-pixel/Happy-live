import 'utd_api_client.dart';

/// REST API client for the UTD Stream Engine quality-report endpoint.
///
/// `POST /api/v1/quality` — one report per identity per 10 seconds (the
/// server returns `429` above that). Authenticated by the per-user bearer
/// plus `X-App-Id`, already attached by [UTDApiClient].
///
/// Sent as BACKGROUND: an expired token is not renewed on its behalf. A report
/// is worthless the moment it fails, and on a 15-second timer it was doing real
/// harm — 17,506 of production's 17,553 expiry refusals in three days came from
/// this one endpoint, each of them resetting the token refresher's backoff.
class UTDQualityApi {
  final UTDApiClient _client;

  UTDQualityApi(this._client);

  /// Sends one quality snapshot for [identity] in [roomName].
  ///
  /// [audioPacketLoss] is a fraction (0..1), [audioJitterMs]/[latencyMs] are
  /// milliseconds, [audioBitrate] is bits per second. Null fields are simply
  /// not stored. Lets errors propagate — the caller (the kit's periodic
  /// reporter) swallows them; a lost report is worthless to retry.
  /// [audioProfileIsMedia], [audioErlDb] and [audioErleDb] answer "is echo
  /// cancellation running on this handset, and how well" — see
  /// [UTDQualityReporter]. All three are optional; a null is stored as "not
  /// measured" and is never confused with a measured zero.
  Future<void> report({
    required String roomName,
    required String identity,
    int? audioBitrate,
    double? audioPacketLoss,
    double? audioJitterMs,
    double? latencyMs,
    bool? audioProfileIsMedia,
    double? audioErlDb,
    double? audioErleDb,
    double? audioLevel,
    double? audioMicRms,
    String? audioRoute,
    String? deviceModel,
    String? osName,
    String? osVersion,
    String? aecPath,
    int? videoBitrate,
    double? videoFps,
    double? videoPacketLoss,
    int? videoFrozenFrames,
    int? videoWidth,
    int? videoHeight,
    String? videoQualityLimit,
  }) async {
    await _client.post('/api/v1/quality', background: true, data: {
      'room_name': roomName,
      'identity': identity,
      // Which handset produced the numbers below. Null-safe on the engine: a
      // report without them is stored exactly as before.
      'device_model': deviceModel,
      'os_name': osName,
      'os_version': osVersion,
      'audio': {
        'bitrate': audioBitrate,
        'packet_loss': audioPacketLoss,
        'jitter_ms': audioJitterMs,
        'profile_is_media': audioProfileIsMedia,
        // 'software' (ours) | 'platform' (the device's). It sits with the echo
        // figures because it is what makes them readable: no figures on the
        // platform path is expected, and on ours it means nothing is running.
        'aec_path': aecPath,
        'erl_db': audioErlDb,
        'erle_db': audioErleDb,
        'level': audioLevel,
        // Mean microphone amplitude over the whole window, silences included —
        // the only echo/noise evidence that survives when the handset is on the
        // platform's voice processing and the canceller reports nothing.
        'mic_rms': audioMicRms,
        'route': audioRoute,
      },
      // Absent entirely when there is no video — an audio room, or a viewer
      // with nothing subscribed. An empty map of zeros would read as a
      // flawless stream, which is exactly how the blind spot survived.
      if (videoBitrate != null ||
          videoFps != null ||
          videoFrozenFrames != null ||
          videoWidth != null)
        'video': {
          'bitrate': videoBitrate,
          'fps': videoFps,
          'packet_loss': videoPacketLoss,
          'frozen_frames': videoFrozenFrames,
          'width': videoWidth,
          'height': videoHeight,
          'quality_limit': videoQualityLimit,
        },
      'latency_ms': latencyMs,
    });
  }
}
