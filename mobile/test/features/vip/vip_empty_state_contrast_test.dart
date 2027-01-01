import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/vip/presentation/center/vip_bag_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_panel.dart';
import 'package:general/src/features/vip/presentation/center/vip_store_screen.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_strings.dart';

import 'vip_screen_harness.dart';

/// The empty state on the dark VIP page, drawn in the LIGHT look: its title and message must read on [VipDark.page] (4.5:1). The kit's own empty
/// state reads the theme ink, which is dark in the light look, so with no inks passed the text vanished on the owner's phone.
void main() {
  late Directory hiveFolder;
  setUpAll(() async => hiveFolder = await initVipTestHive());
  tearDownAll(() async {
    await Hive.close();
    if (hiveFolder.existsSync()) hiveFolder.deleteSync(recursive: true);
  });
  tearDown(() async {
    vipTestOnGenerateRoute = null;
    Places.clear();
    await GetIt.instance.reset();
  });

  void expectReadable(WidgetTester t, String text) {
    final Color? ink = t.widget<Text>(find.text(text)).style?.color;
    expect(ink, isNotNull, reason: '"$text" must carry its own ink');
    expect(ColorManager.contrastRatio(ink!, VipDark.page), greaterThanOrEqualTo(4.5), reason: '"$text" on the dark page, light look');
  }

  void emptyCenter(dynamic h, {required bool bagOnly}) {
    h.center.show(VipStates(requestState: RequestState.loaded, requestStateVipBag: RequestState.loaded, vip: bagOnly ? sampleVipLevels() : const [], vipBag: const []));
  }

  testWidgets('the centre with no levels reads on the dark page in the light look', (t) async {
    emptyCenter(registerVipScreenBlocs(), bagOnly: false);
    await showVipScreen(t, const VipCenterScreen(), dark: false, then: () async {
      expectReadable(t, VipStrings.noLevels.tr());
      expectReadable(t, VipStrings.noLevelsSub.tr());
    });
  });

  testWidgets('the store with no levels reads on the dark page in the light look', (t) async {
    emptyCenter(registerVipScreenBlocs(), bagOnly: false);
    await showVipScreen(t, const VipStoreScreen(), dark: false, then: () async {
      expectReadable(t, VipStrings.noLevels.tr());
      expectReadable(t, VipStrings.noLevelsSub.tr());
    });
  });

  for (final dark in [false, true]) {
    // the bag is NOT on the dark panel: its page is the theme's own scaffold, so its inks must be read against that one, in both looks
    testWidgets('the empty bag reads on the theme scaffold, dark=$dark', (t) async {
      emptyCenter(registerVipScreenBlocs(), bagOnly: true);
      await showVipScreen(t, const VipBagScreen(), dark: dark, then: () async {
        for (final text in [VipStrings.bagIsEmpty.tr(), VipStrings.bagIsEmptySub.tr()]) {
          final Color ink = t.widget<Text>(find.text(text)).style!.color!;
          expect(ColorManager.contrastRatio(ink, ColorManager.scaffoldBg), greaterThanOrEqualTo(4.5), reason: '"$text" on the bag page, dark=$dark');
        }
      });
    });

    testWidgets('the bag that failed to load reads on the theme scaffold, dark=$dark', (t) async {
      final h = registerVipScreenBlocs();
      h.center.show(VipStates(requestState: RequestState.loaded, requestStateVipBag: RequestState.error, vip: sampleVipLevels(), vipBag: const []));
      await showVipScreen(t, const VipBagScreen(), dark: dark, then: () async {
        for (final text in [VipStrings.bagLoadFailed.tr(), VipStrings.bagLoadFailedSub.tr()]) {
          final Color ink = t.widget<Text>(find.text(text)).style!.color!;
          expect(ColorManager.contrastRatio(ink, ColorManager.scaffoldBg), greaterThanOrEqualTo(4.5), reason: '"$text" on the bag page, dark=$dark');
        }
      });
    });
  }

  testWidgets('the old shape (the kit state with no inks on the dark panel) is caught by the same check', (t) async {
    registerVipScreenBlocs();
    await showVipScreen(t, VipPanel(child: AppEmptyState(title: VipStrings.noLevels.tr(), message: VipStrings.noLevelsSub.tr(), circled: true)), dark: false, then: () async {
      final Color ink = t.widget<Text>(find.text(VipStrings.noLevels.tr())).style!.color!;
      expect(ColorManager.contrastRatio(ink, VipDark.page), lessThan(4.5), reason: 'the defect: the theme ink on the dark page');
    });
  });
}
