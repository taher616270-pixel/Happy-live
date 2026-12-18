import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'support/panel_colors_fixture.dart';

/// Runs for every test file: the toast queue is static, so each test starts with it empty, and the colours in force are
/// the fixture in `test/support` (the app carries none; a test that wants none calls `PanelColors.resetForTest()`).
Future<void> testExecutable(FutureOr<void> Function() testMain) async {
  final fixture = panelColorsFixture();
  PanelColors.resetForTest();
  PanelColors.install(fixture);
  setUp(() {
    PanelColors.install(fixture);
    AppToast.resetForTest();
    AppNotice.resetForTest();
  });
  await testMain();
}
