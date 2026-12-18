import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/places.dart';

NavTab tab(String id, int order, {String? feature, bool Function()? isAvailable}) => NavTab(
      id: id,
      order: order,
      labelKey: id,
      feature: feature,
      isAvailable: isAvailable,
      pageBuilder: (_) => const SizedBox(),
      iconBuilder: (_, {required active}) => const SizedBox(),
    );

void main() {
  tearDown(() {
    navTabs.clear();
    Places.clear();
    AppFeatures.reset();
  });

  group('NavTab', () {
    test('the bar is the registered tabs in order', () {
      navTabs
        ..register(tab('profile', 50))
        ..register(tab('home', 0))
        ..register(tab('tab_x', 30));
      expect(visibleNavTabs().map((t) => t.id), ['home', 'tab_x', 'profile']);
    });

  });

}
