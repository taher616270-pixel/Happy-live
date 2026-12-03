import 'package:general/src/core/services/connectivity_service.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/core/user_data/user_data_repository.dart';
import 'dart:async';
import 'package:flutter/foundation.dart';
import 'package:general/src/app_modules.dart';
import 'package:general/src/core/base/feature_lifecycle.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/core/realtime/pusher_transport.dart';
import 'package:general/src/core/services/ban_service.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/core/bloc/layout_bloc.dart';
import 'package:general/src/core/ui/panel_colors.dart';

import 'package:shared_preferences/shared_preferences.dart';
import 'package:general/src/core/network/swallowed.dart';

final di = GetIt.instance;

class DependencyInjectionService {
  static final Set<String> _initialized = {};

  /// Modules that read a colour while registering before any colour was in force (a first start has none until the panel
  /// answers). They are registered again by [registerDeferred], once the colours are in.
  static final List<FeatureModule> _deferred = [];

  /// The rebuild read the device id just before it cleared the container, so [initCore] does not read it again: that read goes
  /// through the platform, and a timer that fires while it is on its way finds the container empty (Crashlytics: "BadgesRemote is
  /// not registered" from the identity rows' batch read during a logout or an account switch).
  static bool _deviceIdRead = false;

  /// Test seam: forget what was registered, as a fresh start would find it.
  @visibleForTesting
  static void resetForTest() {
    _initialized.clear();
    _deviceIdRead = false;
    _deferred.clear();
  }

  /// Where a module that failed to register is reported (the log and the crash reports). A test replaces it.
  @visibleForTesting
  static void Function(Object error, StackTrace stack, {String? reason}) reportTo = Methods.recordNonFatal;

  /// Resets both the GetIt container and the initialization tracking set, then
  /// re-registers everything before returning. Re-registration is folded in so
  /// the container is never observable as empty across an `await` boundary: a
  /// still-mounted widget rebuilding mid-reset (logout / switch / delete) must
  /// not hit `di<...>` on a cleared container ("X is not registered").
  ///
  /// Features hear about the change through [FeatureLifecycleRunner.transition]:
  /// `onSessionEnd` while the old container is intact, then — only when
  /// [newAccountId] is given, i.e. the caller already saved that account's
  /// token and it is now the CURRENT one — `onSessionStarted` after the rebuild.
  /// Sign-out and delete pass nothing.
  static Future<void> reset({String? newAccountId}) =>
      FeatureLifecycleRunner.transition(
        modules: appModules,
        rebuild: _teardownAndRebuild,
        newAccountId: newAccountId,
      );

  static Future<void> _teardownAndRebuild() async {
    // A new session (logout, switch, ban refresh) starts with no ban state: the
    // event order mark, the write lock and the "realtime stopped by a ban" flag
    // belong to the account that just left.
    BanService.clear();
    await _stopRealtime();
    // Warm the only async prerequisites of initCore *before* tearing down the
    // old container, so SharedPreferences + deviceId are already cached. The
    // clear + full re-registration below then runs without an intervening
    // `await`, leaving no window where a rebuilding widget sees an empty
    // container ("ConfigAppBloc / GetSystemChatBloc is not registered").
    await SharedPreferences.getInstance();
    await DioFactory.initDeviceId();
    _deviceIdRead = true;
    _initialized.clear();
    await di.reset();
    await init();
  }

  /// Tear down the realtime connection and its followers before a container
  /// reset (logout / switch account) so their timers and socket are released
  /// and don't leak across sessions. Best-effort: it must not break logout.
  static Future<void> _stopRealtime() async {
    try {
      await RealtimeLinks.shutdown();
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'DependencyInjectionService._stopRealtime');
      // Never let realtime teardown block logout.
    }
  }

  /// Registers everything.
  ///
  /// C16: only [initCore] is async (it resolves SharedPreferences + deviceId).
  /// Every feature module below is SYNCHRONOUS and runs in the SAME microtask
  /// immediately after initCore resumes, with NO `await` between them — so once
  /// the single await boundary clears, the whole container (every feature module) registers ATOMICALLY before control returns to the event loop. There
  /// is therefore no window where a rebuilding widget can observe the container
  /// as PARTIALLY registered (e.g. one dependency present but
  /// the one it needs not yet) — the "Bad state: not registered" race.
  /// DO NOT insert an `await` between these calls: that would re-open the gap.
  ///
  /// One module that fails to register never stops the start: it is reported and the app opens without it. A module that
  /// failed because no colour was in force yet is held back and registered by [registerDeferred], with no report.
  static Future<void> init({List<FeatureModule>? modules}) async {
    await initCore();
    _deferred.clear();
    // Guarded here, by the SAME set `reset()` clears, and never by a private
    // `static bool _registered` inside the module. A module-owned latch is not
    // reachable from a container reset, so it survives `di.reset()` and the
    // rebuild pass after logout / switch / delete-account returns early from
    // every module: the container comes back holding core only, and
    // the first screen that resolves a feature bloc (`WelcomePage` ->
    // `di<ConfigAppBloc>()`) throws out of `build()` -> grey screen.
    final registered = <FeatureModule>[];
    for (final module in modules ?? appModules) {
      if (_initialized.add(module.runtimeType.toString()) && _register(module)) {
        registered.add(module);
      }
    }
    // Hooks run only after the whole container is registered, so a feature's
    // onAppStart can resolve anything. This is the only await in init() past
    // the registrations above.
    await FeatureLifecycleRunner.appStart(registered);
  }

  /// True when [module] registered. A failure is reported and the module stays out; one caused only by the colours not being in
  /// force yet is held for [registerDeferred] (and its name leaves the tracking set so that the later pass can run it).
  static bool _register(FeatureModule module) {
    try {
      module.registerDependencies(di);
      return true;
    } catch (error, stack) {
      if (error is PanelColorsNotLoaded && !PanelColors.isLoaded) {
        _initialized.remove(module.runtimeType.toString());
        _deferred.add(module);
      } else {
        reportTo(error, stack, reason: 'boot: ${module.runtimeType} failed to register and is left out');
      }
      return false;
    }
  }

  /// Registers the modules [init] held back for want of colours. Call it once the colours are in force (after the boot gate).
  /// A module that fails now fails for a real reason: it is reported and left out.
  static Future<void> registerDeferred() async {
    final held = List<FeatureModule>.of(_deferred);
    _deferred.clear();
    final registered = <FeatureModule>[];
    for (final module in held) {
      if (_initialized.add(module.runtimeType.toString()) && _register(module)) registered.add(module);
    }
    if (registered.isNotEmpty) await FeatureLifecycleRunner.appStart(registered);
  }

  /// Tells every feature that opted in that [accountId] is now the current
  /// account (sign-in, register, account switch).
  static Future<void> sessionStarted(String accountId) =>
      FeatureLifecycleRunner.sessionStarted(appModules, accountId);

  /// Core infrastructure: shared services, ALL data sources, ALL repositories.
  static Future<void> initCore() async {
    if (_initialized.contains('core')) return;
    _initialized.add('core');

    // A reset() overlapping a re-init (logout/switch-account races) could
    // re-register a type that survived the half-cleared container — GetIt
    // then throws 'Type X is already registered' (Crashlytics: DioFactory,
    // 3 users). Reassignment makes the late registration win silently.
    di.allowReassignment = true;

    // Resolve async prerequisites up front so every registration below — and in
    // the synchronous init* modules called after initCore — runs without an
    // `await` gap. This keeps the container from being observable as partially
    // registered while a still-mounted widget rebuilds during a reset.
    final preferences = await SharedPreferences.getInstance();
    if (!_deviceIdRead) await DioFactory.initDeviceId();
    _deviceIdRead = false;

    // Shared services
    di.registerLazySingleton<Methods>(() => Methods());
    di.registerLazySingleton(() => preferences);
    di.registerLazySingleton<DioFactory>(() => DioFactory());
    DioFactory.registerDownloadClient(di);
    di.registerLazySingleton<LayoutBloc>(() => LayoutBloc());
    di.registerLazySingleton<UserDataRepository>(
        () => UserDataRepositoryImp(dioFactory: di()));
    di.registerLazySingleton(() => FetchMyDataUseCase(repository: di()));
    di.registerLazySingleton(() => FetchUserDataUseCase(repository: di()));
    di.registerLazySingleton(() => FetchUserDataBloc(di(), di()));
    di.registerLazySingleton<ConnectivityService>(() => ConnectivityService());
    if (!RealtimeLinks.available) RealtimeLinks.provide(PusherTransport());

  }
}
