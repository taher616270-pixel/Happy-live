
import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:get_it/get_it.dart';

class _Spy extends FeatureModule implements AppConfigAware, LanguageAware {
  final seen = <Object>[];
  @override
  void registerDependencies(GetIt di) {}
  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
  @override
  Future<void> onAppConfig(AppConfigSnapshot snapshot) async => seen.add(snapshot);
  @override
  Future<void> onLanguageChanged(String languageCode) async => seen.add(languageCode);
}

class _Plain extends FeatureModule {
  @override
  void registerDependencies(GetIt di) {}
  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

class _Broken extends _Plain implements AppConfigAware {
  @override
  Future<void> onAppConfig(AppConfigSnapshot snapshot) async => throw StateError('fail');
}

/// The base tells modules what the server said and the module that owns a cache
/// refreshes it; the base names no feature.
void main() {
  test('only the modules that opted in are called, one failing does not stop the rest', () async {
    final spy = _Spy();
    await FeatureHooks.appConfig(
        [_Plain(), _Broken(), spy], const AppConfigSnapshot(refresh: {'catalog'}));
    expect(spy.seen.single, isA<AppConfigSnapshot>());
    await FeatureHooks.languageChanged([_Plain(), spy], 'tr');
    expect(spy.seen.last, 'tr');
  });

}
