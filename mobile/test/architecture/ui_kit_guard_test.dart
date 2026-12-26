import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// Nothing outside lib/src/core/ui may draw with a raw Material widget, a hex colour or a raw size. Every base, feature and component has a
/// recorded count per rule in ui_kit_guard_baseline.json that may only go down (the base is zero for the first sixteen rules). The rules live in
/// tools/ui_kit_guard.py (one place, also used per feature by feature:contract).
/// A probe is never written into lib (the other architecture tests, running in parallel processes with -j, list lib and read every file they find: a probe
/// that is deleted between the two fails them with PathNotFoundException). It is written in this test's own temp dir and handed to the tool in
/// GUARD_EXTRA_ROOT, whose *.dart files count as the base for that one run.
Future<ProcessResult> _guard(List<String> args, {Directory? extraRoot}) async {
  for (final py in const ['python3', 'python', 'py']) {
    try {
      return await Process.run(py, ['tools/ui_kit_guard.py', ...args], environment: {if (extraRoot != null) 'GUARD_EXTRA_ROOT': extraRoot.path});
    } on ProcessException {
      continue;
    }
  }
  throw StateError('no python on the PATH');
}

/// A temp dir holding one probe file, removed when the test ends.
Directory _probeDir(String name, String source) {
  final dir = Directory.systemTemp.createTempSync('ui_kit_guard_probe_');
  File('${dir.path}/$name').writeAsStringSync(source);
  addTearDown(() {
    if (dir.existsSync()) dir.deleteSync(recursive: true);
  });
  return dir;
}

void main() {
  test('the base has zero raw widgets, colours and sizes outside the kit', () async {
    final r = await _guard(['--json']);
    final found = (jsonDecode((r.stdout as String).trim()) as List).map((e) => '${e['file']}:${e['line']} ${e['rule']}').toList();
    expect(found, isEmpty);
    expect(r.exitCode, 0);
  });

  test('every rule of the guard catches its sample and lets its clean line through', () async {
    final r = await _guard(['--self-test']);
    expect(r.stdout as String, contains('0 problem(s)'));
    expect(r.exitCode, 0);
  });

  test('no base, feature or component is off its recorded count (above it fails, below it fails until the baseline is lowered)', tags: 'look-ratchet', () async {
    final r = await _guard(['--ratchet']);
    final scope = ArchScope.fromEnvironment();
    final off = (r.stdout as String).split('\n').where((l) => l.trim().isNotEmpty && !l.trim().startsWith('ui_kit_guard ratchet:')).toList();
    final below = RegExp(r': \w+ \d+ < \d+ \(lower the baseline');
    expect(scope.mine(off.where((l) => !below.hasMatch(l))), isEmpty, reason: r.stdout as String);
    expect(scope.paidOff(off.where(below.hasMatch)), isEmpty, reason: r.stdout as String);
    if (scope.isAll) {
      expect(r.stdout as String, contains('0 group(s) off the baseline'));
      expect(r.exitCode, 0);
    }
  }, timeout: const Timeout(Duration(minutes: 3)));

  test('a raw gap written in the base raises its count and the ratchet catches it', () async {
    final dir = _probeDir('ui_kit_guard_gap_probe.dart', 'final x = 8.hBox;\n');
    final r = await _guard(['--ratchet'], extraRoot: dir);
    expect(r.exitCode, 1);
    expect(r.stdout as String, contains('base: raw_gap 1 > 0'));
  }, timeout: const Timeout(Duration(minutes: 3)));

  test('the guard sees a raw widget (it is not blind)', () async {
    final dir = _probeDir('ui_kit_guard_probe.dart', 'final x = ElevatedButton(onPressed: null, child: null);\n');
    final r = await _guard(['--json'], extraRoot: dir);
    expect(r.exitCode, 1);
    expect(r.stdout as String, contains('ui_kit_guard_probe.dart'));
  });

  // What this asks is only whether the probe was counted: --json names the files it finds, and a counted probe is a base file, so --ratchet would
  // print a `base:` line. It does not ask the whole tree to be clean (the ratchet test above does): read with the exit code, a change elsewhere in
  // the tree while the run is long (int-final-app is shared, the gate run of 11-23 took 12 minutes) failed this test for a feature it never touches.
  test('a probe dir that was not handed to the guard is not seen by it', () async {
    _probeDir('ui_kit_guard_foreign_probe.dart', 'final x = ElevatedButton(onPressed: null, child: null);\nfinal y = 8.hBox;\n');
    final json = await _guard(['--json']);
    expect(json.stdout as String, isNot(contains('foreign_probe')), reason: '--json\n${json.stdout}');
    final ratchet = await _guard(['--ratchet']);
    expect((ratchet.stdout as String).split('\n').where((l) => l.startsWith('base:')), isEmpty, reason: '--ratchet\n${ratchet.stdout}');
  }, timeout: const Timeout(Duration(minutes: 3)));
}
