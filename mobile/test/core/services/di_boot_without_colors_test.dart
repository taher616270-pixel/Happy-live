import 'dart:async';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import '../../support/panel_colors_fixture.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/feature_lifecycle.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../../support/settle_cache_spaces.dart';

abstract class _Base implements FeatureModule {
  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

class _ReadsAColourWhileRegistering extends _Base with FeatureLifecycleDefaults {
  int starts = 0;
  @override
  Future<void> onAppStart() async => starts++;
  int registeredTimes = 0;
  Color? read;
  @override
  void registerDependencies(GetIt di) {
    registeredTimes++;
    read = AppRole.info;
  }
}

class _Breaks extends _Base with FeatureLifecycleDefaults {
  static int starts = 0;
  @override
  Future<void> onAppStart() async => starts++;
  @override
  void registerDependencies(GetIt di) => throw StateError('boom');
}

const String _standInPlace = 'zz.stand_in';

class _FillsAPlace extends _Base {
  @override
  void registerDependencies(GetIt di) =>
      Places.register(_standInPlace, const PlaceEntry(id: 'zz_stand_in'));
}

class _Fine extends _Base {
  bool registered = false;
  @override
  void registerDependencies(GetIt di) => registered = true;
}

void main() {
  late List<String> reports;
  late Directory tmp;

  setUpAll(() async {
    TestWidgetsFlutterBinding.ensureInitialized();
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(
      const MethodChannel('com.di1shuai.flutter/platform_device_id'),
      (call) async => 'test-device',
    );
    tmp = await Directory.systemTemp.createTemp('appgo_di_boot');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.openBox(KeysManager.Last_Time_Cache_Box);
  });

  tearDownAll(() async {
    await settleCacheSpaces();
    await Hive.close();
    try {
      tmp.deleteSync(recursive: true);
    } on FileSystemException {
      // Windows may still hold the box file for a moment.
    }
  });

  setUp(() async {
    SharedPreferences.setMockInitialValues({});
    PanelColors.resetForTest();
    DependencyInjectionService.resetForTest();
    await di.reset();
    reports = [];
    DependencyInjectionService.reportTo = (e, s, {reason}) => reports.add('$reason');
  });

  test('init finishes on a phone with no colours; the module that read one is registered once the colours are in', () async {
    final reader = _ReadsAColourWhileRegistering();
    final fine = _Fine();
    _Breaks.starts = 0;
    await DependencyInjectionService.init(modules: [reader, fine, _Breaks()]).timeout(const Duration(seconds: 20));
    expect(fine.registered, isTrue, reason: 'the others register');
    expect(reader.read, isNull);
    expect(reader.starts, 0, reason: 'a module held back has not started');
    expect(reports.length, 1, reason: 'only the module that broke is reported; no colours yet is not a fault');

    PanelColors.install(panelColorsFixture());
    await DependencyInjectionService.registerDeferred();
    expect(reader.read, isNotNull);
    expect(reader.registeredTimes, 2);
    expect(reader.starts, 1, reason: 'registerDeferred starts what it registered');
    expect(_Breaks.starts, 0, reason: 'a module that failed never starts');
    expect(reports.length, 1);
  });

  test('a module that throws is reported and the rest of the start goes on', () async {
    final fine = _Fine();
    await DependencyInjectionService.init(modules: [_Breaks(), fine]);
    expect(fine.registered, isTrue);
    expect(reports.single, contains('_Breaks'));
  });

  test('a module that fills a place while registering: init finishes with no colours and the entry is there (a stand-in for a feature, so the base is tested without one)', () async {
    // The start hooks of some modules reach for the network and the platform, which a unit test has not: those errors are
    // not what is under test, so they are caught here, apart from the test's own zone.
    final done = Completer<void>();
    runZonedGuarded(() async {
      await DependencyInjectionService.init(modules: [_FillsAPlace()]);
      expect(Places.entry(_standInPlace, 'zz_stand_in'), isNotNull);
      PanelColors.install(panelColorsFixture());
      await DependencyInjectionService.registerDeferred();
      done.complete();
    }, (error, stack) {
      if (error is TestFailure && !done.isCompleted) done.completeError(error, stack);
    });
    await done.future.timeout(const Duration(seconds: 60));
    expect(reports.where((r) => r.contains('_FillsAPlace')), isEmpty);
    expect(Places.entry(_standInPlace, 'zz_stand_in'), isNotNull);
  });
}
