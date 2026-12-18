// A medal never plays its sound, except on the card a tap on it opens. The feature draws a medal by `MedalArt` (always silent) and nothing else;
// the one named place with sound is `MedalDetailArt`, used by the card `showMedalDescription` only. This reads the sources of the medals features
// (achievement and room_medals) and fails on any other way to draw: a player or `AnimatedAsset` outside medal_art.dart, a `muted: false`, a
// `sound: true` or a `MedalDetailArt(` outside the card.
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

const _dirs = ['lib/src/features/achievement', 'lib/src/features/room_medals'];
const _artFile = 'lib/src/features/achievement/medal_art.dart';
const _face = 'lib/src/features/achievement/view/widgets/medal_face.dart';
const _card = 'lib/src/features/achievement/view/components/medal_description_dialog.dart';

final _draws = RegExp(r'\b(AnimatedAsset|SVGAImage|CacheSvgaWidget|ShowSVGA|CachedVapWidget|CacheAlphaWidget|CacheVideoWidget|CachePagWidget|PagView|VideoPlayer|AudioPlayer)\b');

String _code(String text) => text.split('\n').where((l) => !l.trimLeft().startsWith('//')).join('\n');

Map<String, String> _sources() => {
      for (final d in _dirs)
        for (final f in Directory(d).listSync(recursive: true).whereType<File>().where((f) => f.path.endsWith('.dart')))
          f.path.replaceAll('\\', '/'): _code(f.readAsStringSync()),
    };

List<String> offenders(Map<String, String> sources) {
  final out = <String>[];
  sources.forEach((path, code) {
    if (path != _artFile) {
      // The card's backdrop (a bundled picture, not a medal) is the one player the card may build.
      final drawn = path == _card ? code.replaceAll('ShowSVGA', '') : code;
      if (_draws.hasMatch(drawn)) out.add('$path draws a medal without MedalArt');
      if (code.contains('MedalDetailArt(') && path != _face) out.add('$path uses MedalDetailArt');
      if (RegExp(r'muted:\s*false').hasMatch(code)) out.add('$path says muted: false');
    }
    if (RegExp(r'sound:\s*true').hasMatch(code) && path != _card) out.add('$path turns a medal sound on');
  });
  final art = sources[_artFile] ?? '';
  final i = art.indexOf('class MedalDetailArt');
  final silent = i < 0 ? art : art.substring(0, i);
  if (!silent.contains('muted: true') || silent.contains('muted: false')) out.add('MedalArt is not always muted');
  return out;
}

// The medals features live in their own repos: their own files are checked there, the base keeps the outside guard.
final _hasMedals = Directory('lib/src/features/achievement').existsSync();
final Object _skipMedals = _hasMedals ? false : 'the medals features are in their own repos, not in the base';

void main() {
  outsideMain();

  test('a medal is drawn only by MedalArt (silent); the card a tap opens is the one place with sound', tags: 'monorepo-only', skip: _skipMedals, () {
    expect(offenders(_sources()), isEmpty);
  });

  test('the guard sees a bad draw: a player built straight, and a sound turned on elsewhere', tags: 'monorepo-only', skip: _skipMedals, () {
    final bad = {
      _artFile: _sources()[_artFile]!,
      'lib/src/features/room_medals/zz.dart': 'CacheSvgaWidget(url: x)',
      'lib/src/features/achievement/zz2.dart': 'MedalFace(sound: true)',
      'lib/src/features/achievement/zz3.dart': 'AnimatedAsset.auto(muted: false)',
    };
    expect(offenders(bad), hasLength(4));
  });
}

// ---- the rest of lib: a medal drawn by any other feature or by the base -------------------------------------------------------------------
// A file that reads a medal source (`achievement_images`, `achievementImages`, `dataAchievement`, a medal widget) must draw it by a silent path:
// `MedalArt`, `ImageViewWidget` (silent in the base) or `AnimatedAsset` with `muted: true`. A player built straight, or `muted: false`, fails.
// The paths still waiting for their owner are named here, each with who owns it; a path leaves when its owner fixes it (a path that no longer
// offends must leave too, so the list only goes down).
const _skipDirs = ['lib/src/features/achievement/', 'lib/src/features/room_medals/', 'lib/src/features/animated_media/'];
const _imageView = 'lib/src/core/widgets/image_view_widget.dart';
// The scrolling chat list reads the medals the same way and has no source word of its own. It is named by its file name: its folder moves from
// the shared components to the feature that owns it, and this guard must hold at the old path and at the new one until the move is merged.
const _medalDrawers = ['reversible_auto_scroll_list_widget.dart'];
bool _isMedalDrawer(String path) => _medalDrawers.any((n) => path.endsWith('/$n'));
const _waiting = <String, String>{};

final _source = RegExp(r'achievement_images|achievementImages|dataAchievement|\bMedal(Face|Art|DetailArt)\b');
final _player = RegExp(r'\b(CacheSvgaWidget|CachedVapWidget|CacheAlphaWidget|ShowSVGA|CacheVideoWidget|CachePagWidget|SVGAImage|VideoPlayer|AudioPlayer)\(');
final _asset = RegExp(r'\bAnimatedAsset(\.auto)?\(');

/// the text of the call that opens at [open] (the index of its `(`), up to the matching `)`
String _call(String code, int open) {
  var depth = 0;
  for (var i = open; i < code.length; i++) {
    if (code[i] == '(') depth++;
    if (code[i] == ')' && --depth == 0) return code.substring(open, i + 1);
  }
  return code.substring(open);
}

List<String> outsideOffenders(Map<String, String> sources, {Map<String, String> waiting = const {}}) {
  final out = <String>[];
  sources.forEach((path, code) {
    if (_skipDirs.any(path.startsWith) || path == _imageView) return;
    if (!_source.hasMatch(code) && !_isMedalDrawer(path)) return;
    final bad = <String>[];
    if (_player.hasMatch(code)) bad.add('builds a player straight');
    for (final m in _asset.allMatches(code)) {
      final call = _call(code, m.end - 1);
      // a picture bundled in the app (`assetPath:`, no `url:`) is not a medal
      if (call.contains('assetPath:') && !call.contains('url:')) continue;
      if (!RegExp(r'muted:\s*true').hasMatch(call)) bad.add('AnimatedAsset without muted: true');
    }
    if (RegExp(r'muted:\s*false').hasMatch(code)) bad.add('says muted: false');
    if (RegExp(r'sound:\s*true').hasMatch(code)) bad.add('turns a sound on');
    if (bad.isNotEmpty && !waiting.containsKey(path)) out.add('$path: ${bad.toSet().join(', ')}');
    if (bad.isEmpty && waiting.containsKey(path)) out.add('$path is clean now, take it off the waiting list');
  });
  return out;
}

/// the base's ImageViewWidget draws a medal by its path (a rank podium, the room card): its animated pictures are always silent
List<String> imageViewOffenders(String code) {
  final out = <String>[];
  final calls = _asset.allMatches(code).toList();
  if (calls.isEmpty) out.add('ImageViewWidget no longer draws by AnimatedAsset');
  for (final m in calls) {
    if (!RegExp(r'muted:\s*true').hasMatch(_call(code, m.end - 1))) out.add('ImageViewWidget draws an AnimatedAsset without muted: true');
  }
  if (RegExp(r'muted:\s*false').hasMatch(code)) out.add('ImageViewWidget says muted: false');
  return out;
}

Map<String, String> _libSources() => {
      for (final f in Directory('lib').listSync(recursive: true).whereType<File>().where((f) => f.path.endsWith('.dart')))
        f.path.replaceAll('\\', '/'): _code(f.readAsStringSync()),
    };

void outsideMain() {
  test('every other medal in lib is drawn by a silent path (the waiting list names who still owes it)', () {
    expect(ArchScope.fromEnvironment().mine(outsideOffenders(_libSources(), waiting: _waiting)), isEmpty);
  });

  test('ImageViewWidget (the base) is always silent', () {
    expect(imageViewOffenders(_libSources()[_imageView]!), isEmpty);
  });

  test('the outside guard sees a bad draw: a player, an unmuted AnimatedAsset, a muted-false, and a stale waiting entry', () {
    final bad = {
      'lib/src/features/x/a.dart': 'final m = user.dataAchievement; CacheSvgaWidget(url: m)',
      'lib/src/features/x/b.dart': 'final m = user.achievementImages; AnimatedAsset.auto(url: m, size: 4)',
      'lib/src/features/x/c.dart': 'final m = achievement_images; AnimatedAsset.auto(url: m, muted: false)',
      'lib/src/features/x/d.dart': 'final m = achievementImages; MedalArt(url: m)',
      'lib/src/features/x/e.dart': 'final m = achievementImages; ImageViewWidget(url: m)',
    };
    expect(outsideOffenders(bad, waiting: {'lib/src/features/x/d.dart': 'someone'}), hasLength(4));
    expect(imageViewOffenders('AnimatedAsset(kind: k, request: AnimatedAssetRequest(url: u))'), isNotEmpty);
    expect(imageViewOffenders('AnimatedAsset(kind: k, request: AnimatedAssetRequest(url: u, muted: true))'), isEmpty);
  });

  test('the scrolling chat list is judged at the old shared path and at the feature path, by its file name', () {
    const draws = 'AnimatedAsset.auto(url: u, size: 4)';
    for (final path in [
      'lib/src/components/stream_old/reversible_auto_scroll_list_widget.dart',
      'lib/src/features/room/view/reversible_auto_scroll_list_widget.dart',
    ]) {
      expect(outsideOffenders({path: draws}), hasLength(1), reason: path);
      expect(outsideOffenders({path: 'AnimatedAsset.auto(url: u, muted: true)'}), isEmpty, reason: path);
    }
    expect(outsideOffenders({'lib/src/features/room/view/other_list_widget.dart': draws}), isEmpty);
  });
}
