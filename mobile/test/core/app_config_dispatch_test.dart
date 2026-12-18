
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/auth/data/model/config_model.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/app_config_dispatch.dart';

/// The step from the server's stale-cache flags to the names the owning modules
/// read: every flag maps to exactly its own name, and the answer reaches the
/// modules.
void main() {
  test('each stale-cache flag reaches the modules under the name the server gave it', () {
    final cases = <String, ConfigModel>{
      'catalogs': const ConfigModel(staleCaches: {'catalogs'}),
      'intro': const ConfigModel(staleCaches: {'intro'}),
      'cache_a': const ConfigModel(staleCaches: {'cache_a'}),
      'cache_b': const ConfigModel(staleCaches: {'cache_b'}),
      'cache_c': const ConfigModel(staleCaches: {'cache_c'}),
    };
    cases.forEach((name, config) {
      expect(appConfigSnapshotFor(config).refresh, {name}, reason: 'flag for $name');
    });
  });

}
