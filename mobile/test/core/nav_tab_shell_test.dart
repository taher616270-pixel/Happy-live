import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/features/layout/view/nav_tab_shell.dart';

/// The app shell reads its bottom bar from [navTabs]: which tab
/// opens, which hooks run on a switch, and what the bar draws.
void main() {
  final calls = <String>[];

  NavTab tab(
    String id,
    int order, {
    String? feature,
    bool Function()? isAvailable,
    String? defaultScreenKey,
    ValueNotifier<int>? badge,
  }) =>
      NavTab(
        id: id,
        order: order,
        labelKey: id,
        feature: feature,
        isAvailable: isAvailable,
        defaultScreenKey: defaultScreenKey,
        unread: badge,
        pageBuilder: (_) => Text('page $id'),
        iconBuilder: (_, {required active}) =>
            Text(active ? 'on $id' : 'off $id', textDirection: TextDirection.ltr),
        onEntered: () => calls.add('enter $id'),
        onLeft: () => calls.add('leave $id'),
        onReselected: () => calls.add('again $id'),
      );

  void bar(List<NavTab> tabs) {
    for (final t in tabs) {
      navTabs.register(t);
    }
  }

  setUp(() {
    navTabs.clear();
    calls.clear();
  });

  tearDown(() {
    navTabs.clear();
    AppFeatures.reset();
  });

  group('NavTabShell', () {
    test('opens on the panel default_screen and enters only that tab', () {
      bar([tab('home', 0), tab('tab_x', 30), tab('profile', 100)]);
      final shell = NavTabShell();
      expect(shell.start('tab_x').id, 'tab_x');
      expect(shell.activeId, 'tab_x');
      expect(calls, ['enter tab_x']);
    });

    test('a tab a look adds sits by its order among the registered ones, can be left for and its hooks run', () {
      bar([tab('home', 0), tab('chat', 30), tab('profile', 100)]);
      final shell = NavTabShell(hidden: {'chat'}, extra: [tab('audio', 3), tab('social', 6)]);
      expect(shell.tabs.map((t) => t.id), ['home', 'audio', 'social', 'profile']);
      shell.start('home');
      expect(shell.moveTo('social'), isTrue, reason: 'the added tab is a tab like the others, though no feature registered it');
      expect(shell.moveTo('audio'), isTrue);
      expect(calls, ['enter home', 'leave home', 'enter social', 'leave social', 'enter audio']);
      expect(shell.indexIn(shell.tabs), 1);
    });

    test('an added tab whose isAvailable says no is not in the bar, and with no look adding any the bar is the registered one', () {
      bar([tab('home', 0), tab('profile', 100)]);
      expect(NavTabShell(extra: [tab('social', 6, isAvailable: () => false)]).tabs.map((t) => t.id), ['home', 'profile']);
      expect(NavTabShell().tabs.map((t) => t.id), ['home', 'profile']);
    });
    test('an added tab whose feature is closed is not in the bar (the switch of its feature, like a registered tab)', () {
      bar([tab('home', 0), tab('profile', 100)]);
      AppFeatures.applyFromJson({'voice_rooms': {'enabled': false}, 'chat': {'enabled': true}});
      final shell = NavTabShell(extra: [tab('audio', 3, feature: 'voice_rooms'), tab('social', 6, feature: 'chat')]);
      expect(shell.tabs.map((t) => t.id), ['home', 'social', 'profile']);
      AppFeatures.applyFromJson({'voice_rooms': {'enabled': true}, 'chat': {'enabled': true}});
      expect(shell.tabs.map((t) => t.id), ['home', 'audio', 'social', 'profile']);
    });

  });

}
