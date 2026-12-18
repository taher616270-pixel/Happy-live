import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// A route name that a feature tells (`static String? get x => Places.read<String>(...)`) is null when that feature is not in the build. A route with no
/// name (the exit panel, a dialog) has a null name too, so `route.settings.name == thatName` is TRUE for it and a `popUntil` stopped on the first route
/// of a build without the live feature: the room was never closed.
///
/// So such a name is compared only after a `!= null` on the other side, in the same expression: `name != null && name == livesPage`. The getters are
/// found by their shape (nothing is listed here), and so are the variables that copy them.

/// The nullable route-name getters declared in [sources].
Set<String> nullableRouteNames(Iterable<String> sources) {
  final getter = RegExp(r'String\?\s+get\s+(\w+)\s*=>\s*Places\.read<String>');
  return {
    for (final s in sources)
      for (final m in getter.allMatches(s)) m.group(1)!,
  };
}

/// The unguarded comparisons of one file's [source] against the [names] (and against the variables of this file that copy one of them).
List<String> unguardedRouteNameCompares(String source, Set<String> names) {
  final all = {...names};
  final alias = RegExp(r'(?:final|var)\s+(?:String\??\s+)?(\w+)\s*=\s*(?:\w+\.)?(\w+)\s*;');
  for (final m in alias.allMatches(source)) {
    if (names.contains(m.group(2))) all.add(m.group(1)!);
  }
  if (all.isEmpty) return const [];
  final alt = all.join('|');
  final right = RegExp(r'(==|!=)\s*(?:\w+\.)?(' + alt + r')\b');
  final left = RegExp(r'\b(?:\w+\.)?(' + alt + r')\s*(==|!=)');
  final found = <String>[];
  final lines = source.split('\n');
  for (var i = 0; i < lines.length; i++) {
    final line = lines[i];
    final code = line.contains('//') ? line.substring(0, line.indexOf('//')) : line;
    if (code.trimLeft().startsWith('///')) continue;
    for (final re in [right, left]) {
      for (final m in re.allMatches(code)) {
        // `x == null` asks whether the name is told at all: that is the check itself
        if (re == left && RegExp(r'^\s*null').hasMatch(code.substring(m.end))) continue;
        // the expression so far: this line up to the match, and the line before it when this one continues it
        final before = code.substring(0, m.start);
        final previous = i > 0 && !before.contains(';') ? lines[i - 1] : '';
        final window = '$previous\n$before';
        if (!window.contains('!= null')) found.add('${i + 1}: ${line.trim()}');
      }
    }
  }
  return found;
}

void main() {
  final lib = Directory('lib');
  final files = lib.listSync(recursive: true).whereType<File>().where((f) => f.path.endsWith('.dart')).toList();
  final sources = {for (final f in files) f.path: f.readAsStringSync()};

  test('the route names that a feature tells are found (the live feature tells two)', tags: 'monorepo-only',
      skip: Directory('lib/src/features/live').existsSync() || Directory('lib/src/features/room').existsSync() ? false : 'the live feature is in its own repo, not in the base', () {
    final names = nullableRouteNames(sources.values);
    expect(names, containsAll(['streamsPage', 'streamScreen']));
  });

  test('no route name is compared with a name a feature may not tell, unless the name was checked for null first', () {
    final names = nullableRouteNames(sources.values);
    final bad = <String>[];
    sources.forEach((path, source) {
      for (final hit in unguardedRouteNameCompares(source, names)) {
        bad.add('${path.replaceAll(r'\', '/')}:$hit');
      }
    });
    expect(bad, isEmpty, reason: 'compare as `name != null && name == x`: a route with no name is null, and null == null');
  });

  group('the guard sees the old code of the exit panel', () {
    const names = {'streamsPage', 'streamScreen'};

    test('the old predicate (a route name equal to the lives page, no null check)', () {
      const old = '''
      final stop = route.settings.name == RoomRoutes.streamsPage ||
          route.settings.name == Routes.layout ||
          route.isFirst;
''';
      expect(unguardedRouteNameCompares(old, names), hasLength(1));
    });

    test('the old replace condition (the stop name unequal to the lives page, no null check)', () {
      const old = '  if (stack.isActive && stoppedAt != Routes.layout && stoppedAt != RoomRoutes.streamsPage) {';
      expect(unguardedRouteNameCompares(old, names), hasLength(1));
    });

    test('a variable that copies the name is the same name', () {
      const old = '''
  final streamsPage = RoomRoutes.streamsPage;
  Navigator.popUntil(c, (route) => route.settings.name == streamsPage);
''';
      expect(unguardedRouteNameCompares(old, const {'streamsPage'}), hasLength(1));
    });

    test('the fixed predicate and the checked ones pass', () {
      const fixed = '''
  final streamsPage = RoomRoutes.streamsPage;
      final stop = (name != null && name == streamsPage) || name == Routes.layout || route.isFirst;
  final stoppedAtLivesPage = stoppedAt != null && stoppedAt == streamsPage;
  name != null && (name == roomScreen || name == streamScreen);
''';
      expect(unguardedRouteNameCompares(fixed, names), isEmpty);
    });

    test('a comparison with null is not a comparison with the name', () {
      expect(unguardedRouteNameCompares('  if (RoomRoutes.streamsPage == null) return;', names), isEmpty);
    });
  });
}
