import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/feature_lifecycle.dart';
import 'package:general/src/core/base/feature_module.dart';

/// The App Go feature table (`features` inside app-check): a slug with no row
/// is open, `enabled:false` closes it, `min_app_version` closes it on older
/// builds, and nothing malformed can close a feature.
void main() {
  tearDown(AppFeatures.reset);

  group('AppFeatures.isEnabled', () {

    test('enabled:false closes the feature', () {
      AppFeatures.applyFromJson({'feature_x': {'enabled': false}});
      expect(AppFeatures.isEnabled('feature_x'), isFalse);
    });

    test('min_app_version closes it on older builds only', () {
      AppFeatures.applyFromJson({
        'feature_y': {'enabled': true, 'min_app_version': 90},
      });
      expect(AppFeatures.isEnabled('feature_y', appBuild: 89), isFalse);
      expect(AppFeatures.isEnabled('feature_y', appBuild: 90), isTrue);
      expect(AppFeatures.isEnabled('feature_y', appBuild: 120), isTrue);
    });
  });

  group('FeatureLifecycleRunner', () {

    test('a throwing module does not stop the others', () async {
      final calls = <String>[];
      await FeatureLifecycleRunner.sessionEnd([
        _Hooked('a', calls, throwOnEnd: true),
        _Hooked('b', calls),
      ]);
      expect(calls, ['a:end', 'b:end']);
    });
  });
}

class _Plain implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {}

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

class _Hooked extends _Plain implements FeatureLifecycle {
  _Hooked(this.name, this.calls, {this.throwOnEnd = false});

  final String name;
  final List<String> calls;
  final bool throwOnEnd;

  @override
  Future<void> onAppStart() async => calls.add('$name:start');

  @override
  Future<void> onSessionStarted(String accountId) async =>
      calls.add('$name:session:$accountId');

  @override
  Future<void> onSessionEnd() async {
    calls.add('$name:end');
    if (throwOnEnd) throw StateError('fail');
  }
}
