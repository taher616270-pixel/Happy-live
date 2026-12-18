import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/features/layout/view/base_nav_tabs.dart';
import 'package:general/src/features/layout/view/nav_tab_shell.dart';

/// The base has one tab, the menu (shown to the user as "Me"). Every other tab belongs to the feature that
/// registers it, and the shell opens on, and goes back to, the first tab of
/// the bar without knowing any of them by name. Nothing here imports a
/// feature, so this runs in a base-only install.
NavTab _tab(String id, int order) => NavTab(
      id: id,
      order: order,
      labelKey: id,
      pageBuilder: (_) => const SizedBox(),
      iconBuilder: (_, {required active}) => const SizedBox(),
    );

String _read(String path) => File(path).readAsStringSync().replaceAll('\r\n', '\n');

Iterable<File> _dartFiles(String root) => Directory(root)
    .listSync(recursive: true)
    .whereType<File>()
    .where((f) => f.path.endsWith('.dart'));

void main() {
  setUp(navTabs.clear);
  tearDown(navTabs.clear);

  test('a base-only bar holds the profile tab alone, opens on it and closes from it', () {
    navTabs.register(profileNavTab);
    final shell = NavTabShell();
    expect(shell.tabs.map((t) => t.id), [profileNavTabId]);
    expect(shell.start('anything the panel says').id, profileNavTabId);
    expect(shell.back(), isTrue);
  });

  test('with a tab ahead of the profile, the shell opens on the first tab and back returns there', () {
    navTabs.register(profileNavTab);
    navTabs.register(_tab('first', 0));
    final shell = NavTabShell();
    expect(shell.start(null).id, 'first');
    expect(shell.moveTo(profileNavTabId), isTrue);
    expect(shell.back(), isFalse);
    expect(shell.activeId, 'first');
    expect(shell.back(), isTrue);
  });

  test('a panel start key that is not in the bar opens the first tab', () {
    navTabs.register(profileNavTab);
    navTabs.register(_tab('first', 0));
    expect(NavTabShell().start('chat').id, 'first');
  });

  test('the layout module registers the profile tab only', () {
    final src = _read('lib/src/features/layout/layout_module.dart');
    expect(RegExp(r'\.register\((\w+NavTab)\)').allMatches(src).map((m) => m.group(1)),
        ['profileNavTab']);
  });

  test('no base path names a home tab, route or folder', () {
    expect(Directory('lib/src/features/home').existsSync(), isFalse);
    final bad = RegExp(r'homeNavTab|HomePage|features/home/|Routes\.home');
    final hits = <String>[];
    for (final root in [
      'lib/src/core',
      'lib/src/features/layout',
      'lib/src/features/ui_theme',
      'lib/src/features/auth',
      'lib/src/features/setting',
      'lib/src/features/user_search',
    ]) {
      for (final f in _dartFiles(root)) {
        if (bad.hasMatch(f.readAsStringSync())) hits.add(f.path);
      }
    }
    expect(hits, isEmpty);
  });

  test("the shell and the core never name a tab as the string 'home'", () {
    final quoted = RegExp(r'''['"]home['"]''');
    final hits = <String>[];
    for (final root in ['lib/src/core', 'lib/src/features/layout']) {
      for (final f in _dartFiles(root)) {
        if (quoted.hasMatch(f.readAsStringSync())) hits.add(f.path);
      }
    }
    expect(hits, isEmpty);
  });

  test('the feature list has the search folder and no home folder', () {
    final y = _read('tools/features.yaml');
    expect(y, contains('features/user_search'));
    expect(y, isNot(contains('features/home')));
  });
}
