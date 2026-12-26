// Every animation (SVGA / VAP / alpha / mp4 / PAG) is drawn through
// `AnimatedAsset`; a player widget is built directly only inside
// features/animated_media. A new format enum is not allowed either: the
// one list of formats is `AssetKind`.
//
// A ratchet: files that already build a player directly are in the baseline
// (with their count) until their owner moves them to `AnimatedAsset`; the count
// can only go down, and a file not in the baseline can have none.

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

final _players = RegExp(r'\b(SVGAImage|CacheSvgaWidget|ShowSVGA|CachedVapWidget|CacheAlphaWidget|CacheVideoWidget|CachePagWidget|PagView)\s*\(');
final _formatEnum = RegExp(r'enum\s+(\w+)\s*\{[^}]*\bsvga\b[^}]*\}', dotAll: true);

const _home = 'lib/src/features/animated_media/';
// Format enums that already exist in features; their owners replace them with AssetKind and delete the entry.
const _knownEnums = {
  'lib/src/features/gift/gift_types.dart:ShowGiftType',
  'lib/src/features/live/engine/entrance_banner_view.dart:EntranceAssetKind',
  'lib/src/features/room/engine/entrance_banner_view.dart:EntranceAssetKind',
};

const _enumHome = 'lib/src/features/animated_media/asset_kind.dart';

String _code(String text) => text.split('\n').where((l) => !l.trimLeft().startsWith('//')).join('\n');

Map<String, int> scanPlayers(Directory root) {
  final out = <String, int>{};
  for (final f in Directory('${root.path}/lib').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
    if (!f.path.endsWith('.dart')) continue;
    final rel = f.path.substring(root.path.length + 1).replaceAll('\\', '/');
    if (rel.startsWith(_home)) continue;
    final n = _players.allMatches(_code(f.readAsStringSync())).length;
    if (n > 0) out[rel] = n;
  }
  return out;
}

List<String> scanFormatEnums(Directory root) {
  final out = <String>[];
  for (final f in Directory('${root.path}/lib').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
    if (!f.path.endsWith('.dart')) continue;
    final rel = f.path.substring(root.path.length + 1).replaceAll('\\', '/');
    if (rel == _enumHome) continue;
    for (final m in _formatEnum.allMatches(_code(f.readAsStringSync()))) {
      out.add('$rel:${m.group(1)}');
    }
  }
  return out;
}

/// A baseline line names a file of a feature folder; a checkout that does not hold that feature (a buyer who installed some of them) has nothing to compare it to.
/// A line of a folder that IS installed still fails when its file is gone.
bool _featureInstalled(String path) {
  final m = RegExp(r'^lib/src/features/([^/]+)/').firstMatch(path);
  return m == null || Directory('lib/src/features/${m.group(1)}').existsSync();
}

void main() {
  final baseline = (jsonDecode(File('test/architecture/animated_asset_single_entry_baseline.json').readAsStringSync()) as Map).map((k, v) => MapEntry(k as String, v as int));

  test('no new direct player outside features/animated_media', tags: 'look-ratchet', () {
    final now = scanPlayers(Directory.current);
    final worse = <String>[
      for (final e in now.entries)
        if (e.value > (baseline[e.key] ?? 0)) '${e.key}: ${e.value} (allowed ${baseline[e.key] ?? 0})',
    ];
    expect(ArchScope.fromEnvironment().mine(worse), isEmpty, reason: 'Draw it with AnimatedAsset.auto / AnimatedAsset instead.');
  });

  test('the baseline lists only files that still build a player', tags: 'look-ratchet', () {
    final now = scanPlayers(Directory.current);
    final stale = baseline.keys.where((k) => !now.containsKey(k) && _featureInstalled(k)).toList();
    expect(ArchScope.fromEnvironment().paidOff(stale), isEmpty, reason: 'Remove them from animated_asset_single_entry_baseline.json.');
  });

  test('no second enum of animation formats; AssetKind is the one', tags: 'monorepo-only', () {
    final found = scanFormatEnums(Directory.current).toSet();
    expect(ArchScope.fromEnvironment().mine(found.difference(_knownEnums)), isEmpty, reason: 'Use AssetKind.');
    expect(ArchScope.fromEnvironment().mine(_knownEnums.where(_featureInstalled).toSet().difference(found)), isEmpty, reason: 'Gone: remove it from _knownEnums.');
  });

  group('the scan', () {
    late Directory tmp;
    setUp(() => tmp = Directory.systemTemp.createTempSync('anim_guard'));
    tearDown(() => tmp.deleteSync(recursive: true));
    void put(String rel, String text) => File('${tmp.path}/$rel')
      ..createSync(recursive: true)
      ..writeAsStringSync(text);

    test('finds a direct player and a format enum, ignores the component and comments', () {
      put('lib/src/features/x/a.dart', 'final w = CachedVapWidget(url: u);\nfinal v = SVGAImage(c);');
      put('lib/src/features/x/b.dart', '// CacheSvgaWidget(url: u)\nfinal ok = AnimatedAsset.auto(url: u);');
      put('lib/src/features/animated_media/p.dart', 'final w = CacheSvgaWidget(url: u);');
      put('lib/src/features/x/c.dart', 'enum MyKind { svga, mp4, image }');
      put('lib/src/features/x/d.dart', 'enum Other { a, b }');
      expect(scanPlayers(tmp), {'lib/src/features/x/a.dart': 2});
      expect(scanFormatEnums(tmp), ['lib/src/features/x/c.dart:MyKind']);
    });
  });
}
