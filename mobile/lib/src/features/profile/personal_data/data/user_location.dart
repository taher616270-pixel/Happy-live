import 'package:flutter/foundation.dart';
import 'package:ipapi/ipapi.dart';

import 'package:general/src/core/base/request_headers.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/core/utils/methods.dart';

/// Where the device is, by its IP: sent to the server as the `lat`, `long` and
/// `iso` request headers so it can tell the user's country before they pick one.
abstract final class UserLocation {
  static double lat = 0.0;
  static double long = 0.0;
  static String iso = '';

  static bool _asked = false;

  static void provideHeaders() => RequestHeaders.provide(
        'profile',
        () => {'long': long, 'lat': lat, 'iso': iso},
      );

  /// Asks once per run; a failure leaves the location unknown.
  static Future<void> fetch() async {
    if (_asked) return;
    _asked = true;
    try {
      final geoData = await IpApi.getData();
      _update(
        latitude: geoData?.lat ?? 0.0,
        longitude: geoData?.lon ?? 0.0,
        isoCode: geoData?.countryCode ?? 'unknown',
      );
    } catch (e) {
      debugPrint('Error fetching location data: $e');
      _update(latitude: 0.0, longitude: 0.0, isoCode: 'unknown');
    }
  }

  static void _update({
    required double latitude,
    required double longitude,
    required String isoCode,
  }) {
    lat = latitude;
    long = longitude;
    iso = isoCode;
    DioFactory().refreshHeaders();
    Methods.printLog('[LocationInit] ✅ update location completed.');
  }
}
