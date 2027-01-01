import 'package:general/src/features/vip/vip_assets.dart';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The level pages of the VIP centre are painted with the pictures the panel uploads for each level (backgrounds, badges), so the feature ships
/// no background of its own: its pictures are the menu icon alone.
void main() {
  /// Emad's N1 (final review 11-05): VipAssets.background_ and its picture (and its two declarations) were read by nothing after the
  /// send sheet lost its background; the store removed its twin. Every name VipAssets gives out is read by a screen, and every picture
  /// the feature declares is one of those names.
  test('every VipAssets name is read outside vip_assets.dart, and every picture the feature declares has a name', () {
    final assets = File('lib/src/features/vip/vip_assets.dart').readAsStringSync();
    final names = RegExp(r'static String (?:get )?(\w+)')
        .allMatches(assets)
        .map((m) => m.group(1)!)
        .toList();
    expect(names, isNotEmpty);

    final readers = Directory('lib')
        .listSync(recursive: true)
        .whereType<File>()
        .where((f) => f.path.endsWith('.dart') && !f.path.replaceAll('\\', '/').endsWith('vip/vip_assets.dart'))
        .map((f) => f.readAsStringSync())
        .join('\n');
    for (final name in names) {
      expect(readers.contains('VipAssets.$name'), isTrue, reason: 'VipAssets.$name is read by nothing');
    }

    final declared = RegExp(r'^\s*-\s*(\S+)', multiLine: true)
        .allMatches(File('lib/src/features/vip/assets.yaml').readAsStringSync())
        .map((m) => m.group(1)!)
        .where((p) => p.contains('/'))
        .toList();
    for (final path in declared) {
      final named = assets.contains('"$path"');
      expect(named, isTrue, reason: '$path is declared and no VipAssets name gives it out');
      expect(File(path).existsSync(), isTrue, reason: '$path is declared and is not on disk');
    }
  });
}