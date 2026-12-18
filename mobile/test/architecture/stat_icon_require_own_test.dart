import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// A client build must never ship the default (App Go) glyph as its notification icon: tools/gen-stat-icon.py --require-own, wired through
/// tools/apply-identity.sh by REQUIRE_OWN_STAT_ICON=1. The cases live in tools/test_gen_stat_icon.py (needs python with Pillow); this runs them in CI.
void main() {
  test('gen-stat-icon --require-own refuses a client without its own glyph', () async {
    ProcessResult? r;
    for (final py in const ['python3', 'python', 'py']) {
      try {
        r = await Process.run(py, ['-I', 'tools/test_gen_stat_icon.py']);
        break;
      } on ProcessException {
        continue;
      }
    }
    expect(r, isNotNull, reason: 'no python on the PATH');
    expect(r!.exitCode, 0, reason: '${r.stdout}\n${r.stderr}');
  });
}
