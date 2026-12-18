import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

void main() {
  final dio = File('lib/src/core/network/dio_factory.dart').readAsStringSync();
  final plugin = File(
    'packages/platform_device_id_plus/lib/platform_device_id.dart',
  ).readAsStringSync();

  test('the device id comes from the platform, never generated in the app', () {
    expect(dio, contains('PlatformDeviceId.getDeviceId'));
    expect(dio, isNot(contains('Uuid')));
    expect(dio, isNot(contains('SharedPreferences')));
    expect(plugin, contains('AndroidId()'));
    expect(plugin, contains('identifierForVendor'));
  });

  test('a failed read is a marker that is never cached or stored', () {
    expect(dio, contains("'failed_to_get_deviceId'"));
    expect(dio, contains('_isReliableDeviceId(_cachedDeviceId)'));
  });
}
