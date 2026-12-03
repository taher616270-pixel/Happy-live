import 'dart:async';
import 'dart:io' show Platform, SocketException;

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:device_info_plus/device_info_plus.dart';
import 'package:dio/dio.dart';
import 'package:general/src/core/constants/constants_manager.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';
import 'package:flutter/foundation.dart';

/// Why a token request ended the way it did.
///
/// A ban is a decision about the PERSON and is the only outcome that may put a
/// notice in front of the user, so it is a value of its own rather than one
/// more flavour of failure. Everything else stays [failed] and keeps the
/// existing behaviour — a token request that fails for any other reason must
/// never accuse the user of being banned.
enum StreamTokenStatus { ok, banned, failed }

/// The outcome of one `/stream/token` call.
class StreamTokenResult {
  final StreamTokenStatus status;

  /// The engine token payload — non-null only when [status] is
  /// [StreamTokenStatus.ok].
  final Map<String, dynamic>? data;

  const StreamTokenResult._(this.status, [this.data, this.unreachable = false]);

  /// The request never reached the server (no network): a failure that the return of the network cures. Read by [StreamTokenService.fetchResult] only.
  final bool unreachable;

  const StreamTokenResult.ok(Map<String, dynamic> data)
      : this._(StreamTokenStatus.ok, data);

  const StreamTokenResult.banned() : this._(StreamTokenStatus.banned);

  const StreamTokenResult.failed() : this._(StreamTokenStatus.failed);

  const StreamTokenResult.unreachable() : this._(StreamTokenStatus.failed, null, true);

  bool get isBanned => status == StreamTokenStatus.banned;
}

/// Server-signed UTD Stream tokens (the production pattern).
///
/// The engine forbids identity-bearing mints with the publishable app_key
/// (403 `appkey_identity_mint_disabled`), so the kit no longer mints its own
/// token. Instead the app asks OUR backend — which verifies the logged-in
/// user via Sanctum and signs the engine request with the server_secret that
/// never ships in the app — and hands the ready response to the kit via its
/// `tokenProvider` (the kit adopts the per-user bearer automatically).
class StreamTokenService {
  StreamTokenService._();

  /// The refusal code our backend sends when the engine's mint was refused
  /// because THIS USER is banned from the room. Read the code, never the
  /// message: the message is translated and reworded, the code is the contract.
  static const String _bannedCode = 'user_banned';

  /// How long a mint that failed because the network is down waits for it to come back before giving up (the kit's own back-off goes on after that).
  /// The wait is inside the provider call, so the token comes the moment the network is back, not at the next step of a back-off that was set while it was down.
  @visibleForTesting
  static Duration networkWait = const Duration(seconds: 90);

  /// Test seams for the network: what it is now, and when it changes (the channel utd_stream_sdk 0.5.3 also listens to).
  @visibleForTesting
  static Future<List<ConnectivityResult>> Function() connectivityNow = () => Connectivity().checkConnectivity();
  @visibleForTesting
  static Stream<List<ConnectivityResult>> Function() connectivityChanges = () => Connectivity().onConnectivityChanged;

  /// The request never reached the server because the network is down (read by the other room calls that wait for it too).
  static bool isNetworkFailure(DioException e) => _networkFailure(e);

  /// Waits until the network is back (true), the wait runs out or [isCancelled] says nobody wants it any more (false).
  static Future<bool> awaitNetwork({bool Function()? isCancelled}) => _networkBack(isCancelled);

  static bool _isUp(List<ConnectivityResult> r) => r.isNotEmpty && !r.contains(ConnectivityResult.none);

  /// The request never reached the server: no answer to be a refusal of anything.
  static bool _networkFailure(DioException e) =>
      e.response == null &&
      (e.type == DioExceptionType.connectionError ||
          e.type == DioExceptionType.connectionTimeout ||
          (e.type == DioExceptionType.unknown && e.error is SocketException));

  /// True when the network is up: at once if it already is, else at the first change that brings it back, within [networkWait].
  static Future<bool> _networkBack(bool Function()? isCancelled) async {
    bool cancelled() => isCancelled?.call() ?? false;
    try {
      if (cancelled()) return false;
      if (_isUp(await connectivityNow())) return true;
    } catch (_) {
      return false;
    }
    final back = Completer<bool>();
    final timer = Timer(networkWait, () {
      if (!back.isCompleted) back.complete(false);
    });
    // The room can be closed while this waits: it looks every [cancelPoll] and on every event, and ends at once (the listener goes, not 90 s later).
    final watch = Timer.periodic(cancelPoll, (_) {
      if (cancelled() && !back.isCompleted) back.complete(false);
    });
    final sub = connectivityChanges().listen(
      (r) {
        if (back.isCompleted) return;
        if (cancelled()) {
          back.complete(false);
        } else if (_isUp(r)) {
          back.complete(true);
        }
      },
      onError: (Object _) {
        if (!back.isCompleted) back.complete(false);
      },
    );
    try {
      return await back.future;
    } finally {
      timer.cancel();
      watch.cancel();
      await sub.cancel();
    }
  }

  /// How often a wait for the network looks whether the room was closed.
  @visibleForTesting
  static Duration cancelPoll = const Duration(milliseconds: 500);

  /// The device context the engine reads at mint time, resolved once per
  /// process (a platform channel per room join would be paid on every join for
  /// a value that cannot change while the app is running).
  ///
  /// device_id is DELIBERATELY NOT HERE. It already travels on every request as
  /// the X-Device-Token header (DioFactory), which is the same value login
  /// stores as users.device_token and which the device ban and the accounts-
  /// per-device limit are keyed on. The backend reads the device off that
  /// header; sending it a second time in this body would be a second store of
  /// the truth for one device, and a body the caller controls separately from
  /// the header is exactly what lets someone name a device that is not theirs.
  ///
  /// Lengths are clamped to the backend's own limits (device_model 64,
  /// os_version 32, app_version 32): these fields are telemetry, and an unusual
  /// model string must never turn a room join into a 422.
  static Map<String, String>? _deviceContext;

  static Future<Map<String, String>> _resolveDeviceContext() async {
    final cached = _deviceContext;
    if (cached != null) return cached;

    final context = <String, String>{
      'app_version': _clamp(ConstantsManager.appVersionName, 32),
    };

    if (!kIsWeb) {
      try {
        final info = DeviceInfoPlugin();
        if (Platform.isAndroid) {
          final android = await info.androidInfo;
          context['device_model'] = _clamp(android.model, 64);
          context['os_version'] = _clamp(android.version.release, 32);
        } else if (Platform.isIOS) {
          final ios = await info.iosInfo;
          context['device_model'] = _clamp(ios.utsname.machine, 64);
          context['os_version'] = _clamp(ios.systemVersion, 32);
        }
      } catch (e) {
        // Telemetry is never a reason to refuse a join.
        debugPrint('[StreamTokenService] device context unavailable: $e');
      }
    }

    context.removeWhere((_, value) => value.isEmpty);
    _deviceContext = context;

    return context;
  }

  static String _clamp(String value, int max) {
    final trimmed = value.trim();

    return trimmed.length <= max ? trimmed : trimmed.substring(0, max);
  }

  /// Fetches a server-signed token for [roomName]. Returns the raw engine
  /// token payload (token/url/ws_url/user_token/seats...) or null on failure —
  /// null lets the kit fall back to its own mint path, which keeps rooms
  /// working on installs whose engine project allows app_key minting.
  ///
  /// Callers that must tell a BAN from an ordinary failure use [fetchResult]:
  /// this wrapper collapses both to null, which is what the kit's renewal path
  /// wants (back off and retry) but not what a join needs.
  static Future<Map<String, dynamic>?> fetch({
    required String roomName,
    required String service,
    String? role,
    String? roomOwnerId,
    int? seatCount,
    String? seatMode,
    int? hostSeat,
    String? modeId,
  }) async {
    final result = await fetchResult(
      roomName: roomName,
      service: service,
      role: role,
      roomOwnerId: roomOwnerId,
      seatCount: seatCount,
      seatMode: seatMode,
      hostSeat: hostSeat,
      modeId: modeId,
    );
    return result.data;
  }

  /// Same call as [fetch], with the refusal kept intact. [waitForNetwork]: when the request fails because there is no network, wait (up to [networkWait])
  /// for it to come back and ask again at once. [isCancelled] is read when the wait ends: true (the room closed) means nothing more is asked.
  ///
  /// A banned user used to be indistinguishable from a network blip here: the
  /// backend answered the engine's 403 as a 200 with no token, this returned
  /// null, and the kit fell back to its own app_key mint — which the engine
  /// refuses for an UNRELATED reason. So the ban became "service unavailable"
  /// and the user sat in an empty room with no message and no way out.
  static Future<StreamTokenResult> fetchResult({
    required String roomName,
    required String service, // 'rooms' | 'streaming'
    String? role,
    String? roomOwnerId,
    int? seatCount,
    String? seatMode,
    int? hostSeat,
    String? modeId,
    bool waitForNetwork = false,
    bool Function()? isCancelled,
  }) async {
    Future<StreamTokenResult> once() => _fetchOnce(
          roomName: roomName,
          service: service,
          role: role,
          roomOwnerId: roomOwnerId,
          seatCount: seatCount,
          seatMode: seatMode,
          hostSeat: hostSeat,
          modeId: modeId,
        );
    final first = await once();
    if (!first.unreachable) return first;
    // A redial (the kit's back-off is running): wait for the network inside this call and ask again the moment it is back, instead of failing into a
    // back-off that runs on its own clock. A first join does not wait: it fails as before and the room says so.
    if (!waitForNetwork || !await _networkBack(isCancelled)) return const StreamTokenResult.failed();
    // The room was closed while this waited: nothing is asked for a screen that is gone.
    if (isCancelled?.call() ?? false) return const StreamTokenResult.failed();
    final again = await once();
    return again.unreachable ? const StreamTokenResult.failed() : again;
  }

  static Future<StreamTokenResult> _fetchOnce({
    required String roomName,
    required String service,
    String? role,
    String? roomOwnerId,
    int? seatCount,
    String? seatMode,
    int? hostSeat,
    String? modeId,
  }) async {
    try {
      // The engine gates the beauty-filter (videoEffects) entitlement on the
      // caller's OS at mint time and fails closed without it.
      final os = kIsWeb
          ? null
          : Platform.isAndroid
              ? 'android'
              : Platform.isIOS
                  ? 'ios'
                  : null;
      final deviceContext = await _resolveDeviceContext();
      final response = await di<DioFactory>().post(
        '${EndPoints.baseURL}/stream/token',
        data: {
          'room_name': roomName,
          'service': service,
          if (os != null) 'os': os,
          ...deviceContext,
          if (role != null) 'role': role,
          if (roomOwnerId != null) 'room_owner_id': roomOwnerId,
          if (seatCount != null) 'seat_count': seatCount,
          if (seatMode != null) 'seat_mode': seatMode,
          if (hostSeat != null) 'host_seat': hostSeat,
          if (modeId != null) 'mode_id': modeId,
        },
      );
      final body = response.data;
      final data = (body is Map) ? body['data'] : null;
      if (data is Map<String, dynamic> && (data['token'] ?? '') != '') {
        return StreamTokenResult.ok(data);
      }
      if (data is Map) {
        final cast = Map<String, dynamic>.from(data);
        if ((cast['token'] ?? '') != '') return StreamTokenResult.ok(cast);
      }
      debugPrint('[StreamTokenService] backend returned no token — '
          'falling back to kit mint');
      return const StreamTokenResult.failed();
    } on DioException catch (e) {
      if (_isBanRefusal(e)) {
        debugPrint('[StreamTokenService] banned from this room');
        return const StreamTokenResult.banned();
      }
      if (_networkFailure(e)) {
        debugPrint('[StreamTokenService] no network: ${e.type}');
        return const StreamTokenResult.unreachable();
      }
      debugPrint('[StreamTokenService] fetch failed: $e — '
          'falling back to kit mint');
      return const StreamTokenResult.failed();
    } catch (e) {
      debugPrint('[StreamTokenService] fetch failed: $e — '
          'falling back to kit mint');
      return const StreamTokenResult.failed();
    }
  }

  /// A 403 carrying our backend's `user_banned` code — and nothing else. Any
  /// other status, a missing code or a different code is an ordinary failure:
  /// telling a user they were banned when the service merely hiccuped is worse
  /// than the bug this fixes.
  static bool _isBanRefusal(DioException e) {
    if (e.response?.statusCode != 403) return false;
    final body = e.response?.data;
    if (body is! Map) return false;
    final data = body['data'];
    return data is Map && data['code'] == _bannedCode;
  }
}