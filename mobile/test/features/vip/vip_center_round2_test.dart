import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/ui/color_manager.dart';
import 'package:general/src/features/vip/presentation/center/vip_bag_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_models.dart';
import 'package:general/src/core/widgets/image_view_widget.dart';
import 'package:general/src/features/vip/presentation/center/vip_panel.dart';
import 'package:general/src/features/vip/presentation/center/vip_settings_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_store_screen.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_strings.dart';

import 'vip_screen_harness.dart';

/// Round 2 of the review of the centre's screens (Khaled): the store bar's coin mark, the product as the VIP's own emblem in the gift pages,
/// the emblem readable on the bag's field, the tick readable on the success colour, the settings panel wrapping its rows.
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

  testWidgets('the store bar sends no coin mark when the wallet gives none (no empty 34dp slot), and sends it when it does', (t) async {
    registerVipScreenBlocs();
    await showVipScreen(t, const VipStoreScreen(), dark: false, then: () async {
      await t.pump(const Duration(milliseconds: 100));
      expect(t.widget<AppStoreBottomBar>(find.byType(AppStoreBottomBar)).currencyIcon, isNull);
    });
    registerVipTestCoinIcon();
    await showVipScreen(t, const VipStoreScreen(), dark: false, then: () async {
      await t.pump(const Duration(milliseconds: 100));
      expect(t.widget<AppStoreBottomBar>(find.byType(AppStoreBottomBar)).currencyIcon, isNotNull);
    });
  });

  for (final dark in [false, true]) {
    testWidgets('the gift confirmation and the sent page draw the product as the VIP emblem, not a letter avatar (${dark ? 'dark' : 'light'})', (t) async {
      final h = registerVipScreenBlocs();
      h.api.people['482910'] = const VipRecipient(userId: 101, name: 'Sara Mahmoud', number: '482910');
      await showVipScreen(t, const VipBagScreen(), dark: dark, then: () async {
        await t.tap(find.byType(AppItemTile).at(3));
        await t.pump();
        await t.tap(find.widgetWithText(AppButton, VipStrings.sendAsGift));
        await t.pumpAndSettle();
        await t.enterText(find.byType(TextField), '482910');
        await t.pump(const Duration(milliseconds: 500));
        await t.pump();
        await t.tap(find.text(VipStrings.sendGift).last);
        await t.pumpAndSettle();
        expect(find.text(VipStrings.confirmTheGift), findsOneWidget);
        expect(find.descendant(of: find.byType(AppDialog), matching: find.byType(VipEmblem)), findsOneWidget);
        expect(find.descendant(of: find.byType(AppDialog), matching: find.byType(AppUserRow)), findsOneWidget, reason: 'only the person keeps the user row');
        await t.tap(find.text(VipStrings.confirmAndSend));
        await t.pumpAndSettle();
        expect(find.text(VipStrings.giftSent), findsOneWidget);
        expect(find.byType(VipEmblem), findsOneWidget);
        expect(find.byType(AppUserRow), findsNothing);
      });
    });
  }

  for (final dark in [false, true]) {
    testWidgets('the emblem of the bag, with no picture, is readable on the sunken field (${dark ? 'dark' : 'light'})', (t) async {
      registerVipScreenBlocs();
      await showVipScreen(t, const VipBagScreen(), dark: dark, then: () async {
        final icons = t.widgetList<Icon>(find.descendant(of: find.byType(VipEmblem), matching: find.byType(Icon))).toList();
        expect(icons, isNotEmpty);
        for (final i in icons) {
          expect(ColorManager.contrastRatio(i.color!, AppRole.surfaceSunken), greaterThanOrEqualTo(3.0));
        }
      });
    });
  }

  testWidgets('the sent page tick reads on the success colour at 4.5:1', (t) async {
    final h = registerVipScreenBlocs();
    h.api.people['482910'] = const VipRecipient(userId: 101, name: 'Sara Mahmoud', number: '482910');
    await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
      await t.tap(find.byType(AppItemTile).at(3));
      await t.pump();
      await t.tap(find.widgetWithText(AppButton, VipStrings.sendAsGift));
      await t.pumpAndSettle();
      await t.enterText(find.byType(TextField), '482910');
      await t.pump(const Duration(milliseconds: 500));
      await t.pump();
      await t.tap(find.text(VipStrings.sendGift).last);
      await t.pumpAndSettle();
      await t.tap(find.text(VipStrings.confirmAndSend));
      await t.pumpAndSettle();
      final tick = t.widget<Icon>(find.byIcon(Icons.check_rounded).first);
      expect(ColorManager.contrastRatio(tick.color!, AppRole.success), greaterThanOrEqualTo(4.5));
    });
  });

  testWidgets('the settings panel wraps its rows (it does not stretch to the bottom) and the first row is not glued to its top', (t) async {
    registerVipScreenBlocs();
    await showVipScreen(t, const VipSettingsScreen(), dark: true, then: () async {
      final list = t.widget<ListView>(find.byType(ListView).first);
      expect(list.shrinkWrap, isTrue);
      final double listTop = t.getTopLeft(find.byType(ListView).first).dy;
      final double rowTop = t.getTopLeft(find.byType(AppSettingRow).first).dy;
      expect(rowTop - listTop, greaterThanOrEqualTo(8), reason: 'a gap between the panel edge and the first row');
    });
  });

  testWidgets('a privilege picture and the panel background are drawn: the cached picture widget draws nothing at all when told to hide states', (t) async {
    await pumpVipScreen(t, const Scaffold(body: Column(children: [VipPrivilegeGlyph(img: 'https://x.test/p.png'), SizedBox(height: 200, child: VipPanel(backgroundUrl: 'https://x.test/bg.png', child: SizedBox()))])), dark: false);
    final pictures = t.widgetList<ImageViewWidget>(find.byType(ImageViewWidget)).toList();
    expect(pictures, hasLength(2));
    expect(pictures.every((p) => !p.hideStates), isTrue, reason: 'hideStates: true makes the picture widget draw nothing, loaded or not');
  });
}
