import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// No text may reach the screen outside the translation system: every key has Arabic on the server and no literal is hardcoded.
/// The rules live in tools/i18n_coverage.py. It reads the backend checkout named by I18N_SERVER_REPO (skipped when unset).
/// The base and the profile must be zero; every other feature may only go down from test/architecture/i18n_coverage_baseline.json.
final String? _server = Platform.environment['I18N_SERVER_REPO'];

/// The guard reads the whole of lib (the names that get `.tr()` are learnt from every file), so one run takes tens of seconds.
const _timeout = Timeout(Duration(minutes: 2));

/// A probe is never written into lib (the other architecture tests, running in parallel processes with -j, list lib and read every file they find: one
/// deleted between the two crashes them). It is written in this test's own temp dir and handed to the tool in GUARD_EXTRA_ROOT, which reads its *.dart files
/// as part of the base (and of lib, for the keys they declare) for that one run.
Directory _probeDir() {
  final dir = Directory.systemTemp.createTempSync('i18n_coverage_probe_');
  addTearDown(() {
    if (dir.existsSync()) dir.deleteSync(recursive: true);
  });
  return dir;
}

Future<ProcessResult> _guard(List<String> args, {Directory? extraRoot}) async {
  for (final py in const ['python3', 'python', 'py']) {
    try {
      return await Process.run(py, ['tools/i18n_coverage.py', '--server-repo', _server!, ...args], stdoutEncoding: utf8, environment: {if (extraRoot != null) 'GUARD_EXTRA_ROOT': extraRoot.path});
    } on ProcessException {
      continue;
    }
  }
  throw StateError('no python on the PATH');
}

List<String> _found(ProcessResult r) {
  final out = (r.stdout as String).trim();
  // a crash of the tool prints nothing on stdout: say what it wrote on stderr instead of a FormatException
  if (out.isEmpty) fail('tools/i18n_coverage.py crashed (exit ${r.exitCode}): ${r.stderr}');
  return (jsonDecode(out) as List).map((e) => '${e['file']}:${e['line']} ${e['rule']} ${e['message']}').toList().cast<String>();
}

void main() {
  test('the one text written in the code: the two sentences of the boot screen, in its file, nowhere else', () {
    // The boot screen shows before the phone has any translation from the server, so its offline sentence cannot be a key. These
    // lines are the only `i18n-ok` the base may carry for it, same as the two colour lines of core_no_fixed_colors_test.
    const bootScreen = 'lib/src/core/boot/boot_screen.dart';
    const sentences = ['الإنترنت واقف أو ضعيف', 'Internet is off or weak'];
    final allowed = [
      "static const Map<String, String> offlineSentences = {'ar': '${sentences[0]}'};",
      "static const String offlineSentenceFallback = '${sentences[1]}';",
    ];
    final tagged = [
      for (final l in File(bootScreen).readAsLinesSync())
        if (l.contains('i18n-ok')) l.substring(0, l.indexOf('//')).trim(),
    ];
    expect(tagged, allowed, reason: 'the boot screen may carry these two sentences with i18n-ok, and nothing else');
    final strays = <String>[];
    var scanned = 0;
    for (final f in Directory('lib').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
      final path = f.path.replaceAll(r'\', '/');
      if (!path.endsWith('.dart') || path.endsWith(bootScreen)) continue;
      scanned++;
      final text = f.readAsStringSync();
      if (sentences.any(text.contains)) strays.add(path);
    }
    // ignore: avoid_print
    print('offline sentence scan read $scanned files');
    final dartFiles = Directory('lib').listSync(recursive: true).whereType<File>().where((f) => f.path.endsWith('.dart') && !f.uri.pathSegments.last.startsWith('zz_')).length;
    expect(scanned, greaterThan(0), reason: 'the scan must really read lib (a path that never matches reads nothing)');
    expect(scanned, dartFiles - 1, reason: 'the scan reads every file of lib but the boot screen, whatever the size of the copy (a base has fewer files than the whole app)');
    expect(strays, isEmpty, reason: 'the offline sentences live in the boot screen only; other files translate keys');
  });

  final skip = _server == null ? 'set I18N_SERVER_REPO to the backend checkout' : null;

  test('the base has no hardcoded text and no key without Arabic', () async {
    final r = await _guard(['--json']);
    expect(_found(r), isEmpty);
    expect(r.exitCode, 0);
  }, skip: skip, timeout: _timeout);

  test('the profile has no hardcoded text and no key without Arabic', () async {
    final r = await _guard(['--json', '--feature', 'profile']);
    final scope = ArchScope.fromEnvironment();
    expect(scope.mine(_found(r)), isEmpty);
    if (scope.isAll || scope.self == 'profile') expect(r.exitCode, 0);
  }, skip: skip, timeout: _timeout);

  test('no other feature or component gets worse than its recorded count', () async {
    final base = jsonDecode(File('test/architecture/i18n_coverage_baseline.json').readAsStringSync())['counts'] as Map<String, dynamic>;
    final r = await _guard(['--table']);
    final worse = <String>[];
    final better = <String>[];
    for (final line in (r.stdout as String).split('\n')) {
      final p = line.trim().split('\t');
      if (p.length < 2 || p[0] == 'TOTAL' || p[0] == 'base') continue;
      final n = int.parse(p[1]);
      final allowed = (base[p[0]] as int?) ?? 0;
      if (n > allowed) worse.add('${p[0]}: $n > $allowed');
      // a baseline above the real count is room to grow back: a missing key of that feature (the rooms one in 2026-11-10) would pass under it
      if (n < allowed) better.add('${p[0]}: $n < $allowed (lower the baseline to $n)');
    }
    expect(ArchScope.fromEnvironment().mine(worse), isEmpty);
    expect(ArchScope.fromEnvironment().paidOff(better), isEmpty);
  }, skip: skip, timeout: _timeout);

  test('a server without the Arabic of a room key fails the room feature, so room is scanned and not skipped', tags: 'monorepo-only',
      skip: Directory('lib/src/features/room').existsSync() ? false : 'room is in its own repo, not in the base', () async {
    final fake = Directory.systemTemp.createTempSync('i18n_fake_server_');
    try {
      final dir = Directory('${fake.path}/database/i18n/app')..createSync(recursive: true);
      File('${dir.path}/ar.json').writeAsStringSync(jsonEncode({'unrelated key': 'x'}), encoding: utf8);
      final r = await Process.run('python', ['tools/i18n_coverage.py', '--server-repo', fake.path, '--json', '--feature', 'room'], stdoutEncoding: utf8);
      final found = _found(r);
      expect(found.where((e) => e.contains('missing_ar')), isNotEmpty);
      expect(found.where((e) => e.startsWith('lib/src/features/room/') && e.contains('missing_ar')), isNotEmpty, reason: 'a room key without Arabic is caught');
      expect(r.exitCode, 1);
    } finally {
      fake.deleteSync(recursive: true);
    }
  }, timeout: _timeout);

  test('a probe dir that was not handed to the tool is not seen by it', () async {
    final fake = Directory.systemTemp.createTempSync('i18n_fake_server_');
    addTearDown(() {
      if (fake.existsSync()) fake.deleteSync(recursive: true);
    });
    File('${_probeDir().path}/foreign_i18n_probe.dart').writeAsStringSync("final a = Text('Zz foreign hardcoded probe');\n");
    final dir = Directory('${fake.path}/database/i18n/app')..createSync(recursive: true);
    File('${dir.path}/ar.json').writeAsStringSync(jsonEncode({'unrelated key': 'x'}), encoding: utf8);
    final r = await Process.run('python', ['tools/i18n_coverage.py', '--server-repo', fake.path, '--json'], stdoutEncoding: utf8);
    expect(_found(r).join('\n'), isNot(contains('foreign_i18n_probe')));
  }, timeout: _timeout);

  test('the guard sees a hardcoded Text, a key with no Arabic, and a key in a ternary, behind a variable, in a translated parameter', () async {
    final extra = _probeDir();
    final probe = File('${extra.path}/i18n_coverage_probe.dart');
    probe.writeAsStringSync("final a = Text('Zz hardcoded probe');\nfinal b = 'Zz probe key with no arabic'.tr();\n");
    final forms = File('${extra.path}/i18n_coverage_forms_probe.dart');
    forms.writeAsStringSync(
      'abstract final class ZzProbeStrings {\n'
      "  static const String one = 'Zz ternary probe one';\n"
      "  static const String two = 'Zz ternary probe two';\n"
      "  static const String three = 'Zz variable probe three';\n"
      "  static const String four = 'Zz argument probe four';\n"
      '}\n'
      'final a = (DateTime.now().isUtc ? ZzProbeStrings.one : ZzProbeStrings.two).tr();\n'
      'final zzLabel = DateTime.now().isUtc ? ZzProbeStrings.three : null;\n'
      'final b = zzLabel.tr();\n'
      'class ZzProbeWidget {\n'
      '  const ZzProbeWidget({required this.zzHeading});\n'
      '  final String zzHeading;\n'
      '  String get shown => zzHeading.tr();\n'
      '}\n'
      'final c = ZzProbeWidget(zzHeading: ZzProbeStrings.four);\n',
    );
    final r = await _guard(['--json'], extraRoot: extra);
    expect(r.exitCode, 1);
    final out = _found(r).join('\n');
    expect(out, contains('raw_text'));
    expect(out, contains('missing_ar'));
    for (final key in const ['Zz ternary probe one', 'Zz ternary probe two', 'Zz variable probe three', 'Zz argument probe four']) {
      expect(out, contains(key));
    }
  }, skip: skip, timeout: _timeout);
}
