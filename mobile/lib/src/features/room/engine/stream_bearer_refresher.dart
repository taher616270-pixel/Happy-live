import 'package:general/src/features/room/room_state_manager.dart';
import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';

/// Keeps the UTD-Stream per-user bearer alive for as long as the room session
/// lasts.
///
/// The engine mints `user_token` with a 60-minute TTL (measured 2026-09-06:
/// `exp - iat == 3600` on every mint) and the room kits adopt it exactly once,
/// on the join path, with no renewal anywhere. From minute 61 every in-room
/// engine call made by that session — seat take/move/kick, mic mute, ban,
/// role change and the periodic quality report — goes out with a dead bearer
/// and comes back `401 {"message":"Invalid or expired user token"}`. None of it
/// is loud: the kit's helpers return `false` and the quality reporter drops the
/// sample, so a long room simply stops being moderatable.
///
/// Re-minting is side-effect free — all three verified against the production
/// engine on 2026-09-06:
///   * the previously issued bearer keeps working (no session takeover),
///   * the RTC connection is never touched (only the REST bearer is replaced),
///   * a mint that carries no host seat parameters does not rewrite the room's
///     layout (`seat_count`/`seat_mode`/`mode_id` survived unchanged).
///
/// One session at a time, matching [RoomStateManager]: [start] supersedes any
/// previous loop. The loop outlives the room WIDGET on purpose — minimize/PiP
/// disposes the screen while the controller stays connected.
class StreamBearerRefresher {
  StreamBearerRefresher({
    this.lead = const Duration(minutes: 5),
    this.retryDelay = const Duration(minutes: 1),
    this.minDelay = const Duration(seconds: 30),
    this.fallbackTtl = const Duration(minutes: 55),
  });

  static final StreamBearerRefresher instance = StreamBearerRefresher();

  /// How long before `exp` the renewal fires, so a slow or failing refresh
  /// still has room for several retries while the current bearer is alive.
  final Duration lead;

  /// Spacing between retries after a failed re-mint (backend down, circuit
  /// breaker open, offline). Deliberately flat: the window is 5 minutes wide.
  final Duration retryDelay;

  /// Floor for the next tick, so a token that is already near expiry cannot
  /// schedule a zero/negative timer and spin.
  final Duration minDelay;

  /// Used when the token carries no readable `exp` (legacy/opaque engines).
  final Duration fallbackTtl;

  Timer? _timer;

  /// Bumped by [start] and [stop] so a refresh already in flight cannot adopt
  /// a token into a session that has since ended or been replaced.
  int _generation = 0;

  /// True while a refresh loop is armed. Test/diagnostic use.
  @visibleForTesting
  bool get isRunning => _timer != null;

  /// Arms the loop for the session whose first token is [userToken].
  ///
  /// [fetch] re-mints through OUR backend (`POST /api/stream/token`), [adopt]
  /// hands the raw payload to the live kit controller
  /// (`adoptTokenResponse`) and [isAlive] reports whether that session is still
  /// the current one — the loop stops itself the moment it is not.
  void start({
    required String userToken,
    required Future<Map<String, dynamic>?> Function() fetch,
    required void Function(Map<String, dynamic> data) adopt,
    required bool Function() isAlive,
  }) {
    stop();
    _arm(_generation, delayFor(userToken), fetch, adopt, isAlive);
  }

  void stop() {
    _generation++;
    _timer?.cancel();
    _timer = null;
  }

  void _arm(
    int generation,
    Duration delay,
    Future<Map<String, dynamic>?> Function() fetch,
    void Function(Map<String, dynamic> data) adopt,
    bool Function() isAlive,
  ) {
    _timer?.cancel();
    _timer = Timer(delay, () async {
      if (generation != _generation) return;
      if (!isAlive()) {
        stop();
        return;
      }
      Map<String, dynamic>? data;
      try {
        data = await fetch();
      } catch (_) {
        data = null;
      }
      if (generation != _generation) return;
      if (!isAlive()) {
        stop();
        return;
      }
      final fresh = (data?['user_token'] ?? '') as Object;
      if (data == null || fresh is! String || fresh.isEmpty) {
        _arm(generation, retryDelay, fetch, adopt, isAlive);
        return;
      }
      adopt(data);
      _arm(generation, delayFor(fresh), fetch, adopt, isAlive);
    });
  }

  /// How long to wait before renewing a token that expires at its own `exp`.
  @visibleForTesting
  Duration delayFor(String userToken) {
    final expiry = expiryOf(userToken);
    if (expiry == null) return fallbackTtl;
    final remaining = expiry.difference(DateTime.now().toUtc()) - lead;
    return remaining < minDelay ? minDelay : remaining;
  }

  /// Reads `exp` out of the engine's user token.
  ///
  /// That token is `payload.signature` — TWO segments, not a three-segment JWT
  /// — so the payload is at index 0, not 1. Every segment is tried rather than
  /// hard-coding either shape, and anything unreadable returns null (the caller
  /// then falls back to [fallbackTtl]) instead of throwing on the join path.
  @visibleForTesting
  static DateTime? expiryOf(String token) {
    for (final segment in token.split('.')) {
      if (segment.isEmpty) continue;
      try {
        final padded =
            segment + '=' * ((4 - segment.length % 4) % 4);
        final decoded = json.decode(utf8.decode(base64Url.decode(padded)));
        if (decoded is Map && decoded['exp'] is int) {
          return DateTime.fromMillisecondsSinceEpoch(
            (decoded['exp'] as int) * 1000,
            isUtc: true,
          );
        }
      } catch (_) {
        // Not the payload segment (or not base64/JSON at all) — try the next.
      }
    }
    return null;
  }
}
