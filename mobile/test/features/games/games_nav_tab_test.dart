import 'dart:io';
import 'package:hive/hive.dart';
import 'package:general/src/features/games/games_config.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/games/games_module.dart';
import 'package:general/src/features/games/presentation/nav/games_nav_tab.dart';
import 'package:general/src/features/games/games_access.dart';
import 'package:get_it/get_it.dart';

/// The games tab is registered by the games module and takes the place of reels only while reels is off and the user
/// may play. Reels is not in this tree, so the test fills its `reels.tab` place itself.
final reelsEnabled = ValueNotifier<bool>(false);
final reelsTabEntry = PlaceEntry(id: 'reels', feature: 'reels', data: {'on': () => reelsEnabled.value});

void main() {
  setUpAll(() => Hive.init(Directory.systemTemp.createTempSync('feat_hive').path));

  GamesAccess.panelSwitchOn = () => gamesSwitch.value;
  setUp(() {
    navTabs.clear();
    Places.clear();
    Places.register('reels.tab', reelsTabEntry);
    gamesSwitch.value = true;
    reelsEnabled.value = false;
    GamesAccess.liveFlag = () => true;
  });

  tearDown(() {
    navTabs.clear();
    Places.clear();
    GamesAccess.liveFlag = null;
    AppFeatures.reset();
  });

  test('the games module registers the tab at the reels place', () {
    GamesModule().registerDependencies(GetIt.asNewInstance());
    final t = navTabs.all.singleWhere((t) => t.id == gamesNavTabId);
    expect(t.id, 'games');
    expect(t.order, 10);
    expect(t.feature, 'games');
    expect(t.defaultScreenKey, 'game');
    expect(visibleNavTabs().map((t) => t.id), ['games']);
  });

  test('hidden when reels is on, the switch is off, or the user cannot play', () {
    navTabs.register(gamesNavTab);
    reelsEnabled.value = true;
    expect(visibleNavTabs(), isEmpty);
    reelsEnabled.value = false;
    gamesSwitch.value = false;
    expect(visibleNavTabs(), isEmpty);
    gamesSwitch.value = true;
    GamesAccess.liveFlag = () => false;
    expect(visibleNavTabs(), isEmpty);
  });

  test('closing the games feature removes the tab', () {
    navTabs.register(gamesNavTab);
    AppFeatures.applyFromJson({'games': {'enabled': false}});
    expect(visibleNavTabs(), isEmpty);
  });
}
