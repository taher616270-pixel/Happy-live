import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import '../../support/panel_colors_fixture.dart';

Map<String, dynamic> _fixture() => panelColorsFixture();

Color _hex(String v) => Methods.safeHexColor(v)!;

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  group('the test fixture is a complete panel answer', () {
    test('both looks carry the 58 roles of the contract', () {
      final json = _fixture();
      expect(PanelRoles.all.length, 58);
      for (final mode in ['light', 'dark']) {
        expect((json[mode] as Map).keys.toSet(), PanelRoles.all.toSet());
      }
    });

    testWidgets('the offline strip and the checkbox keep the colours they had, in both looks', (tester) async {
      await tester.pumpWidget(MaterialApp(home: Builder(builder: (context) {
        ScreenUtil.init(context, designSize: const Size(375, 812));
        return const SizedBox();
      })));
      for (final mode in [ThemeChoice.light, ThemeChoice.dark]) {
        AppThemeMode.setForTest(mode);
        final light = mode == ThemeChoice.light;
        expect(AppRole.alertStrip, _hex(light ? '#A2063A' : '#CC0949'));
        expect(ColorManager.bottomNavInactiveColor, _hex(light ? '#545863' : '#6E7584'));
        final box = LightTheme.theme.checkboxTheme;
        expect(box.fillColor!.resolve({WidgetState.selected}), _hex(light ? '#047857' : '#06A779'));
        expect(box.checkColor!.resolve({WidgetState.selected}), _hex(light ? '#FFFFFF' : '#0B1221'));
      }
    });

    test('the values are the ones the code painted before the panel owned them', () {
      AppThemeMode.setForTest(ThemeChoice.light);
      expect(ColorManager.role.background, _hex('#F6F8FC'));
      expect(ColorManager.primary, _hex('#047857'));
      expect(AppRole.surface, _hex('#FFFFFF'));
      expect(AppRole.bar, _hex('#FFFFFF'));
      expect(AppRole.dangerText, _hex('#C31313'));
      expect(ColorManager.dialogScrim, _hex('#660F172E'));
      AppThemeMode.setForTest(ThemeChoice.dark);
      expect(ColorManager.role.background, _hex('#0B1221'));
      expect(ColorManager.primary, _hex('#06A779'));
      expect(AppRole.surface, _hex('#101B30'));
      expect(AppRole.bar, _hex('#0B1221'));
      expect(AppRole.dangerText, _hex('#EF5656'));
      expect(AppRole.onAccent, _hex('#0B1221'));
      expect(ColorManager.headerBg, _hex('#0B1221'));
    });
  });

  group('the panel answer moves the roles in both looks', () {
    test('a changed role lands in the light look and in the dark look, each on its own', () {
      PanelColors.install({
        'version': '2',
        'light': {'primary': '#112233', 'card': '#FAFAFA'},
        'dark': {'primary': '#445566', 'danger': '#AA0000'},
      });
      AppThemeMode.setForTest(ThemeChoice.light);
      expect(ColorManager.primary, _hex('#112233'));
      expect(AppRole.surface, _hex('#FAFAFA'));
      expect(AppRole.danger, _hex('#C31313'));
      AppThemeMode.setForTest(ThemeChoice.dark);
      expect(ColorManager.primary, _hex('#445566'));
      expect(AppRole.danger, _hex('#AA0000'));
      expect(AppRole.surface, _hex('#101B30'));
      expect(PanelColors.version, '2');
    });

    test('an alpha role keeps its alpha', () {
      PanelColors.install({'light': {'scrim': '#80102030'}});
      AppThemeMode.setForTest(ThemeChoice.light);
      expect(ColorManager.dialogScrim, _hex('#80102030'));
      expect(AppRole.shadow(0.5).a, closeTo(0.5, 0.01));
    });

    test('the light answer never reaches the dark look', () {
      final before = PanelColors.of(Brightness.dark).toHex();
      PanelColors.install({'light': {'background': '#010203', 'text': '#FEFEFE'}});
      expect(PanelColors.of(Brightness.dark).toHex(), before);
    });
  });

  group('a missing or wrong value never breaks a screen', () {
    test('a role that is absent or not a colour keeps the value in force', () {
      final before = PanelColors.of(Brightness.light).toHex();
      PanelColors.install({
        'light': {'primary': 'not-a-colour', 'card': '', 'text': 7, 'border': '#12'},
        'dark': {'unknown_role': '#FFFFFF'},
      });
      expect(PanelColors.of(Brightness.light).toHex(), before);
    });

    test('an answer from before primary_edge keeps the value in force for it', () {
      final now = PanelColors.of(Brightness.light).toHex();
      final old = Map<String, String>.of(now)..remove('primary_edge')..['primary'] = '#112233';
      PanelColors.install({'light': old, 'dark': old});
      final after = PanelColors.of(Brightness.light);
      expect(after.primary, _hex('#112233'));
      expect(after.primaryEdge, _hex(now['primary_edge']!));
    });

    test('an answer without a palette, or a palette that is not a map, changes nothing', () {
      final before = PanelColors.of(Brightness.dark).toHex();
      expect(PanelColors.install(null), isFalse);
      expect(PanelColors.install('x'), isFalse);
      expect(PanelColors.install({'light': 'x'}), isFalse);
      expect(PanelColors.of(Brightness.dark).toHex(), before);
    });

    test('a key the app does not know is ignored', () {
      final json = _fixture();
      (json['light'] as Map)['composer_bg'] = '#123456';
      PanelColors.install(json);
      expect(PanelColors.of(Brightness.light).toHex().containsKey('composer_bg'), isFalse);
    });

    test('with nothing loaded the app says so instead of painting a guess', () {
      PanelColors.resetForTest();
      expect(() => PanelColors.of(Brightness.light), throwsStateError);
    });

    test('with nothing in force an answer with no surface and no text applies nothing: the app holds no colour to fill the rest from', () {
      PanelColors.resetForTest();
      expect(PanelColors.install({'light': {'primary': '#112233'}, 'dark': {'primary': '#445566'}}), isFalse);
      expect(PanelColors.isLoaded, isFalse);
      expect(PanelColors.install(_fixture()), isTrue);
      expect(PanelColors.isLoaded, isTrue);
    });

    test('with nothing in force an answer short of a role still applies: the role takes the nearest one of the same answer', () {
      // test/core/ui/panel_colors_partial_test.dart holds the whole table; this is the one case that used to leave a phone on the boot screen.
      PanelColors.resetForTest();
      final full = _fixture();
      (full['dark'] as Map).remove('primary_edge');
      expect(PanelColors.install(full), isTrue, reason: 'one role short in one look is not a reason to stay on the boot screen');
      expect(PanelColors.isLoaded, isTrue);
      expect(PanelColors.of(Brightness.dark).primaryEdge, PanelColors.of(Brightness.dark).primary);
    });
  });
}
