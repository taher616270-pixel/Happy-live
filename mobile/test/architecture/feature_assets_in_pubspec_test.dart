import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';
import 'switched_off.dart';

/// Every picture a feature lists in its `assets.yaml` is listed in the app's `pubspec.yaml` (as the file, or as a folder that holds it), and exists on disk. The features' lists are only what `tools/apply-features.sh`
/// copies into the pubspec: a file in a list and not in the pubspec is not in the built app, and an `Image.asset` of it draws its fallback (or nothing) while every test, which loads the files from the folder, stays green.
/// That is how the pictures of two themes were left out of a build (2026-11-24).
///
/// Mutation: remove one line of a feature's assets from `pubspec.yaml` (or add a path to an `assets.yaml` and not to the pubspec) and the first test names it.
void main() {
  final pubspec = File('pubspec.yaml').readAsStringSync().replaceAll('\r\n', '\n');
  final listed = <String>{
    for (final m in RegExp(r'^\s+-\s+(lib/[^\s#]+|assets/[^\s#]+)\s*$', multiLine: true).allMatches(pubspec)) m.group(1)!,
  };

  bool inPubspec(String path) => listed.contains(path) || listed.any((p) => p.endsWith('/') && path.startsWith(p));

  final featureLists = [
    for (final f in Directory('lib/src').listSync(recursive: true).whereType<File>())
      if (f.uri.pathSegments.last == 'assets.yaml') f,
  ];

  // the pictures of a feature that is off leave the pubspec with it, its folder stays
  final off = switchedOff();

  test('the scan sees the feature lists and the pubspec', tags: 'monorepo-only', () {
    // The features' own folders are their own repos now: the base holds few lists (or none), so only the pubspec side is held to a size.
    expect(listed.length, greaterThan(0));
  });

  test('every asset a feature lists is in the pubspec', () {
    final missing = <String>[];
    for (final file in featureLists) {
      if (off(file.path)) continue;
      for (final m in RegExp(r'^\s+-\s+(\S+)\s*$', multiLine: true).allMatches(file.readAsStringSync().replaceAll('\r\n', '\n'))) {
        final path = m.group(1)!;
        if (!inPubspec(path)) missing.add('${file.path.replaceAll(r'\', '/')}: $path');
      }
    }
    expect(ArchScope.fromEnvironment().mine(missing), isEmpty, reason: 'listed by the feature, not in pubspec.yaml: the built app would not carry it (run tools/apply-features.sh or add the line)');
  });

  test('every asset a feature lists exists on disk', () {
    final gone = <String>[];
    for (final file in featureLists) {
      for (final m in RegExp(r'^\s+-\s+(\S+)\s*$', multiLine: true).allMatches(file.readAsStringSync().replaceAll('\r\n', '\n'))) {
        final path = m.group(1)!;
        final exists = path.endsWith('/') ? Directory(path).existsSync() : File(path).existsSync();
        if (!exists) gone.add('${file.path.replaceAll(r'\', '/')}: $path');
      }
    }
    expect(ArchScope.fromEnvironment().mine(gone), isEmpty);
  });

  test('a feature with no assets.yaml (layout, setting...) has every file of its assets folder in the pubspec too', () {
    final withList = {for (final f in featureLists) f.parent.path.replaceAll(r'\', '/')};
    final missing = <String>[];
    for (final dir in Directory('lib/src').listSync(recursive: true).whereType<Directory>()) {
      final path = dir.path.replaceAll(r'\', '/');
      if (!path.endsWith('/assets')) continue;
      final owner = path.substring(0, path.length - '/assets'.length);
      if (withList.contains(owner) || off(path)) continue;
      for (final file in dir.listSync(recursive: true).whereType<File>()) {
        final name = file.path.replaceAll(r'\', '/');
        if (name.endsWith('.gitkeep') || name.endsWith('.md')) continue;
        if (!inPubspec(name)) missing.add(name);
      }
    }
    expect(ArchScope.fromEnvironment().mine(missing), isEmpty, reason: 'a file of a feature that has no assets.yaml and is not in pubspec.yaml: the built app would not carry it');
  });
}
