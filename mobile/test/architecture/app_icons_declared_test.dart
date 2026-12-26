// Every icon the admin panel can swap has a key. A menu entry or a home action that draws a picture is built with `iconKey:` (the key it is listed under in the
// panel's icon page), so the panel can replace it; AppFeatureIcon / NavBarIcon draw the upload over the bundled picture.
//
// A ratchet: the files that build a ProfileMenuEntry / HomeAction with no iconKey are in the baseline (with their count) until their owner declares the key;
// the count can only go down, and a file that is not in the baseline can have none. A key must be written as `<feature>.<place>.<name>` (lower case, digits, `_`),
// and the same key cannot be declared by two entries.

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

final _entry = RegExp(r'(?<![\w.])(ProfileMenuEntry|HomeAction)\(');
final _key = RegExp(r'''iconKey:\s*['"]([^'"]+)['"]''');
final _nullKey = RegExp(r'iconKey:\s*null\b');
final _keyShape = RegExp(r'^[a-z0-9_]+(\.[a-z0-9_]+){2,3}$');

/// Where the classes are defined (their own constructor is not a use).
const _definitions = {'lib/src/core/base/slots.dart'};

/// The marker that says why an entry has `iconKey: null`: `// no-icon: <reason>` (a reason is required) inside the construction.
final _noIcon = RegExp(r'//\s*no-icon:\s*(\S)');
const _noIconToken = '__NO_ICON_REASON__';

/// [text] without its comments, except that a `// no-icon: <reason>` comment stays as a token the scanner can see.
String _code(String text) => text.split('\n').map((l) => _noIcon.hasMatch(l) ? '$_noIconToken;' : l).where((l) => !l.trimLeft().startsWith('//')).join('\n');

/// The text of each `Name(...)` construction in [code], from the opening bracket to its closing one.
List<(String name, String body)> constructions(String code) {
  final out = <(String, String)>[];
  for (final m in _entry.allMatches(code)) {
    final before = code.substring(0, m.start).trimRight();
    if (before.endsWith('class') || before.endsWith('extends') || before.endsWith('implements')) continue;
    var depth = 0;
    var i = m.end - 1;
    for (; i < code.length; i++) {
      final c = code[i];
      if (c == '(') depth++;
      if (c == ')' && --depth == 0) break;
    }
    out.add((m.group(1)!, code.substring(m.end, i < code.length ? i : code.length)));
  }
  return out;
}

class IconScan {
  final Map<String, int> missing = {};

  /// Entries written `iconKey: null` with no `// no-icon: <reason>` next to them, by file.
  final Map<String, int> nullNoReason = {};
  final Map<String, List<String>> keys = {};
}

/// What [sources] (path -> text) declare: the entries with no iconKey, by file, and the keys, by where they are declared.
IconScan scanSources(Map<String, String> sources) {
  final out = IconScan();
  for (final e in sources.entries) {
    if (_definitions.contains(e.key)) continue;
    for (final (_, body) in constructions(_code(e.value))) {
      final key = _key.firstMatch(body)?.group(1);
      if (key == null) {
        if (!body.contains('iconKey:')) {
          out.missing[e.key] = (out.missing[e.key] ?? 0) + 1;
        } else if (_nullKey.hasMatch(body) && !body.contains(_noIconToken)) {
          out.nullNoReason[e.key] = (out.nullNoReason[e.key] ?? 0) + 1;
        }
      } else {
        (out.keys[key] ??= []).add(e.key);
      }
    }
  }
  return out;
}

IconScan scan(Directory root) => scanSources({
      for (final f in Directory('${root.path}/lib').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_')))
        if (f.path.endsWith('.dart')) f.path.substring(root.path.length + 1).replaceAll(r'\', '/'): f.readAsStringSync(),
    });

/// Files that have more entries with no iconKey than the baseline allows.
List<String> worseThanBaseline(Map<String, int> missing, Map<String, int> baseline) => [
      for (final e in missing.entries)
        if (e.value > (baseline[e.key] ?? 0)) '${e.key}: ${e.value} without iconKey (allowed ${baseline[e.key] ?? 0})',
    ];

/// Baseline lines that say more than the code now has (they should be lowered or removed).
List<String> staleBaseline(Map<String, int> missing, Map<String, int> baseline, {bool Function(String path)? installed}) => [
      for (final e in baseline.entries)
        if ((missing[e.key] ?? 0) < e.value && (installed?.call(e.key) ?? true)) '${e.key}: ${e.value} -> ${missing[e.key] ?? 0}',
    ];

/// Files with `iconKey: null` and no reason that the allow-list does not cover (file -> {count, reason}).
List<String> nullKeyWithoutReason(Map<String, int> found, Map<String, dynamic> allowed) => [
      for (final e in found.entries)
        if (e.value > ((allowed[e.key] as Map?)?['count'] as int? ?? 0)) '${e.key}: ${e.value} entry(ies) with iconKey: null and no "// no-icon: <reason>"',
    ];

/// Allow-list lines with no written reason, or that the code no longer needs.
List<String> badNullAllowList(Map<String, int> found, Map<String, dynamic> allowed) => [
      for (final e in allowed.entries)
        if (((e.value as Map)['reason'] as String? ?? '').trim().isEmpty)
          '${e.key}: no reason'
        else if ((found[e.key] ?? 0) < ((e.value as Map)['count'] as int))
          '${e.key}: allowed ${(e.value as Map)['count']}, now ${found[e.key] ?? 0} (write "// no-icon: <reason>" in the code and drop the line)',
    ];

List<String> badKeys(Iterable<String> keys) => [for (final k in keys) if (!_keyShape.hasMatch(k)) k];

List<String> declaredTwice(Map<String, List<String>> keys) => [for (final e in keys.entries) if (e.value.length > 1) '${e.key}: ${e.value.join(', ')}'];

/// A baseline line names a file of a feature folder; a checkout that does not hold that feature (a buyer who installed some of them) has nothing to compare it to.
/// A line of a folder that IS installed still fails when its file is gone.
bool _featureInstalled(String path) {
  final m = RegExp(r'^lib/src/features/([^/]+)/').firstMatch(path);
  return m == null || Directory('lib/src/features/${m.group(1)}').existsSync();
}

void main() {
  final baseline = (jsonDecode(File('test/architecture/app_icons_declared_baseline.json').readAsStringSync()) as Map).map((k, v) => MapEntry(k as String, v as int));
  final now = scan(Directory.current);
  final nullAllowed = (jsonDecode(File('test/architecture/app_icons_null_key_allowed.json').readAsStringSync()) as Map).cast<String, dynamic>();

  // UPDATE_APP_ICONS_BASELINE=1 only lowers the baseline (and writes the first one when the file is empty): it never lets a file get worse.
  if (Platform.environment['UPDATE_APP_ICONS_BASELINE'] == '1') {
    final lowered = <String, int>{
      for (final e in now.missing.entries)
        if (baseline.isEmpty || baseline.containsKey(e.key)) e.key: baseline.isEmpty ? e.value : (e.value < baseline[e.key]! ? e.value : baseline[e.key]!),
    };
    final sorted = Map.fromEntries(lowered.entries.toList()..sort((x, y) => x.key.compareTo(y.key)));
    File('test/architecture/app_icons_declared_baseline.json').writeAsStringSync('${const JsonEncoder.withIndent(' ').convert(sorted)}\n');
  }

  test('the scanner sees an entry with no iconKey and one with it', () {
    final seen = constructions("""
      ProfileMenuEntry(id: 'a', iconBuilder: (_) => Icon(Icons.add, size: f(1)), onTap: () {});
      HomeAction(id: 'b', iconKey: 'x.home.b', builder: (_) => const SizedBox());
    """);
    expect(seen.map((e) => e.$1), ['ProfileMenuEntry', 'HomeAction']);
    expect(seen[0].$2.contains('iconKey:'), isFalse);
    expect(_key.firstMatch(seen[1].$2)!.group(1), 'x.home.b');
  });

  test('no new menu entry or home action without an iconKey', tags: 'look-ratchet', () {
    expect(ArchScope.fromEnvironment().mine(worseThanBaseline(now.missing, baseline)), isEmpty, reason: 'Declare iconKey: "<feature>.menu.<name>" (or ".home.") and add it to the feature app_icons slot.');
  });

  test('the baseline lists only files that still have an entry with no iconKey, with the real count', tags: 'look-ratchet', () {
    expect(ArchScope.fromEnvironment().paidOff(staleBaseline(now.missing, baseline, installed: _featureInstalled)), isEmpty, reason: 'Lower it in app_icons_declared_baseline.json.');
  });

  test('iconKey: null needs a written reason ("// no-icon: <reason>" in the entry) or a line with its reason in app_icons_null_key_allowed.json', () {
    expect(ArchScope.fromEnvironment().mine(nullKeyWithoutReason(now.nullNoReason, nullAllowed)), isEmpty);
  });

  test('the null-key allow-list has a reason on every line and no line the code no longer needs', tags: 'monorepo-only', () {
    expect(ArchScope.fromEnvironment().mine(badNullAllowList(now.nullNoReason, nullAllowed)), isEmpty);
  });

  test('a declared key is <feature>.<place>.<name> and is declared once', () {
    expect(ArchScope.fromEnvironment().mine(badKeys(now.keys.keys), subject: (k) => now.keys[k]!.first), isEmpty, reason: 'Keys are lower case words joined by dots.');
    expect(ArchScope.fromEnvironment().mine(declaredTwice(now.keys)), isEmpty);
  });

  // The real tree declares no key yet, so the checks above would pass on an empty set; these run them on made-up sources that break each rule.
  group('on made-up sources', () {
    const aFile = 'lib/src/features/a/a_module.dart';
    const bFile = 'lib/src/features/b/b_module.dart';
    final sources = <String, String>{
      aFile: "ProfileMenuEntry(id: 'a', iconKey: 'a.menu.one', iconBuilder: f, onTap: g);\nHomeAction(id: 'b', builder: h);",
      bFile: "ProfileMenuEntry(id: 'c', iconKey: 'a.menu.one', iconBuilder: f, onTap: g);\nProfileMenuEntry(id: 'd', iconKey: 'Bad-Key', onTap: g);",
      'lib/src/core/base/slots.dart': "const HomeAction(id: 'x', builder: h);",
    };
    final seen = scanSources(sources);

    test('an entry with no iconKey is counted by file; the file that defines the class is not', () {
      expect(seen.missing, {aFile: 1});
    });

    test('a file over its baseline fails, a file inside it passes, a file not in it has none allowed', () {
      expect(worseThanBaseline(seen.missing, {}), hasLength(1));
      expect(worseThanBaseline(seen.missing, {aFile: 1}), isEmpty);
      expect(worseThanBaseline({aFile: 2}, {aFile: 1}), hasLength(1));
    });

    test('a baseline line that the code no longer needs is stale', () {
      expect(staleBaseline(seen.missing, {aFile: 2}), hasLength(1));
      expect(staleBaseline(seen.missing, {'lib/src/features/gone.dart': 1}), hasLength(1));
      expect(staleBaseline(seen.missing, {aFile: 1}), isEmpty);
    });

    test('iconKey: null passes with a no-icon reason or an allow-list line with a reason, and fails otherwise', () {
      const f = 'lib/src/features/n/n_module.dart';
      final n = scanSources({
        f: "HomeAction(id: 'a', iconKey: null, builder: h);\n"
            "HomeAction(id: 'b',\n // no-icon: a strip with no picture\n iconKey: null, builder: h);\n"
            "HomeAction(id: 'c', iconKey: null, // no-icon:   \n builder: h);",
      });
      expect(n.nullNoReason, {f: 2}, reason: 'a, and c whose reason is empty');
      expect(n.missing, isEmpty);
      expect(nullKeyWithoutReason(n.nullNoReason, {}), hasLength(1));
      expect(nullKeyWithoutReason(n.nullNoReason, {f: {'count': 2, 'reason': 'x'}}), isEmpty);
      expect(badNullAllowList(n.nullNoReason, {f: {'count': 2, 'reason': ''}}), hasLength(1));
      expect(badNullAllowList(n.nullNoReason, {f: {'count': 3, 'reason': 'x'}}), hasLength(1));
    });

    test('a key of the wrong shape and a key declared twice are found', () {
      expect(badKeys(seen.keys.keys), ['Bad-Key']);
      expect(declaredTwice(seen.keys), ['a.menu.one: $aFile, $bFile']);
      expect(badKeys(['a.menu.one', 'base.nav.slot_1.active']), isEmpty);
    });
  });
}
