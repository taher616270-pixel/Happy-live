import 'dart:math';

class OutboxBackoff {
  const OutboxBackoff({
    this.base = const Duration(seconds: 2),
    this.cap = const Duration(minutes: 5),
  });

  final Duration base;

  final Duration cap;

  Duration nextDelay(int attempts, Random random) {
    final safeAttempts = attempts < 0 ? 0 : attempts;
    final shift = safeAttempts > 20 ? 20 : safeAttempts;
    final rawMs = base.inMilliseconds * (1 << shift);
    final cappedMs = rawMs > cap.inMilliseconds ? cap.inMilliseconds : rawMs;
    final jitteredMs =
        cappedMs <= 0 ? 0 : random.nextInt(cappedMs + 1);
    return Duration(milliseconds: jitteredMs);
  }

  int nextRetryAt(int attempts, int nowMs, Random random) =>
      nowMs + nextDelay(attempts, random).inMilliseconds;
}
