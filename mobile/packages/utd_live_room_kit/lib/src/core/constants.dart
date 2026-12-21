/// UTD Audio Room Kit constants.
class UTDConstants {
  UTDConstants._();

  /// Message batch interval in milliseconds (60fps).
  static const int messageBatchIntervalMs = 16;

  /// Default room options.
  static const bool defaultAdaptiveStream = true;
  static const bool defaultDynacast = true;

  /// The video codec every camera track publishes with.
  ///
  /// H.264, not the engine's VP8 default. Almost no Android phone has a hardware VP8
  /// encoder — libwebrtc only enables one for Intel parts — so VP8 means libvpx doing
  /// the encode on the CPU, and the decode too on the receiving side. Every Android
  /// device made in the last decade has a hardware H.264 encoder AND decoder. On the
  /// phones our customers' users actually own this is the single largest battery and
  /// thermal difference in the pipeline, and it applies in BOTH directions: the host
  /// stops burning the CPU to send, and every viewer stops burning it to receive.
  ///
  /// Simulcast still works: the engine's Android factory wraps the hardware encoder in
  /// SimulcastVideoEncoderFactoryWrapper, which exists specifically to handle H.264 —
  /// SoftwareVideoEncoderFactory returns null for H.264, so it uses the hardware
  /// factory as both primary and fallback rather than silently producing nothing.
  ///
  /// TRADE-OFF: N simulcast layers open N hardware encoder instances, and weak phones
  /// cap how many can run at once (commonly 2-4). The ladder publishes at most three,
  /// and [UTDVideoQuality.low] publishes two.
  static const String defaultVideoCodec = 'h264';

  /// Fallback codec published alongside the primary when a subscriber cannot take
  /// H.264. VP8 is universally decodable in software, so it is the safety net — the
  /// engine only adds the extra encoding when a subscriber actually needs it.
  static const String backupVideoCodec = 'vp8';

  /// Connection retry settings.
  ///
  /// The delay between attempts is NOT a constant any more: every attempt
  /// builds a new session and consumes one of the user's twelve TURN
  /// allocations, so retries follow [UTDReconnectPolicy] — 1s, 2s, 4s ...
  /// capped at 30s with jitter. The former fixed 500ms let a retry loop burn
  /// the whole quota in six seconds and leave the user unable to connect.
  static const int maxConnectRetries = 2;

  /// Per-phase signal budget of the retries: the SDK default (10 s), spelled
  /// out. Slow networks keep exactly the budget they had before 3.11.0.
  static const Duration rtcSignalTimeout = Duration(seconds: 10);

  /// Per-phase signal budget of the FIRST dial only: a first dial that will
  /// fail (dropped SYN, stalled TLS) gave up after the full 10 s before the
  /// retry started. A healthy dial finishes each phase well under a second, so
  /// the first dial gives up at 4 s and the retry starts 6 s earlier. Only this
  /// number changes; the retries keep the SDK defaults. Not raced against a
  /// second dial: same identity, the engine evicts the older participant.
  static const Duration rtcFirstSignalTimeout = Duration(seconds: 4);

  /// Signal budget of connect attempt [attempt] (0-based).
  static Duration signalTimeoutFor(int attempt) =>
      attempt == 0 ? rtcFirstSignalTimeout : rtcSignalTimeout;

  /// Backoff schedule for re-establishing a session (see [UTDReconnectPolicy]).
  static const Duration reconnectInitialDelay = Duration(seconds: 1);
  static const Duration reconnectMaxDelay = Duration(seconds: 30);
  static const double reconnectJitterFraction = 0.2;

  /// How long a session that is resuming (returning from the background) is
  /// given to come back before the kit gives up and joins fresh.
  static const Duration sessionResumeTimeout = Duration(seconds: 8);

  /// Data channel reliability.
  static const bool reliableDataChannel = true;
}
