import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// A role the panel offers has to move something on the screen: the admin changes it and the app follows. Each case
/// changes ONE role to a colour no role ships with and reads what the app paints from it.
void main() {
  const probe = '#12AB34';
  const probeColor = Color(0xFF12AB34);

  tearDown(() => AppThemeMode.setForTest(null));

  void panelSets(String look, String role) {
    PanelColors.install({
      'version': 'probe',
      'light': look == 'light' ? {role: probe} : <String, String>{},
      'dark': look == 'dark' ? {role: probe} : <String, String>{},
    });
  }

  group('the welcome screen follows its roles (it is always the dark look)', () {
    for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
      test('glow_1..3 move the three circles with the app in ${look.name}', () {
        AppThemeMode.setForTest(look);
        for (var i = 0; i < 3; i++) {
          panelSets('dark', 'glow_${i + 1}');
          expect(ColorManager.welcomeGlow[i], probeColor, reason: 'glow_${i + 1}');
          for (var j = 0; j < 3; j++) {
            if (j != i) expect(ColorManager.welcomeGlow[j], isNot(probeColor));
          }
          PanelColors.install({'version': 'reset', 'light': <String, String>{}, 'dark': _bundledDark});
        }
      });
    }

    test('the gradient ends are the dark background and background_end', () {
      panelSets('dark', 'background');
      expect(ColorManager.welcomeInk, probeColor);
      panelSets('dark', 'background_end');
      expect(ColorManager.welcomeDeep, probeColor);
    });

    test('the light roles do not leak into the welcome screen', () {
      panelSets('light', 'glow_1');
      expect(ColorManager.welcomeGlow[0], isNot(probeColor));
      panelSets('light', 'background');
      expect(ColorManager.welcomeInk, isNot(probeColor));
    });
  });

  group('nav_inactive moves the bottom bar in both looks', () {
    for (final look in ['light', 'dark']) {
      test(look, () {
        AppThemeMode.setForTest(look == 'light' ? ThemeChoice.light : ThemeChoice.dark);
        // The probe green does not read on a white bar (2.9:1), and the light look would replace it: a readable green moves the bar.
        PanelColors.install({'version': 'probe', look: {'nav_inactive': '#1F6B3A'}});
        expect(ColorManager.bottomNavInactiveColor, const Color(0xFF1F6B3A));
      });
    }

    test('a light grey that does not read on the bar gives way to the secondary text colour', () {
      AppThemeMode.setForTest(ThemeChoice.light);
      PanelColors.install({'light': {'nav_inactive': '#91939B', 'nav_background': '#FFFFFF'}});
      expect(ColorManager.contrastRatio(ColorManager.bottomNavInactiveColor, ColorManager.palette.navBg), greaterThanOrEqualTo(6));
    });
  });
}

const Map<String, String> _bundledDark = {
  'glow_1': '#059669',
  'glow_2': '#2563EB',
  'glow_3': '#0E7490',
};
