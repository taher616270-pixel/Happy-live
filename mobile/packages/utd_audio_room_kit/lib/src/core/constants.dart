/// UTD Audio Room Kit constants.
class UTDConstants {
  UTDConstants._();

  /// Message batch interval in milliseconds (60fps).
  static const int messageBatchIntervalMs = 16;

  /// Default room options.
  static const bool defaultAdaptiveStream = true;
  static const bool defaultDynacast = true;

  /// Codec for the (normally unused) camera path — see the live room kit for why
  /// H.264 rather than the engine's software VP8 default. Present here so that if a
  /// host app does turn a camera on inside an audio room, it does not fall back to a
  /// software encoder on a phone that is already carrying the room.
  static const String defaultVideoCodec = 'h264';

  /// Connection retry settings.
  ///
  /// The delay between attempts is NOT a constant any more: every attempt
  /// builds a new session and consumes one of the user's twelve TURN
  /// allocations, so retries follow [UTDReconnectPolicy] — 1s, 2s, 4s ...
  /// capped at 30s with jitter. The former fixed 200ms burned the whole quota
  /// in under a second and left the user unable to connect at all.
  static const int maxConnectRetries = 2;

  /// Backoff schedule for re-establishing a session (see [UTDReconnectPolicy]).
  static const Duration reconnectInitialDelay = Duration(seconds: 1);
  static const Duration reconnectMaxDelay = Duration(seconds: 30);
  static const double reconnectJitterFraction = 0.2;

  /// How long a session that is resuming (returning from the background) is
  /// given to come back before the kit gives up and joins fresh. Long enough
  /// to cover an ICE restart on a slow network, short enough that a user is
  /// not staring at a dead room.
  static const Duration sessionResumeTimeout = Duration(seconds: 8);

  /// How long a seat mutation (take / move) waits for a session that is
  /// connecting or reconnecting before it gives up with the `connecting`
  /// seat error. Overridable per controller via
  /// `UTDSeatController.connectWait`.
  static const Duration seatConnectWait = Duration(seconds: 8);

  /// Waits between the repeats of a seat request (take / move / leave) that got
  /// no answer or a transient 5xx: two repeats, so three sends in all. Each send
  /// carries the same `Idempotency-Key`.
  static const List<Duration> seatRetryDelays = [
    Duration(milliseconds: 400),
    Duration(milliseconds: 1200),
  ];

  /// How long the FIRST send of a take / move / leave may take before it counts as "no answer". A repeat gets the
  /// same, cut to the budget left. With 14 s of budget, three sends that all time out end at about 11 s.
  static const Duration seatFirstSendTimeout = Duration(seconds: 5);

  /// No repeat is started once a seat request has been running this long.
  static const Duration seatRetryBudget = Duration(seconds: 14);

  /// After a successful take: how long to wait for the media server to confirm
  /// the local user may publish before asking the engine to write it again.
  static const Duration seatPublishGrace = Duration(seconds: 2);

  /// How long to wait for the permission after each re-assert request.
  static const Duration seatReassertWait = Duration(seconds: 2);

  /// Re-assert requests before the kit reports `permissions_pending`.
  static const int seatReassertMaxAttempts = 3;

  /// How long the kit keeps watching after reporting `permissions_pending`, so
  /// the error clears by itself if the permission arrives later.
  static const Duration seatPublishLateGrace = Duration(seconds: 30);

  /// Per-phase RTC signal timeout passed to the SDK. Shorter than the SDK's
  /// 10s default so a dead network fails fast INSIDE the SDK — with a precise
  /// reason and a clean internal teardown — instead of the outer
  /// [connectTimeout] aborting a still-live handshake mid-flight and leaving
  /// its teardown to the retry loop.
  static const Duration rtcSignalTimeout = Duration(seconds: 7);

  /// The same per-phase budget for the FIRST dial of a join only.
  ///
  /// The SDK applies it to each of the three connect phases (signal socket,
  /// join response, ICE connected). A first dial that is going to fail
  /// (a dropped SYN, a stalled TLS handshake, an edge that does not answer)
  /// used to sit out the full [rtcSignalTimeout] before the retry even started,
  /// so one lost packet cost the user ~7 s on top of the retry's own time. A
  /// healthy dial finishes each phase in well under a second on a warm edge, so
  /// the first attempt gives up at 4 s and the retry (which keeps the full
  /// budget, for the slow-but-alive networks) starts 3 s earlier.
  ///
  /// Not raced against a second dial: both dials would carry the same identity,
  /// and the engine closes the older participant of an identity when a newer one
  /// joins, so a late winner could evict the dial that had already won.
  static const Duration rtcFirstSignalTimeout = Duration(seconds: 4);

  /// Signal budget of connect attempt [attempt] (0-based).
  static Duration signalTimeoutFor(int attempt) =>
      attempt == 0 ? rtcFirstSignalTimeout : rtcSignalTimeout;

  /// Timeouts that bound blocking WebRTC/SDK operations so a flaky network can
  /// never hang the engine indefinitely (the root cause of the
  /// createTransceiverRTCRtpSender / sendSyncState / waitFor / publishData
  /// timeout crashes). A fired timeout surfaces as a normal exception that the
  /// caller's catch/retry handles, instead of an internal SDK deadlock.
  ///
  /// [connectTimeout] is a DEADLOCK BACKSTOP, not the failure pacer — the
  /// per-phase SDK timeouts ([rtcSignalTimeout] for signal, 10s media ops)
  /// fail fast in practice. It must exceed the worst-case sum of the SDK's
  /// internal phases (signal + join + peer-connection ≈ up to ~21s), or a
  /// slow-but-progressing join gets aborted mid-ICE at 15s and restarted from
  /// zero — turning one slow join into a guaranteed multi-attempt stall.
  static const Duration connectTimeout = Duration(seconds: 25);
  static const Duration mediaOpTimeout = Duration(seconds: 10);
  static const Duration publishDataTimeout = Duration(seconds: 8);

  /// Data channel reliability.
  static const bool reliableDataChannel = true;
}
