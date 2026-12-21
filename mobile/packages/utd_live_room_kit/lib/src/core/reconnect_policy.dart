import 'dart:math';

/// How long to wait before the next attempt at re-establishing a session.
///
/// Every attempt that builds a fresh RTC session asks the TURN server for a new
/// allocation, and the engine grants a user TWELVE of them. A kit that retried
/// on a fixed short delay burned through that quota in seconds and then sat
/// there being refused: a user was measured making 100 resume attempts in 45
/// seconds — well past the quota, so the last 88 could not have succeeded no
/// matter what the network was doing.
///
/// Doubling from one second with a 30-second ceiling turns those 45 seconds
/// into five attempts instead of a hundred, and keeps a session that is out for
/// minutes retrying twice a minute rather than twice a second.
///
/// [jitterFraction] spreads the attempts of many clients that were disconnected
/// by the SAME event (an SFU restart, a carrier hiccup): without it they all
/// come back on the same schedule and re-create the outage they are recovering
/// from. The jitter only ever shortens or lengthens within its fraction, and
/// the result is still clamped to [maxDelay].
class UTDReconnectPolicy {
  const UTDReconnectPolicy({
    this.initialDelay = const Duration(seconds: 1),
    this.maxDelay = const Duration(seconds: 30),
    this.jitterFraction = 0.2,
    Random? random,
  }) : _random = random;

  /// Delay after the first failure. Doubles from here.
  final Duration initialDelay;

  /// Hard ceiling — the delay never exceeds this, jitter included.
  final Duration maxDelay;

  /// Fraction of the delay used as +/- randomisation (0.2 = +/-20%).
  final double jitterFraction;

  final Random? _random;

  /// Delay to wait before attempt number [attempt] (0-based: `delayFor(0)` is
  /// the pause after the FIRST failure). Never negative, never above
  /// [maxDelay], and monotonic in [attempt] up to the ceiling.
  Duration delayFor(int attempt) {
    final base = _baseDelayMs(attempt);
    final jittered = _applyJitter(base);
    final capped = jittered.clamp(0, maxDelay.inMilliseconds);
    return Duration(milliseconds: capped.round());
  }

  /// The un-jittered schedule: initial, x2, x4, ... capped at [maxDelay].
  ///
  /// The shift is bounded before it is taken: `1 << 64` is 0 on a 64-bit int,
  /// which would turn a long outage's delay into zero — the exact failure this
  /// class exists to prevent.
  int _baseDelayMs(int attempt) {
    if (attempt <= 0) return min(initialDelay.inMilliseconds, maxDelay.inMilliseconds);
    if (attempt >= 32) return maxDelay.inMilliseconds;
    final doubled = initialDelay.inMilliseconds * (1 << attempt);
    return min(doubled, maxDelay.inMilliseconds);
  }

  double _applyJitter(int baseMs) {
    if (jitterFraction <= 0) return baseMs.toDouble();
    final random = _random ?? _sharedRandom;
    // [-1, 1) scaled by the fraction.
    final swing = (random.nextDouble() * 2 - 1) * jitterFraction;
    return baseMs * (1 + swing);
  }

  static final Random _sharedRandom = Random();
}

/// Paces repeated dials of the SAME room.
///
/// The kit's own connect loop is bounded, but nothing stopped an app from
/// calling it again the moment it failed — which is what production shows: 100
/// session attempts in 45 seconds from one user, against a TURN quota of twelve
/// allocations. Every one of those attempts builds a fresh PeerConnection and
/// asks for a fresh allocation, so the quota is gone in the first few seconds
/// and the rest are refused before they can succeed. The retry loop was the
/// outage.
///
/// So the schedule is enforced where the dialing happens rather than trusted to
/// the caller: consecutive dials of the same room wait 1s, 2s, 4s ... capped at
/// 30s. Dialing a DIFFERENT room is a new intent, not a retry — it starts from
/// zero, so a user switching rooms is never made to wait. A dial that connects
/// clears the schedule ([reset]).
///
/// A ceiling is the right answer to a network that is down. It is the WRONG
/// answer to an engine that has already given its final one: a suspended
/// project refuses every dial identically, so 30 seconds at the ceiling is 120
/// knocks an hour per device, forever — one suspended project was measured
/// producing 5,489 token requests. [halt] exists for that: it does not slow
/// dialing down, it stops it.
class UTDRedialPacer {
  UTDRedialPacer({this.policy = const UTDReconnectPolicy()});

  final UTDReconnectPolicy policy;

  String? _room;
  int _attempt = 0;
  DateTime? _nextDialAt;
  Object? _halt;

  /// How many consecutive failed dials of the current room have been paced.
  int get attempt => _attempt;

  /// The refusal that stopped dialing, or null while dialing is allowed.
  ///
  /// Callers check this BEFORE asking for a delay: there is no delay that makes
  /// a suspended project answer differently, so the dial must not happen at all.
  Object? get haltedBy => _halt;

  /// Whether dialing is refused outright.
  bool get isHalted => _halt != null;

  /// Refuses every further dial. [refusal] is the engine's own error object, so
  /// the caller can surface the reason instead of a generic failure.
  ///
  /// Not a longer backoff — a stop. Only [clearHalt] (the app deciding to try
  /// again, e.g. after the bill was paid) or [reset] (a dial that connected)
  /// starts it again.
  void halt(Object refusal) {
    _halt = refusal;
    _nextDialAt = null;
  }

  /// Allows dialing again after a [halt].
  void clearHalt() => _halt = null;

  /// The delay this dial of [roomKey] must wait before it may open a session.
  /// Zero for the first dial of a room (and for any room switch).
  ///
  /// This is a "not before" schedule, not a blind sleep: time the caller has
  /// ALREADY spent since the last dial counts toward the wait. A caller that
  /// backs off on its own (the controller's automatic re-establish) therefore
  /// waits the schedule once, not twice — while a caller that dials straight
  /// back still gets the full delay.
  ///
  /// [now] is injectable so the schedule can be asserted without sleeping.
  Duration nextDelay(String roomKey, {DateTime? now}) {
    final at = now ?? DateTime.now();
    if (roomKey != _room) {
      _room = roomKey;
      _attempt = 0;
      _nextDialAt = at;
      return Duration.zero;
    }
    final scheduled = policy.delayFor(_attempt++);
    final earliest = (_nextDialAt ?? at).add(scheduled);
    final remaining = earliest.difference(at);
    if (remaining.isNegative || remaining == Duration.zero) {
      _nextDialAt = at;
      return Duration.zero;
    }
    _nextDialAt = at.add(remaining);
    return remaining;
  }

  /// Clears the schedule after a dial that connected — including a [halt],
  /// since an engine that just let this client in is not refusing it.
  void reset() {
    _room = null;
    _attempt = 0;
    _nextDialAt = null;
    _halt = null;
  }
}
