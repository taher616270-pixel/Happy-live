import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

// tools/feature.sh install runs the architecture guards of a buyer's copy with `--exclude-tags monorepo-only`. A ratchet (a guard that reads the
// whole app: a baseline file, or a table written in the guard) fails on any copy that does not hold the whole app, by design, so the tests that
// read the baseline or the table carry the tag. Without it, the next ratchet someone adds would stop every buyer's install again (12-02: 24 guards did).
//
// A test of the monorepo is tagged where it is written: `test('...', tags: 'monorepo-only', () { ... })`. The check is on the TEST, not on the file:
// a file that tags one test and leaves another ratchet test bare is caught. A test that mentions a baseline, a ratchet or a ceiling and stays
// bare must be written in [_untaggedOk] (it runs on a base tree: the base-tree run of test/architecture proves it).
//
// feature.sh remove on the monorepo also leaves the tagged tests out; `apply_features.py --base-only` leaves out `skip-base-only` (a different tag).

const _tag = 'monorepo-only';

/// The second tag [feature.sh] leaves out: a count of how the features LOOK (kit shapes, colours, players, number formats, icon keys) held against
/// numbers of the day the base came out. A buyer's features come from the market one by one, so theirs are older or newer than those numbers, and a count
/// that is off breaks nothing in his app; it would only roll back his install (12-13: every install on base 1.1.5 with the rooms of the market). These tests
/// run in OUR runs: the CI of the base and of every feature leaves out `monorepo-only` only, and the signing runs tools/ui_kit_guard.py on the feature itself.
const _lookTag = 'look-ratchet';

/// Every test that carries [_lookTag], by its full name. A guard of money, of the network layer, of a text with no Arabic or of anything else that breaks a
/// buyer's app is never on this list: it keeps running on his copy.
const _lookRatchets = <String, List<String>>{
  'animated_asset_single_entry_test.dart': [
    r'no new direct player outside features/animated_media',
    r'the baseline lists only files that still build a player',
  ],
  'app_icons_declared_test.dart': [
    r'no new menu entry or home action without an iconKey',
    r'the baseline lists only files that still have an entry with no iconKey, with the real count',
  ],
  'colour_one_name_test.dart': [
    r'no feature or component reads an old colour name more often than its ceiling',
  ],
  'dynamic_numbers_ratchet_test.dart': [
    r'no file writes numbers by hand more often than its ceiling',
  ],
  'fixed_colors_by_folder_test.dart': [
    r'no folder holds more fixed colours than its number in the table',
  ],
  'fixed_hue_guard_test.dart': [
    r'no feature passes fixedDark: true beyond its number',
    r'only media pages read the dark roles, the others stay under their number',
    r'a warm role is read exactly as many times as the row of _warm says (more or fewer)',
    r'the light column of the panel is read only where a row of _lightColumn says why, and never more than the row',
    r'the tables name files that exist',
  ],
  'ui_kit_guard_test.dart': [
    r'no base, feature or component is off its recorded count (above it fails, below it fails until the baseline is lowered)',
  ],
};

/// Ratchets whose table is written in the guard (no baseline file): each must tag at least one test.
const _codeTableRatchets = ['fixed_colors_by_folder_test.dart', 'raw_primary_ink_test.dart'];

/// Guards read for bare ratchet tests although no baseline file or `ratchet` in the name says so.
const _alsoScanned = ['fixed_hue_guard_test.dart'];

/// Bare tests that mention a baseline, a ratchet or a ceiling and still pass on a base tree (in-memory checks of the scanner, or a count
/// the base keeps at zero). file -> the start of each test name.
const _untaggedOk = <String, List<String>>{
  'app_icons_declared_test.dart': [
    r'iconKey: null needs a written reason ("// no-icon: <reason>" in the entry) or a line with its reason in app_icons_null_key_allowed.json',
    r'a file over its baseline fails, a file inside it passes, a file not in it has none allowed',
    r'a baseline line that the code no longer needs is stale',
  ],
  'base_names_no_feature_ratchet_test.dart': [
    r'no base file gains a feature name, and no new base file carries one',
  ],
  'big_numbers_ratchet_test.dart': [
    r'no feature file reads money-like fields with more int/double reads than its ceiling',
  ],
  'coin_one_picture_test.dart': [
    r'a coin whose name does not say coin is found by its bytes and by the getter that names it',
  ],
  'colour_one_name_test.dart': [
    r'the base names a colour by AppRole only: no ColorManager, PanelColors, AppPalette or LegacyColors outside the machinery',
    r'a zone over its ceiling fails, one under it or new at 0 does not, and lowering never raises',
  ],
  'fixed_hue_guard_test.dart': [
    r'every row of _warm says what it is for',
    r'decor reads of a warm role only go down',
    r'borderline reads of a warm role only go down',
  ],
  'i18n_coverage_test.dart': [
    r'no other feature or component gets worse than its recorded count',
    r'a probe dir that was not handed to the tool is not seen by it',
  ],
  'network_layer_ratchet_test.dart': [
    r'no zone gains a raw Dio, a DioFactory use or an empty catch beyond its baseline',
    r'the base keeps no baseline for what it must not have',
    r'lowered never raises, drops zeros and keeps a zone only while it has a count',
    r'a baseline above the real count is stale, one at the real count is not',
    r'a feature whose folder is not in the tree is not stale, an installed one that dropped is',
    r'a zone that grows fails, a zone that shrinks or is new at 0 does not',
  ],
  'no_rooms_in_base_test.dart': [
    r'the base and the open features name no voice room or live stream, and the count only goes down',
    r'an install without a feature, or with fewer mentions, does not fail the guard',
  ],
  'ui_kit_guard_test.dart': [
    r'a raw gap written in the base raises its count and the ratchet catches it',
    r'a probe dir that was not handed to the guard is not seen by it',
  ],
};

final _wordChar = RegExp(r'[\w$]');
final _callStart = RegExp(r'(?<![\w.$])(test|testWidgets)\(');
final _tagArg = RegExp("tags:\\s*(\\[[^\\]]*)?'(?:$_tag|$_lookTag)'");
final _mention = RegExp(r'baseline|ratchet|ceiling|\.json', caseSensitive: false);
final _readsFile = RegExp(r'\.json');
final _declaration = RegExp(r'^(?:(?:const|final|static|late)\s+)*(?:[\w<>?,.\[\] ]+\s+)?(\w+)\s*(=|\()');

String _slashes(String path) => path.replaceAll(r'\', '/');
String _fileName(String path) => _slashes(path).split('/').last;
bool _isWord(String s, int i) => i >= 0 && i < s.length && _wordChar.hasMatch(s[i]);

int _skipBraces(String s, int i) {
  var depth = 0;
  var j = i;
  while (j < s.length) {
    final c = s[j];
    if (c == "'" || c == '"') {
      j = _skipString(s, j, false);
      continue;
    }
    if (c == '{') depth++;
    if (c == '}') {
      depth--;
      if (depth == 0) return j + 1;
    }
    j++;
  }
  return s.length;
}

int _skipString(String s, int i, bool raw) {
  final q = s[i];
  final triple = s.startsWith(q * 3, i);
  final end = triple ? q * 3 : q;
  var j = i + (triple ? 3 : 1);
  while (j < s.length) {
    final c = s[j];
    if (c == r'\' && !raw) {
      j += 2;
      continue;
    }
    if (!raw && c == r'$' && j + 1 < s.length && s[j + 1] == '{') {
      j = _skipBraces(s, j + 1);
      continue;
    }
    if (s.startsWith(end, j)) return j + end.length;
    j++;
  }
  return s.length;
}

class _Call {
  _Call(this.name, this.text, this.tagged, this.look);
  final String name;
  final String text;
  final bool tagged;

  /// The tag is [_lookTag].
  final bool look;
}

/// Reads the call whose `(` is at [open]: its text, and whether `tags:` with one of the two tags (or a list holding it) is one of ITS arguments.
_Call _readCall(String s, int open) {
  var depth = 0;
  String? tag;
  var j = open;
  var end = s.length;
  while (j < s.length) {
    final c = s[j];
    if (s.startsWith('//', j)) {
      final e = s.indexOf('\n', j);
      j = e < 0 ? s.length : e;
      continue;
    }
    if (s.startsWith('/*', j)) {
      final e = s.indexOf('*/', j + 2);
      j = e < 0 ? s.length : e + 2;
      continue;
    }
    if (c == "'" || c == '"') {
      final raw = j > 0 && s[j - 1] == 'r' && !_isWord(s, j - 2);
      j = _skipString(s, j, raw);
      continue;
    }
    if (c == '(' || c == '[' || c == '{') {
      depth++;
    } else if (c == ')' || c == ']' || c == '}') {
      depth--;
      if (depth == 0) {
        end = j + 1;
        break;
      }
    } else if (depth == 1 && c == 't' && !_isWord(s, j - 1)) {
      tag = _tagArg.matchAsPrefix(s, j)?.group(0) ?? tag;
    }
    j++;
  }
  final text = s.substring(open, end);
  final name = RegExp(r'''^\(\s*(['"])(.*?)\1''', dotAll: true).firstMatch(text)?.group(2) ?? '?';
  return _Call(name, text, tag != null, tag?.contains(_lookTag) ?? false);
}

List<_Call> _testCalls(String src) {
  final calls = <_Call>[];
  for (final m in _callStart.allMatches(src)) {
    final lineStart = src.lastIndexOf('\n', m.start) + 1;
    if (src.substring(lineStart, m.start).trim().startsWith('//')) continue;
    calls.add(_readCall(src, m.end - 1));
  }
  return calls;
}

/// Whether [src] names [_lookTag] anywhere but on a test of its own: `@Tags` on the file, or `tags:` on a group.
bool _lookTagWiderThanATest(String src) {
  final code = src.split('\n').map((l) => l.replaceFirst(RegExp(r'(^|\s)//.*$'), '')).join('\n');
  return RegExp('''['"]$_lookTag['"]''').allMatches(code).length > _testCalls(src).where((c) => c.look).length;
}

/// The names of the top-level helpers of a guard that read a json file (and the helpers that use them).
Set<String> _readers(String src) {
  final blocks = <MapEntry<String, StringBuffer>>[];
  for (final line in src.split('\n')) {
    final starts = line.isNotEmpty && !RegExp(r'^[\s})\]/]').hasMatch(line) && !line.startsWith('import') && !line.startsWith('part');
    if (starts) {
      final m = _declaration.firstMatch(line);
      blocks.add(MapEntry(m?.group(1) ?? '', StringBuffer(line)));
    } else if (blocks.isNotEmpty) {
      blocks.last.value.write('\n$line');
    }
  }
  final named = [for (final b in blocks) if (b.key.isNotEmpty && b.key != 'main') MapEntry(b.key, b.value.toString())];
  final readers = {for (final b in named) if (_readsFile.hasMatch(b.value)) b.key};
  var grew = true;
  while (grew) {
    grew = false;
    for (final b in named) {
      if (readers.contains(b.key)) continue;
      if (readers.any((r) => RegExp('\\b${RegExp.escape(r)}\\b').hasMatch(b.value))) {
        readers.add(b.key);
        grew = true;
      }
    }
  }
  return readers;
}

/// What is wrong with the guards of [dir]: a ratchet test that is not tagged monorepo-only and is not written in [allow], a baseline file no guard
/// names, a table ratchet of [codeTables] that tags nothing, and an [allow] line that matches no bare test any more.
List<String> untaggedRatchetTests(
  Directory dir, {
  Map<String, List<String>> allow = _untaggedOk,
  List<String> codeTables = _codeTableRatchets,
  List<String> alsoScan = _alsoScanned,
  String self = 'monorepo_tags_test.dart',
}) {
  final problems = <String>[];
  final files = dir.listSync().whereType<File>().where((f) => _fileName(f.path).endsWith('_test.dart') && _fileName(f.path) != self).toList();
  final texts = {for (final f in files) _fileName(f.path): f.readAsStringSync()};
  final baselines = dir.listSync().whereType<File>().map((f) => _fileName(f.path)).where((n) => n.endsWith('_baseline.json')).toList();

  for (final b in baselines) {
    if (!texts.values.any((t) => t.contains(b))) problems.add('$b: no guard in the folder names it (a baseline nobody reads)');
  }
  for (final c in codeTables) {
    final t = texts[c];
    if (t == null) {
      problems.add('$c: listed as a ratchet with its table in the code, but the file is not in the folder');
    } else if (!_testCalls(t).any((x) => x.tagged)) {
      problems.add('$c: a ratchet with its table in the code must tag the test that reads the table $_tag');
    }
  }

  final used = <String>{};
  for (final e in texts.entries) {
    final calls = _testCalls(e.value);
    final isRatchet = baselines.any(e.value.contains) ||
        calls.any((c) => c.tagged) ||
        e.key.contains('ratchet') ||
        codeTables.contains(e.key) ||
        alsoScan.contains(e.key);
    if (!isRatchet) continue;
    final readers = _readers(e.value);
    for (final c in calls) {
      if (c.tagged) continue;
      final reads = _mention.hasMatch(c.text) || readers.any((r) => RegExp('\\b${RegExp.escape(r)}\\b').hasMatch(c.text));
      if (!reads) continue;
      final line = (allow[e.key] ?? const <String>[]).where((p) => p == c.name).toList();
      if (line.isEmpty) {
        problems.add('${e.key}: "${c.name}" reads a baseline, a ceiling or a table and is not tagged $_tag (tag it, or write it in _untaggedOk if it passes on a base tree)');
      } else {
        used.add('${e.key}::${line.first}');
      }
    }
  }
  for (final e in allow.entries) {
    for (final p in e.value) {
      if (!used.contains('${e.key}::$p')) problems.add('${e.key}: _untaggedOk line "$p" matches no bare ratchet test any more (drop it)');
    }
  }
  return problems;
}

void main() {
  test('dart_test.yaml declares the two tags, and feature.sh leaves their tests out', () {
    final declared = File('dart_test.yaml').readAsStringSync().replaceAll('\r\n', '\n');
    for (final tag in [_tag, _lookTag]) {
      expect(declared, contains('\n  $tag:'));
    }
    expect(File('tools/feature.sh').readAsStringSync(), contains('flutter test --exclude-tags "$_tag || $_lookTag" '));
  });

  test('the look ratchets are the ones written in the list: no other guard stops running on a buyer copy', () {
    final tagged = <String, List<String>>{};
    final wider = <String>[];
    for (final f in Directory('test/architecture').listSync().whereType<File>()) {
      final name = _fileName(f.path);
      if (!name.endsWith('_test.dart') || name == 'monorepo_tags_test.dart') continue;
      final text = f.readAsStringSync();
      final look = [for (final c in _testCalls(text)) if (c.look) c.name];
      if (look.isNotEmpty) tagged[name] = look;
      if (_lookTagWiderThanATest(text)) wider.add(name);
    }
    expect(tagged, _lookRatchets);
    expect(wider, isEmpty, reason: 'the tag goes on one test, not on the file (@Tags) or on a group: the tests under it would leave a buyer copy with no line here');
  });

  test('the look tag on a file or on a group is caught, on a test it is not', () {
    const on = "test('a', tags: 'look-ratchet', () {});";
    expect(_lookTagWiderThanATest("void main() { // 'look-ratchet'\n  $on }"), isFalse);
    expect(_lookTagWiderThanATest("void main() { test('a', tags: ['x', 'look-ratchet'], () {}); }"), isFalse);
    expect(_lookTagWiderThanATest("@Tags(['look-ratchet'])\nvoid main() { $on }"), isTrue);
    expect(_lookTagWiderThanATest("void main() { group('g', tags: 'look-ratchet', () { test('a', () {}); }); }"), isTrue);
    expect(_lookTagWiderThanATest('void main() { group("g", tags: "look-ratchet", () { $on }); }'), isTrue);
  });

  test('every test that reads a baseline or a ratchet table is tagged monorepo-only, or written in the list of bare ones', tags: 'monorepo-only', () {
    expect(untaggedRatchetTests(Directory('test/architecture')), isEmpty, reason: 'a guard that reads the whole app fails on a buyer copy; tag the test');
  });

  group('the check itself, on a folder of its own', () {
    late Directory dir;
    setUp(() => dir = Directory.systemTemp.createTempSync('monorepo-tags'));
    tearDown(() => dir.deleteSync(recursive: true));

    List<String> check({Map<String, List<String>> allow = const {}, List<String> codeTables = const []}) =>
        untaggedRatchetTests(dir, allow: allow, codeTables: codeTables, alsoScan: const []);
    void write(String name, String text) => File('${dir.path}/$name').writeAsStringSync(text);

    test('a new ratchet with a baseline and no tag is caught, and the tag clears it', () {
      write('zz_baseline.json', '{}');
      write('zz_ratchet_test.dart', "void main() { test('x reads zz_baseline.json', () {}); }");
      expect(check(), hasLength(1));
      write('zz_ratchet_test.dart', "void main() { test('x reads zz_baseline.json', tags: 'monorepo-only', () {}); }");
      expect(check(), isEmpty);
      write('zz_ratchet_test.dart', "void main() { test('x reads zz_baseline.json', tags: ['a', 'monorepo-only'], () {}); }");
      expect(check(), isEmpty);
    });

    test('one tagged test does not cover a bare one in the same file', () {
      write('zz_baseline.json', '{}');
      write('zz_ratchet_test.dart', "void main() {\n  test('first reads zz_baseline.json', tags: 'monorepo-only', () {});\n  test('second counts against its ceiling', () {});\n}");
      expect(check(), [contains('second counts against its ceiling')]);
    });

    test('a baseline whose name differs from its guard is still caught', () {
      write('xyz_baseline.json', '{}');
      write('abc_test.dart', "void main() { test('reads it', () { File('xyz_baseline.json'); }); }");
      expect(check(), [contains('abc_test.dart')]);
    });

    test('a baseline that no guard names fails loudly instead of being skipped', () {
      write('lonely_baseline.json', '{}');
      expect(check(), [contains('lonely_baseline.json')]);
    });

    test('a ratchet whose table is in the code must tag, and must exist', () {
      write('tbl_test.dart', "void main() { test('table', () {}); }");
      expect(check(codeTables: ['tbl_test.dart']), [contains('tbl_test.dart')]);
      expect(check(codeTables: ['gone_test.dart']), [contains('gone_test.dart')]);
      write('tbl_test.dart', "void main() { test('table', tags: 'monorepo-only', () {}); }");
      expect(check(codeTables: ['tbl_test.dart']), isEmpty);
    });

    test('a bare test written in the list passes, and a line of the list that matches nothing is stale', () {
      write('zz_baseline.json', '{}');
      write('zz_ratchet_test.dart', "void main() { test('pure check of the zz_baseline.json reader', () {}); }");
      expect(check(allow: {'zz_ratchet_test.dart': ['pure check of the zz_baseline.json reader']}), isEmpty);
      expect(check(allow: {'zz_ratchet_test.dart': ['pure check of the zz_baseline.json reader', 'gone one']}), [contains('gone one')]);
    });

    test('a test whose name only starts like a name of the list is not on the list', () {
      write('zz_baseline.json', '{}');
      write('zz_ratchet_test.dart', "void main() { test('pure check of the zz_baseline.json reader, and a new one', () {}); }");
      final problems = check(allow: {'zz_ratchet_test.dart': ['pure check of the zz_baseline.json reader']});
      expect(problems.any((p) => p.contains('and a new one') && p.contains('is not tagged')), isTrue, reason: '$problems');
    });

    test('a path or a quote inside a name, a helper that reads the json, and a commented call are read right', () {
      write('zz_baseline.json', '{}');
      write(
        'zz_ratchet_test.dart',
        "const _p = 'a/zz_baseline.json';\nMap read() => File(_p).readAsStringSync();\n"
        "void main() {\n  // test('commented out reads zz_baseline.json', () {});\n"
        "  test(\"it's the (odd) name {\\\$x}\", tags: 'monorepo-only', () {});\n  test('uses the helper', () { read(); });\n}",
      );
      expect(check(), [contains('uses the helper')]);
    });
  });
}
