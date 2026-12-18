
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/app_modules.dart';
import 'package:general/src/features/setting/presentation/switch_account_view/bloc/log_out_bloc/log_out_bloc.dart';
import 'package:get_it/get_it.dart';
import 'package:hive/hive.dart';

/// Logging out tears the GetIt container down and builds it again
/// (`DependencyInjectionService.reset()` -> `di.reset()` -> `init()`), and
/// `init()` rebuilds it by walking `appModules` and calling
/// `registerDependencies` on each one.
///
/// So `registerDependencies` has to be a pure function of the container it is
/// handed: called on an empty container it must fill it, every time. Every
/// feature module used to latch on a private `static bool _registered` instead,
/// which no container reset could clear. The first pass (cold start) set the
/// latch; the pass after logout returned early from all eighteen of them.
///
/// What the user saw: the container came back holding core + realtime only,
/// logout pushed `Routes.welcome`, and `WelcomePage.build` asked for
/// `di<ConfigAppBloc>()` — registered by `AuthModule`, which had just skipped
/// itself. The `StateError` escaped `build()`, so the framework swapped the
/// subtree for the release `ErrorWidget`: a grey screen.
void main() {
  // a module may listen on a platform channel (the room's picture-in-picture) while it registers: that needs the binding, which the real app has before it builds the container
  TestWidgetsFlutterBinding.ensureInitialized();
  // The app starts Hive before it builds the container (main.dart, phase 1); a module that opens a box needs the same.
  setUpAll(() => Hive.init(Directory.systemTemp.createTempSync('logout_hive').path));

  test('every module re-registers into a container that was reset', () async {
    final container = GetIt.asNewInstance();
    container.allowReassignment = true;

    for (final module in appModules) {
      module.registerDependencies(container);
    }
    expect(container.isRegistered<LogOutBloc>(), isTrue,
        reason: 'cold start must fill the container');

    // What logout does.
    await container.reset();
    expect(container.isRegistered<LogOutBloc>(), isFalse);

    for (final module in appModules) {
      module.registerDependencies(container);
    }

    expect(
      container.isRegistered<LogOutBloc>(),
      isTrue,
      reason: 'the pass after logout must refill the container, not no-op on a '
          'static latch — an empty container is the grey screen',
    );
  });

}

