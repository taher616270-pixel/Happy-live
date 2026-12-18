import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:general/src/core/theme/app_theme_mode.dart';

/// The look is the user's pick, or the device's.
void main() {

  setUp(() {
  });

  tearDown(() {
    AppThemeMode.setForTest(null);
  });

  group('the look: the user\'s pick, or the device', () {

    test('an explicit pick wins', () {
      AppThemeMode.setForTest(ThemeChoice.light);
      expect(AppThemeMode.brightness, Brightness.light);
      expect(AppThemeMode.themeMode, ThemeMode.light);
      AppThemeMode.setForTest(ThemeChoice.dark);
      expect(AppThemeMode.brightness, Brightness.dark);
      expect(AppThemeMode.themeMode, ThemeMode.dark);
    });
  });
}
