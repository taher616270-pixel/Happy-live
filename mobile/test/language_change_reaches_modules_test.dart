import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/features/setting/presentation/languages/language_dispatch.dart';

import 'package:get_it/get_it.dart';

void main() {
  tearDown(PayloadKeys.clear);

  test('a language change reaches every LanguageAware module and skips the rest', () async {
    final aware = _Aware();
    await dispatchLanguageChanged('ar', modules: [aware, FakeFeatureModule()]);
    expect(aware.seen, ['ar']);
  });

}

class FakeFeatureModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {}
  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

class _Aware extends FakeFeatureModule implements LanguageAware {
  final seen = <String>[];
  @override
  Future<void> onLanguageChanged(String languageCode) async => seen.add(languageCode);
}
