// Logout and the account switch build the container again (DependencyInjectionService.reset). Between clearing it and registering
// it again nothing may wait on the platform: a timer that fires there (the identity rows' batch read, 40 ms after a row asks)
// resolves `di<BadgesRemote>()` on an empty container. Crashlytics: "BadgesRemote is not registered".
import 'dart:async';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  late Directory tmp;
  var deviceIdReads = 0;

  setUpAll(() async {
    TestWidgetsFlutterBinding.ensureInitialized();
    // the platform answers the device id a moment later, as a phone does (a reply is a new turn of the event loop)
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(
      const MethodChannel('com.di1shuai.flutter/platform_device_id'),
      (call) async {
        deviceIdReads++;
        await Future<void>.delayed(const Duration(milliseconds: 30));
        return 'test-device';
      },
    );
    tmp = await Directory.systemTemp.createTemp('appgo_di_reset_gap');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.openBox(KeysManager.Last_Time_Cache_Box);
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      tmp.deleteSync(recursive: true);
    } on FileSystemException {
      // Windows may still hold the box file for a moment.
    }
  });

  test('a reset never leaves the container empty across a turn of the event loop, and reads the device id once', () async {
    SharedPreferences.setMockInitialValues({});
    DependencyInjectionService.resetForTest();
    await di.reset();
    // The start hooks of some modules reach for the network and the platform, which a unit test has not: those errors are not
    // what is under test, so they are caught here, apart from the test's own zone.
    final done = Completer<void>();
    final seenEmpty = <String>[];
    var readsInReset = 0;
    runZonedGuarded(() async {
      await DependencyInjectionService.init();
      expect(di.isRegistered<DioFactory>(), isTrue);
      final probe = Timer.periodic(const Duration(milliseconds: 1), (_) {
        if (!di.isRegistered<DioFactory>()) seenEmpty.add('DioFactory');
      });
      // A real id is held after the first init and is not read again (611d140c9); forget it so the reset has one read to place.
      DioFactory.forgetDeviceIdForTest();
      final before = deviceIdReads;
      await DependencyInjectionService.reset();
      readsInReset = deviceIdReads - before;
      probe.cancel();
      done.complete();
    }, (error, stack) {
      if (error is TestFailure && !done.isCompleted) done.completeError(error, stack);
    });
    await done.future.timeout(const Duration(seconds: 90));
    expect(seenEmpty, isEmpty, reason: 'a timer found the container empty while it was being built again');
    expect(readsInReset, 1, reason: 'the device id is read before the container is cleared, not again inside the gap');
    expect(di.isRegistered<DioFactory>(), isTrue);
  }, timeout: const Timeout(Duration(minutes: 3)));
}
