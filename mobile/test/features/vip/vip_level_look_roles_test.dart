import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/vip/domain/entity/vip_center_entity.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_colors.dart';

import 'vip_screen_harness.dart';

/// What is drawn over the colours a level carries reads on them, and the header ink follows the tab.
void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final dark in [false, true]) {
    final look = dark ? 'dark' : 'light';

    test('$look: the header ink is the look\'s text on the bag and the on-dark ink on every level', () {
      installVipRoles(light: vipTestLightRoles, dark: vipTestDarkRoles);
      AppThemeMode.setForTest(dark ? ThemeChoice.dark : ThemeChoice.light);

      expect(vipHeaderInk(0), AppRole.textPrimary);
      for (final tab in [1, 2, 7]) {
        expect(vipHeaderInk(tab), AppRole.onDark, reason: 'tab $tab');
      }
    });
  }

  test('the ink on the buy button reads on both stops of its gradient, whatever colours the server sent', () {
    const pairs = [
      ('#FFE9A0', '#F0C040'),
      ('#102030', '#203040'),
      ('#FFFFFF', '#FFD700'),
      ('#000000', '#1B2A49'),
    ];
    for (final (light, gold) in pairs) {
      final level = VipLevelLook(VipLevelColors(goldLight: light, gold: gold));
      for (final stop in level.buttonGradient) {
        expect(ColorManager.contrastRatio(level.buttonInk, stop), greaterThanOrEqualTo(4.5), reason: '$light -> $gold, ink ${level.buttonInk} on $stop');
      }
    }
  });
}
