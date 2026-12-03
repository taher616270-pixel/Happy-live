import 'dart:io' show Platform;

import 'package:device_info_plus/device_info_plus.dart';
import 'package:dio/dio.dart';
import 'package:general/src/core/constants/constants_manager.dart';
import 'package:general/src/features/live/live_end_points.dart';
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

/// The outcome of one `live/streams/{stream_id}/token` call.
class StreamTokenResult {
  final StreamTokenStatus status;

  /// The engine token payload — non-null only when [status] is
  /// [StreamTokenStatus.ok].
  final Map<String, dynamic>? data;

  const StreamTokenResult._(this.status, [this.data]);

  const StreamTokenResult.ok(Map<String, dynamic> data)
      : this._(StreamTokenStatus.ok, data);

  const StreamTokenResult.banned() : this._(StreamTokenStatus.banned);

  const StreamTokenResult.failed() : this._(StreamTokenStatus.failed);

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

  /// Fetches a server-signed token for the stream [streamId] (`POST live/streams/{stream_id}/token`). The server takes the
  /// role from the stream's row (the host is `host`, anyone else `audience`, whatever is asked) and names the engine room
  /// by the stream id. Returns the raw engine token payload (token/url/ws_url/user_token/...) or null on failure (the kit 4.0
  /// has no mint of its own: the caller turns null into the join's error).
  ///
  /// Callers that must tell a BAN from an ordinary failure use [fetchResult]: this wrapper collapses both to null, which is
  /// what the kit's renewal path wants (back off and retry) but not what a join needs.
  static Future<Map<String, dynamic>?> fetch({required String streamId}) async {
    final result = await fetchResult(streamId: streamId);
    return result.data;
  }

  /// Same call as [fetch], with the refusal kept intact.
  ///
  /// A banned user used to be indistinguishable from a network blip here: the
  /// backend answered the engine's 403 as a 200 with no token, this returned
  /// null, and the kit fell back to its own app_key mint — which the engine
  /// refuses for an UNRELATED reason. So the ban became "service unavailable"
  /// and the user sat in an empty room with no message and no way out.
  static Future<StreamTokenResult> fetchResult({required String streamId}) async {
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
        LiveEndPoints.token(streamId),
        data: {
          if (os != null) 'os': os,
          ...deviceContext,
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
      debugPrint('[StreamTokenService] backend returned no token');
      return const StreamTokenResult.failed();
    } on DioException catch (e) {
      if (_isBanRefusal(e)) {
        debugPrint('[StreamTokenService] banned from this room');
        return const StreamTokenResult.banned();
      }
      debugPrint('[StreamTokenService] fetch failed: $e');
      return const StreamTokenResult.failed();
    } catch (e) {
      debugPrint('[StreamTokenService] fetch failed: $e');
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