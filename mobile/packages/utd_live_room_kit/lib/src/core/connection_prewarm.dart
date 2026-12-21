import 'dart:async';
import 'package:flutter/widgets.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../api/utd_api_client.dart';

/// Best-effort connection pre-warming for the two hosts on the join critical
/// path: the token host (HTTP POST) and the RTC edge (WSS dial). Every method
/// swallows all errors — pre-warming may never break or delay a join, only
/// overlap handshakes that would otherwise run serially:
///
/// - token host: the join's first request used to pay DNS+TCP+TLS inline;
///   pre-opening the pooled connection (same shared [HttpClient] the API
///   clients ride) moves that off the critical path.
/// - RTC edge: the WSS dial starts only AFTER the token response, so its
///   DNS+TLS handshake serialized behind the token round trip. The edge URL is
///   stable per project+region, so the URL remembered from the LAST join lets
///   the NEXT join warm it in parallel with its token request (the same trick
///   as the RTC SDK's own prepareConnection: an HTTP HEAD seeds the OS DNS
///   cache and the process TLS session cache, letting the real dial resume
///   instead of running a full handshake).
class UTDConnectionPrewarm {
  UTDConnectionPrewarm._();

  // ---- room list warming -------------------------------------------------

  /// How long the warm-up outlives the last [warmForRoomList] call.
  static const Duration roomListWarmFor = Duration(seconds: 45);

  /// How often the warm-up is renewed while it is active (> [freshFor], so a
  /// tick really refreshes the socket instead of being deduplicated).
  static const Duration roomListRefreshEvery = Duration(seconds: 12);

  static Timer? _refreshTimer;
  static Timer? _expireTimer;
  static final _LifecycleStop _lifecycle = _LifecycleStop();

  /// True while the room-list warm-up is running.
  static bool get isWarmingForRoomList => _refreshTimer != null;

  /// Call when the room list appears (and again on refresh / scroll, it only
  /// extends the window). Warms the token host and the RTC edge right away,
  /// keeps them warm while the list stays up, and lets go by itself after
  /// [roomListWarmFor] without another call, when [stopWarming] runs, or when
  /// the app moves to the background.
  ///
  /// It only sends unauthenticated HEAD requests (`/health`, the edge host): no
  /// token is minted, no room is joined, no participant exists, no audio. The
  /// RTC engine opens its own WebSocket and builds its own peer connection from
  /// the join response, so the signal socket and ICE cannot be opened ahead of
  /// the tap. What this removes is the DNS + TCP + TLS of both hosts (the TLS
  /// session is cached for the real dial to resume).
  static Future<void> warmForRoomList({
    String? rtcUrl,
  }) async {
    try {
      if (rtcUrl != null) seedRtcUrl(rtcUrl);
      if (_refreshTimer == null) {
        // The lifecycle hook first and on its own: before the Flutter binding
        // exists (a call from main() ahead of runApp) it cannot attach, and
        // that must neither throw nor stop the warm-up. The window below still
        // ends it by itself.
        _lifecycle.attach();
        _refreshTimer =
            Timer.periodic(roomListRefreshEvery, (_) => _warmBoth());
      }
      _expireTimer?.cancel();
      _expireTimer = Timer(roomListWarmFor, stopWarming);
      await _warmBoth();
    } catch (_) {
      // Warming is best-effort and may never break the caller.
    }
  }

  /// Stops the room-list warm-up (list closed, app backgrounded). Idempotent.
  static void stopWarming() {
    try {
      _refreshTimer?.cancel();
      _refreshTimer = null;
      _expireTimer?.cancel();
      _expireTimer = null;
      _lifecycle.detach();
    } catch (_) {}
  }

  static Future<void> _warmBoth() => Future.wait<void>(
      [prewarmRtc()]);

  static const String _rtcUrlKey = 'utd_last_rtc_url';
  static String? _lastRtcUrl;

  /// A warm-up that ran this recently is not repeated: the TLS session and the
  /// DNS answer it left behind are still there, and the room list calls
  /// [prewarmRtc] again on every list refresh while the
  /// join calls them once more. Calls that arrive while one is still running
  /// share it instead of opening a second socket.
  static const Duration freshFor = Duration(seconds: 10);

  static final Map<String, DateTime> _warmedAt = {};
  static final Map<String, Future<void>> _inFlight = {};

  /// Test seam for the clock the 10 s de-duplication reads.
  @visibleForTesting
  static DateTime Function() debugNow = DateTime.now;

  /// Test seam for the HEAD request.
  @visibleForTesting
  static Future<void> Function(Uri uri)? debugHead;

  @visibleForTesting
  static void debugReset() {
    _lastRtcUrl = null;
    _seedRtcUrl = null;
    _warmedAt.clear();
    _inFlight.clear();
    debugHead = null;
    debugNow = DateTime.now;
    stopWarming();
  }

  /// Seeds the RTC edge to warm when no join has happened yet on this install
  /// (a first launch has nothing remembered). A remembered URL from a real join
  /// always wins over it.
  static void seedRtcUrl(String url) {
    if (url.isNotEmpty) _seedRtcUrl = url;
  }

  static String? _seedRtcUrl;

  /// Remembers the RTC edge URL returned by the token endpoint (in memory and
  /// in SharedPreferences for cold starts) so the next join can pre-warm it.
  static void rememberRtcUrl(String url) {
    if (url.isEmpty || url == _lastRtcUrl) return;
    _lastRtcUrl = url;
    unawaited(() async {
      try {
        final prefs = await SharedPreferences.getInstance();
        await prefs.setString(_rtcUrlKey, url);
      } catch (_) {}
    }());
  }

  /// Pre-warms DNS + TLS to the RTC edge remembered from the last successful
  /// join. No-op when no join has happened yet on this install.
  static Future<void> prewarmRtc() async {
    try {
      var url = _lastRtcUrl;
      if (url == null) {
        final prefs = await SharedPreferences.getInstance();
        url = prefs.getString(_rtcUrlKey);
        _lastRtcUrl = url;
      }
      url ??= _seedRtcUrl;
      if (url == null || url.isEmpty) return;
      var httpUrl = url;
      if (httpUrl.startsWith('wss://')) {
        httpUrl = 'https://${httpUrl.substring(6)}';
      } else if (httpUrl.startsWith('ws://')) {
        httpUrl = 'http://${httpUrl.substring(5)}';
      }
      await _warm(Uri.parse(httpUrl));
    } catch (_) {}
  }

  static Future<void> _warm(Uri uri) {
    final key = uri.toString();
    final at = _warmedAt[key];
    if (at != null && debugNow().difference(at) < freshFor) {
      return Future<void>.value();
    }
    return _inFlight[key] ??= () async {
      try {
        await (debugHead ?? _head)(uri);
        _warmedAt[key] = debugNow();
      } finally {
        _inFlight.remove(key);
      }
    }();
  }

  static Future<void> _head(Uri uri) async {
    final req = await UTDApiClient.sharedHttpClient
        .headUrl(uri)
        .timeout(const Duration(seconds: 4));
    final res = await req.close().timeout(const Duration(seconds: 4));
    await res.drain<void>();
  }
}

/// Stops the room-list warm-up when the app leaves the foreground: a warmed
/// connection must not keep the radio busy in the background.
class _LifecycleStop with WidgetsBindingObserver {
  bool _attached = false;

  void attach() {
    if (_attached) return;
    try {
      WidgetsBinding.instance.addObserver(this);
      _attached = true;
    } catch (_) {
      // No binding yet: nothing to observe; never throws.
    }
  }

  void detach() {
    if (!_attached) return;
    _attached = false;
    try {
      WidgetsBinding.instance.removeObserver(this);
    } catch (_) {}
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state != AppLifecycleState.resumed) {
      UTDConnectionPrewarm.stopWarming();
    }
  }
}
