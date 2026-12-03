import 'package:general/src/app_modules.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/core/base/feature_module.dart';

/// Tells the modules that opted in (`LanguageAware`) that the app language
/// changed, so each refreshes its own language-bound data. [modules] is for tests.
Future<void> dispatchLanguageChanged(String languageCode, {Iterable<FeatureModule>? modules}) =>
    FeatureHooks.languageChanged(modules ?? appModules, languageCode);
