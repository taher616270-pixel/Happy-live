import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  test('fixed dark roles are the default dark palette whatever the theme', () {
    AppThemeMode.setForTest(ThemeChoice.light);
    final a = [AppRole.fixedDarkBg, AppRole.fixedDarkSurface, AppRole.fixedDarkText, AppRole.fixedDarkTextSecondary, AppRole.fixedDarkBorder, AppRole.fixedAccent];
    AppThemeMode.setForTest(ThemeChoice.dark);
    final b = [AppRole.fixedDarkBg, AppRole.fixedDarkSurface, AppRole.fixedDarkText, AppRole.fixedDarkTextSecondary, AppRole.fixedDarkBorder, AppRole.fixedAccent];
    expect(a, b);
    expect(AppRole.fixedDarkBg.computeLuminance(), lessThan(0.1));
    expect(AppRole.fixedDarkText.computeLuminance(), greaterThan(0.6));
  });

  test('fixed accent reads on the fixed dark surface at 3:1 in both themes', () {
    for (final t in [ThemeChoice.light, ThemeChoice.dark]) {
      AppThemeMode.setForTest(t);
      for (final bg in [AppRole.fixedDarkSurface, AppRole.fixedDarkBg]) {
        final hi = AppRole.fixedAccent.computeLuminance(), lo = bg.computeLuminance();
        final ratio = (hi > lo ? hi + 0.05 : lo + 0.05) / (hi > lo ? lo + 0.05 : hi + 0.05);
        expect(ratio, greaterThanOrEqualTo(3.0), reason: '$t');
      }
    }
  });
}
