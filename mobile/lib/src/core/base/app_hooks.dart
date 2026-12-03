import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/feature_module.dart';

/// What the server said in the app-check answer that a feature may act on.
/// The base builds it; it knows no feature. [refresh] holds the names of the
/// caches the panel marked stale (one name per cache a feature keeps),
/// so a feature reads only its own name and the base never names a feature.
class AppConfigSnapshot {
  const AppConfigSnapshot({this.refresh = const {}});

  final Set<String> refresh;

  bool refreshes(String cache) => refresh.contains(cache);
}

/// A module that reacts to a fresh app-check answer.
abstract class AppConfigAware {
  Future<void> onAppConfig(AppConfigSnapshot snapshot);
}

/// A module that reacts to the user changing the app language.
abstract class LanguageAware {
  Future<void> onLanguageChanged(String languageCode);
}

/// A module that keeps data in Hive boxes: the app opens the boxes the installed modules name, before the first
/// screen, so the base opens only its own and a feature that is not installed leaves no box behind.
abstract class HiveBoxOwner {
  List<String> get hiveBoxes;
}

/// Calls the hooks of the modules that opted in. One module failing must not
/// stop the rest, and must not be silent either.
class FeatureHooks {
  const FeatureHooks._();

  static Duration hookTimeout = const Duration(seconds: 5);

  static Future<void> appConfig(
          Iterable<FeatureModule> modules, AppConfigSnapshot snapshot) =>
      _each<AppConfigAware>(modules, (m) => m.onAppConfig(snapshot));

  /// The Hive boxes the modules ask to be open at start, each name once.
  static Set<String> hiveBoxes(Iterable<FeatureModule> modules) => {
        for (final Object module in modules)
          if (module is HiveBoxOwner) ...module.hiveBoxes,
      };

  static Future<void> languageChanged(
          Iterable<FeatureModule> modules, String languageCode) =>
      _each<LanguageAware>(modules, (m) => m.onLanguageChanged(languageCode));

  static Future<void> _each<T>(
      Iterable<FeatureModule> modules, Future<void> Function(T) call) async {
    for (final Object module in modules) {
      if (module is! T) continue;
      try {
        await call(module as T).timeout(hookTimeout);
      } catch (error, stack) {
        debugPrint('FeatureHooks: ${module.runtimeType} failed: $error');
        debugPrintStack(stackTrace: stack, maxFrames: 5);
      }
    }
  }
}
