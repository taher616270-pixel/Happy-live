import 'package:general/src/app_modules.dart';
import 'package:general/src/core/app_settings/remote_icons.dart';
import 'package:general/src/core/app_settings/settings_fetcher.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/features/auth/data/model/config_model.dart';

/// Which caches the panel marked stale in this app-check answer, by the name
/// the module that owns the cache reads from the snapshot. The base names no
/// feature: a new stale-cache flag is one line here and one in its owner.
AppConfigSnapshot appConfigSnapshotFor(ConfigModel config) => AppConfigSnapshot(
      refresh: config.staleCaches,
    );

/// Tells the modules that opted in what the server said. [modules] is for tests.
Future<void> dispatchAppConfig(ConfigModel config, {Iterable<FeatureModule>? modules}) {
  if (RemoteIcons.isStale(config.staleCaches)) SettingsFetcher.request();
  return FeatureHooks.appConfig(modules ?? appModules, appConfigSnapshotFor(config));
}
