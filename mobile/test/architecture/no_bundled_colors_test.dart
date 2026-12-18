import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// There is no initial value for the colours in the app. The panel's colours are the default, so there
/// are always colours, but the app itself holds none in its code. The server carries the default (its own `panel-colors.json`); a phone
/// gets the colours from the panel, keeps the last answer, and waits behind the boot screen when it has neither.
///
/// So nothing may bring a bundled palette back, under any name, and nothing may paint with a role before the colours are on the phone.
void main() {
  String code(String line) {
    final i = line.indexOf('//');
    return i < 0 ? line : line.substring(0, i);
  }

  String codeOf(String path) => File(path).readAsLinesSync().map(code).join('\n');

  final hexString = RegExp(r'"#[0-9A-Fa-f]{6,8}"');
  final roleRead = RegExp(r'\b(AppRole|ColorManager|PanelColors\.of|PanelPalette|AppPalette|AppLook|Theme\.of|ThemeData)\b');

  group('no palette is bundled with the app', () {
    test('the file is gone, from the folder and from the pubspec', () {
      expect(File('assets/config/panel_colors.json').existsSync(), isFalse);
      expect(Directory('assets/config').existsSync(), isFalse, reason: 'no folder is kept for a colours file');
      final pubspec = File('pubspec.yaml').readAsStringSync();
      expect(pubspec, isNot(contains('panel_colors')));
      expect(pubspec, isNot(contains('assets/config')));
    });

    test('no JSON under assets/ or lib/ holds a palette, under any name', () {
      final suspects = <String>[];
      for (final root in ['assets', 'lib']) {
        for (final f in Directory(root).listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
          if (!f.path.endsWith('.json')) continue;
          final colours = hexString.allMatches(f.readAsStringSync()).length;
          if (colours >= 8) suspects.add('${f.path.replaceAll(r'\', '/')} ($colours colours)');
        }
      }
      expect(suspects, isEmpty, reason: 'the panel is the only source of the colours; a phone with none waits for the panel');
    });

    test('nothing reads a colours file from the bundle, and the tool that wrote one is gone', () {
      final panelColors = codeOf('lib/src/core/ui/panel_colors.dart');
      for (final word in ['rootBundle', 'loadString', 'loadBundled', 'assetPath']) {
        expect(panelColors, isNot(contains(word)), reason: 'PanelColors holds the last panel answer, nothing from the build');
      }
      expect(codeOf('lib/main.dart'), isNot(contains('loadBundled')));
      expect(File('tools/set_panel_colors.py').existsSync(), isFalse);
      expect(File('tools/test_set_panel_colors.py').existsSync(), isFalse);
      expect(File('tools/README.md').readAsStringSync(), isNot(contains('panel_colors.json')));
    });
  });

  group('nothing paints with a role before the colours are on the phone', () {
    test('main(): the cache is restored, then the gate, then the first real screen; no role is read on the way', () {
      final main = codeOf('lib/main.dart');
      final restore = main.indexOf('PanelColors.restoreCached()');
      final gate = main.indexOf('AppBoot.gate(');
      final app = main.indexOf('AppGoApp()');
      expect([restore, gate, app], everyElement(greaterThan(-1)), reason: 'main restores the cache, opens the gate and builds the app');
      expect(restore, lessThan(gate), reason: 'the cache is read before the gate asks whether the colours are there');
      expect(gate, lessThan(app));
      expect('PanelColors.restoreCached()'.allMatches(main).length, 1);

      final runs = RegExp(r'\brunApp\b').allMatches(main).map((m) => m.start).toList();
      expect(runs.length, 2, reason: 'the boot screen goes up through the gate, the app once after it');
      expect(runs.first, greaterThan(gate), reason: 'the gate is handed runApp for the boot screen');
      expect(runs.first, lessThan(gate + 80));
      expect(runs.last, greaterThan(gate + 80), reason: 'no screen but the boot screen goes up before the gate has opened');

      expect(roleRead.allMatches(main.substring(0, gate)).map((m) => m.group(0)).toList(), isEmpty,
          reason: 'everything main() runs before the gate paints nothing and reads no role');
    });

    test('what runs before the colours arrive reads none: the look, the boot, an error screen', () {
      expect(codeOf('lib/src/core/theme/app_theme_mode.dart'), isNot(contains(RegExp(r'PanelColors|AppRole|ColorManager'))));
      expect(codeOf('lib/src/core/boot/app_boot.dart'), isNot(contains(roleRead)));

      final errorScreens = <String>[];
      for (final f in Directory('lib').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
        if (!f.path.endsWith('.dart')) continue;
        if (RegExp(r'\bErrorWidget\.builder\b').hasMatch(codeOf(f.path))) errorScreens.add(f.path.replaceAll(r'\', '/'));
      }
      for (final path in errorScreens) {
        expect(codeOf(path), isNot(contains(roleRead)), reason: '$path sets ErrorWidget.builder, which can show before any colour has arrived');
      }
    });
  });

  group('the app names no colour for its notifications', () {
    // The tint of a push the system draws itself is the server's (`android.notification.color`, the panel's primary); a notification the
    // app draws takes the primary on the phone (test/core/notification_accent_test.dart). The glyph stays: it is a shape, not a colour.
    const gone = ['default_notification_color', 'ic_stat_notification_color', 'stat_icon_colors', 'stat-icon-color', 'STAT_COLOR'];

    test('the manifest sets no tint, and the colour resource is gone', () {
      final manifest = File('android/app/src/main/AndroidManifest.xml').readAsStringSync();
      expect(manifest, isNot(contains('default_notification_color')));
      expect(manifest, contains('default_notification_icon'), reason: 'the glyph stays');
      expect(File('android/app/src/main/res/values/stat_icon_colors.xml').existsSync(), isFalse);
    });

    test('nothing under android/ or tools/ names the tint any more, and the identity tool writes no colour file', () {
      final named = <String>[];
      for (final root in ['android/app/src/main', 'tools']) {
        for (final f in Directory(root).listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
          final path = f.path.replaceAll(r'\', '/');
          if (!RegExp(r'\.(xml|kt|java|sh|py|md|gradle|yaml)$').hasMatch(path)) continue;
          final text = f.readAsStringSync();
          for (final word in gone) {
            if (text.contains(word)) named.add('$path: $word');
          }
        }
      }
      expect(named, isEmpty, reason: 'the notification tint is the server\'s, not the build\'s');
      expect(File('tools/apply-identity.sh').readAsStringSync(), isNot(contains('res/values/')),
          reason: 'apply-identity generates the glyph, not a colour resource');
    });
  });
}
