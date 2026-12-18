import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';
import 'package:general/src/app_modules.dart';
import 'package:general/src/core/base/look.dart';
import 'package:get_it/get_it.dart';
import 'package:hive/hive.dart';
import '../support/settle_cache_spaces.dart';

/// The old way of choosing a look is gone, with no tail left. A look is chosen by the active theme alone (a look per page,
/// `Look.of(point)`); nothing reads a variant name, a registry of themes or a token set of a theme. This keeps it gone:
///   * no file of `lib`, `test` or `tools` (dart, json, yaml, md; this one aside) names the old variant values, the stored variant key, the old registry or the old token set;
///   * the add-on folders of the old looks do not exist;
///   * a server with no theme on (or the themes switch closed) draws every page of every feature in its own default look.
///
/// The words are written in pieces so that this file does not name them itself.
final List<RegExp> _gone = [
  RegExp('theme' '[ _-]?[123]', caseSensitive: false),
  RegExp('new' '_?' 'theme', caseSensitive: false),
  RegExp('theme' '_mico'),
  RegExp('app' '_ui_' 'variant'),
  RegExp('app' 'Ui' 'Variant'),
  RegExp('AppStyle' 'Tokens'),
  RegExp('theme' 'Registry'),
  RegExp('Theme' 'Registration'),
  RegExp('register' 'UiVariant'),
  RegExp('extra' 'Themes'),
];

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('no file of lib or test names the old way of choosing a look', () {
    const self = 'test/architecture/no_old_theme_mechanism_test.dart';
    final hits = <String>[];
    for (final root in ['lib', 'test', 'tools']) {
      for (final f in Directory(root).listSync(recursive: true).whereType<File>()) {
        final path = f.path.replaceAll(r'\', '/');
        if (path.endsWith(self) || !RegExp(r'\.(dart|json|yaml|md)$').hasMatch(path)) continue;
        final text = f.readAsStringSync();
        for (final g in _gone) {
          if (g.hasMatch(text)) {
            hits.add('$path: ${g.pattern}');
            break;
          }
        }
      }
    }
    expect(ArchScope.fromEnvironment().mine(hits), isEmpty, reason: 'a theme is a look per page chosen by the server; no variant, registry or token set of a theme may come back');
  });

  test('the folders of the old looks and their registry do not exist', () {
    for (final gone in [
      'lib/src/features/themes/theme1',
      'lib/src/features/themes/theme2',
      'lib/src/features/themes/theme3',
      'lib/src/features/ui_theme/theme_registry.dart',
      'lib/src/features/ui_theme/app_theme.dart',
      'lib/src/core/constants/theme/app_style_tokens.dart',
    ]) {
      expect(FileSystemEntity.typeSync(gone), FileSystemEntityType.notFound, reason: gone);
    }
  });

  test('the themes feature keeps no dead strings and no dead colour helper', tags: 'monorepo-only',
      skip: Directory('lib/src/features/themes').existsSync() ? false : 'the themes feature is in its own repo, not in the base', () {
    expect(File('lib/src/features/themes/themes_strings.dart').existsSync(), isFalse, reason: 'its strings were read by nobody');
    final colors = File('lib/src/features/themes/themes_colors.dart').readAsStringSync();
    expect(colors.contains('Color get signal'), isFalse, reason: 'ThemesColors.signal was read by nobody (AppRole.signal is the role)');
    expect(colors.contains('ctaRamp'), isTrue, reason: 'the one helper that is read stays');
  });

  test('with no theme on, or the themes switch closed, every point of every feature draws its own default look', () async {
    final hive = Directory.systemTemp.createTempSync('no_theme_hive');
    addTearDown(() async {
      // A CacheSpace opens its own box without being awaited (its constructor); a box that is still opening, or open, would make the folder go
      // away under it (PathNotFoundException "failed after it had already completed", or a locked file on Windows).
      await settleCacheSpaces();
      await Hive.close();
      try {
        hive.deleteSync(recursive: true);
      } catch (_) {}
    });
    Hive.init(hive.path);
    final container = GetIt.asNewInstance()..allowReassignment = true;
    lookRegistry.clear();
    for (final module in appModules) {
      module.registerDependencies(container);
    }
    final points = {for (final e in lookRegistry.all) e.point};
    expect(points, isNotEmpty, reason: 'the modules registered no look: the check proves nothing');
    final everyLook = {for (final e in lookRegistry.all) e.point: e.look};

    Look.reset();
    Look.apply(const {});
    for (final p in points) {
      expect(Look.idOf(p), isNull, reason: 'no theme on: $p draws its default');
    }

    Look.apply(everyLook);
    Look.isOpen = () => false;
    for (final p in points) {
      expect(Look.idOf(p), isNull, reason: 'the themes switch is closed: $p draws its default');
    }
    Look.reset();
  }, timeout: const Timeout(Duration(minutes: 3)));
}
