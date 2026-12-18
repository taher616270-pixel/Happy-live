import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/home_screen.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/features/auth/auth_module.dart';
import 'package:get_it/get_it.dart';

/// The base reads the panel's `home_screen` answer from the moment the auth module registers: nothing else wires it, so a module that
/// stops doing it leaves every app on the old rule without a test going red (the base test calls `register()` itself).
void main() {
  setUp(() {
    PayloadKeys.clear();
    HomeScreenSetting.reset();
  });
  tearDown(() {
    PayloadKeys.clear();
    HomeScreenSetting.reset();
  });

  test('AuthModule.registerDependencies listens for the home_screen key and hands it the answer', () {
    expect(PayloadKeys.isListened(HomeScreenSetting.key), isFalse);
    AuthModule().registerDependencies(GetIt.asNewInstance());
    expect(PayloadKeys.isListened(HomeScreenSetting.key), isTrue);
    PayloadKeys.deliver({
      HomeScreenSetting.key: {'id': 'live', 'source': 'stored', 'available': ['live']},
    });
    expect(HomeScreenSetting.id, 'live');
    expect(HomeScreenSetting.source, HomeScreenSource.stored);
  });
}
