import 'dart:io' show Platform;

import 'package:device_info_plus/device_info_plus.dart';
import 'package:flutter/foundation.dart' show kIsWeb, visibleForTesting;

import 'log.dart';

/// Which handset this is — model, OS and OS version — resolved once per process.
///
/// We measure whether the echo canceller is running, and on 2026-09-20 that
/// measurement caught two devices in one battle, on one build, with opposite
/// results: one cancelling 6-9 dB, the other cancelling nothing at all for its
/// whole session. The obvious next question — WHICH handsets fail — had no
/// answer, because nothing in the report said what the device was. A fleet
/// measurement that cannot name the device it measured turns a fixable tail of
/// bad hardware into folklore.
///
/// The host app may pass these to `requestToken` and some do; this is what
/// answers when they do not, so the census does not depend on every integrator
/// remembering. Model strings are hardware identifiers, not anything about a
/// person: `SM-A155F`, `Pixel 7a`, `iPhone14,3`.
///
/// Never throws and never blocks: a plugin missing at runtime, a platform
/// channel that is not there in a test, an unsupported OS — all resolve to
/// nulls and the report goes out without them.
class UTDDeviceIdentity {
  UTDDeviceIdentity._();

  /// The device's marketing/model identifier, or null before [resolve] has
  /// completed and on platforms we do not read.
  static String? get model => _model;
  static String? _model;

  /// 'android' | 'ios' — the same vocabulary the token request uses.
  static String? get osName => _osName;
  static String? _osName;

  /// The OS release as the device reports it: '14', '17.5'.
  static String? get osVersion => _osVersion;
  static String? _osVersion;

  static Future<void>? _inFlight;

  /// Resolves once and caches. Safe to call from anywhere, any number of
  /// times: concurrent callers await the same lookup, later callers return
  /// immediately.
  static Future<void> resolve() {
    if (_resolved) return Future<void>.value();
    return _inFlight ??= _read();
  }

  static bool _resolved = false;

  static Future<void> _read() async {
    try {
      if (kIsWeb) return;
      if (Platform.isAndroid) {
        final info = await DeviceInfoPlugin().androidInfo;
        _model = boundDeviceString(info.model);
        _osName = 'android';
        // `release` is what a user would recognise ("14"), not the SDK number.
        _osVersion = boundDeviceString(info.version.release);
      } else if (Platform.isIOS) {
        final info = await DeviceInfoPlugin().iosInfo;
        // `utsname.machine` is the hardware ("iPhone14,3"); `model` is the
        // useless generic "iPhone".
        _model = boundDeviceString(info.utsname.machine);
        _osName = 'ios';
        _osVersion = boundDeviceString(info.systemVersion);
      }
    } catch (e) {
      // A diagnostic must never cost a report, a token, or a room join.
      utdLog(() => '[UTDDeviceIdentity] read failed: $e');
    } finally {
      _resolved = true;
      _inFlight = null;
    }
  }

  @visibleForTesting
  static void resetForTest({String? model, String? osName, String? osVersion}) {
    _model = model;
    _osName = osName;
    _osVersion = osVersion;
    _resolved = model != null || osName != null || osVersion != null;
    _inFlight = null;
  }
}

/// Trims, nulls out an empty value, and bounds the result to the engine's
/// column width.
///
/// The bound is not cosmetic: `participants` and `quality_reports` store the
/// same device strings, and a value truncated on one side and not the other
/// reads as two different handsets the moment the two tables are compared —
/// which is the entire purpose of recording it.
String? boundDeviceString(String? v) {
  final trimmed = v?.trim();
  if (trimmed == null || trimmed.isEmpty) return null;
  return trimmed.length > 100 ? trimmed.substring(0, 100) : trimmed;
}
