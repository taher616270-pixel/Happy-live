import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/home_screen.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/view/base_nav_tabs.dart';
import 'package:general/src/features/layout/view/nav_tab_shell.dart';

NavTab _tab(String id, int order, {String? key}) => NavTab(
      id: id,
      order: order,
      labelKey: id,
      defaultScreenKey: key,
      pageBuilder: (_) => const SizedBox(),
      iconBuilder: (_, {required active}) => const SizedBox(),
    );

HomeScreenEntry _screen(String id, int order, String tabId) => HomeScreenEntry(id: id, order: order, tabId: tabId);

Map<String, Object?> _answer(String? id, String source) => {'id': id, 'source': source, 'available': ['room', 'live']};

void main() {
  late Directory tmp;

  setUpAll(() async {
    tmp = Directory.systemTemp.createTempSync('home_screen');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });
  tearDownAll(() async {
    await Hive.close();
    tmp.deleteSync(recursive: true);
  });

  setUp(() {
    navTabs.clear();
    homeScreens.clear();
    HomeScreenSetting.reset();
    navTabs.register(profileNavTab);
    navTabs.register(_tab('home', 0));
    navTabs.register(_tab('live', 2));
    navTabs.register(_tab('reels', 10));
    navTabs.register(_tab('games', 10, key: 'game'));
    homeScreens.register(_screen('room', 10, 'home'));
    homeScreens.register(_screen('live', 20, 'live'));
    homeScreens.register(_screen('reels', 40, 'reels'));
  });
  tearDown(() {
    navTabs.clear();
    homeScreens.clear();
    HomeScreenSetting.reset();
    PayloadKeys.clear();
  });

  String start(String? legacy) => NavTabShell().start(legacy).id;

  test('a stored choice opens that screen, and the screen id is not the tab id (room is the tab home)', () {
    HomeScreenSetting.apply(_answer('live', 'stored'));
    expect(start(null), 'live');
    HomeScreenSetting.apply(_answer('room', 'stored'));
    expect(start(null), 'home');
  });

  test('a legacy source uses the id the server mapped, over the raw old value', () {
    HomeScreenSetting.apply(_answer('live', 'legacy'));
    expect(start('audio_room'), 'live');
  });

  test('source first: the old default_screen still wins, so a client that stored game keeps opening on the games', () {
    HomeScreenSetting.apply(_answer('room', 'first'));
    expect(start('game'), 'games');
  });

  test('source first with an empty old value uses the screen the server named', () {
    HomeScreenSetting.apply(_answer('live', 'first'));
    expect(start(''), 'live');
    expect(start(null), 'live');
  });

  test('source none or no answer, and an empty old value: the first tab of the bar, as before', () {
    HomeScreenSetting.apply(_answer(null, 'none'));
    expect(start(null), 'home');
    HomeScreenSetting.apply(null);
    expect(start(''), 'home');
  });

  test('a chosen screen that is not registered falls to the old value, then to the first registered screen', () {
    HomeScreenSetting.apply(_answer('moment', 'stored'));
    expect(start('game'), 'games');
    homeScreens.clear();
    homeScreens.register(_screen('live', 20, 'live'));
    homeScreens.register(_screen('reels', 40, 'reels'));
    expect(start(null), 'live');
  });

  test('a chosen screen whose tab is not in the bar falls to the first registered screen that is', () {
    navTabs.clear();
    navTabs.register(profileNavTab);
    navTabs.register(_tab('reels', 10));
    HomeScreenSetting.apply(_answer('live', 'stored'));
    expect(start(null), 'reels');
  });

  test('nothing registered and no choice is exactly the old rule (id, defaultScreenKey, unknown = first)', () {
    homeScreens.clear();
    expect(start('game'), 'games');
    expect(start('reels'), 'reels');
    expect(start('chat'), 'home');
    expect(start(null), 'home');
  });

  test('the base alone (profile tab, nothing registered, a choice that names nothing) opens the profile and does not fall', () {
    navTabs.clear();
    homeScreens.clear();
    navTabs.register(profileNavTab);
    HomeScreenSetting.apply(_answer('room', 'stored'));
    final shell = NavTabShell();
    expect(shell.start('game').id, profileNavTabId);
    expect(shell.back(), isTrue);
  });

  test('the order of the bar is untouched by the choice', () {
    final before = NavTabShell().tabs.map((t) => t.id).toList();
    HomeScreenSetting.apply(_answer('reels', 'stored'));
    expect(NavTabShell().tabs.map((t) => t.id).toList(), before);
    expect(start(null), 'reels');
  });

  test('a malformed answer reads as no choice', () {
    HomeScreenSetting.apply('live');
    expect(HomeScreenSetting.source, HomeScreenSource.none);
    HomeScreenSetting.apply({'id': 5, 'source': 'bogus'});
    expect(HomeScreenSetting.id, isNull);
    expect(HomeScreenSetting.source, HomeScreenSource.none);
  });

  test('the answer stays on the phone and restore puts it back; delivered through the app-check key', () async {
    PayloadKeys.clear();
    HomeScreenSetting.register();
    PayloadKeys.deliver({'home_screen': _answer('reels', 'stored')});
    await Future<void>.delayed(Duration.zero);
    HomeScreenSetting.reset();
    PayloadKeys.replayKept();
    expect(HomeScreenSetting.id, 'reels');
    expect(HomeScreenSetting.source, HomeScreenSource.stored);
    PayloadKeys.deliver({});
    expect(HomeScreenSetting.source, HomeScreenSource.none);
  });
}
