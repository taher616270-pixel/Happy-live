import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_models.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_panel.dart';
import 'package:general/src/features/vip/presentation/center/vip_settings_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_store_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_bag_screen.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_plural.dart';
import 'package:general/src/features/vip/vip_strings.dart';
import 'package:general/src/features/wallet/spend/spend_guard.dart';
import 'package:general/src/features/wallet/spend/wallet_spend_places.dart';

import 'vip_screen_harness.dart';

/// Round 1 of the review of the centre's screens (Khaled): the picture of each privilege in its row, the purchase dialog's title and product
/// card, the count with its word, the bag's picture field, the header under the status bar.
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

  test('a privilege with a picture gives its row a leading picture; one with none keeps the icon', () {
    expect(vipRowLeading('', Colors.red), isNull);
    expect(vipRowLeading('https://x.test/p.png', Colors.red), isNotNull);
  });

  testWidgets('settings: a row whose privilege has a picture draws it, the others keep the mark', (t) async {
    final h = registerVipScreenBlocs();
    final rows = h.api.settingsAnswer.rows;
    h.api.settingsAnswer = VipSettingsData(
      total: h.api.settingsAnswer.total,
      level: h.api.settingsAnswer.level,
      rows: [
        for (var i = 0; i < rows.length; i++)
          VipSettingRow(type: rows[i].type, name: rows[i].name, unlocked: rows[i].unlocked, switchable: rows[i].switchable, isOn: rows[i].isOn, minLevel: rows[i].minLevel, minLevelName: rows[i].minLevelName, img1: i == 0 ? 'https://x.test/p.png' : ''),
      ],
    );
    await showVipScreen(t, const VipSettingsScreen(), dark: true, then: () async {
      final tiles = t.widgetList<AppSettingRow>(find.byType(AppSettingRow)).toList();
      expect(tiles.first.leading, isNotNull, reason: 'the privilege that has a picture');
      expect(tiles.skip(1).every((r) => r.leading == null), isTrue, reason: 'the rest keep the kit mark');
    });
  });

  testWidgets('the guest page counts "N privileges", not a bare number', (t) async {
    registerVipScreenBlocs(member: false);
    await showVipScreen(t, const VipCenterScreen(), dark: false, then: () async {
      expect(find.text(vipPrivileges(5)), findsOneWidget);
      expect(find.text('5'), findsNothing);
    });
  });

  testWidgets('the bag draws every VIP picture on the sunken field', (t) async {
    registerVipScreenBlocs();
    await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
      final tiles = t.widgetList<AppItemTile>(find.byType(AppItemTile)).toList();
      expect(tiles, isNotEmpty);
      expect(tiles.every((x) => x.imageBackdrop), isTrue);
    });
  });

  testWidgets('the purchase dialog is titled "Confirm the purchase" and shows the product card, not the store name', (t) async {
    registerSpendPlaces();
    SpendGuard.quoteLoader = ({String? priceConfigKey}) async => const SpendQuote(balance: 5000000);
    registerVipScreenBlocs();
    await showVipScreen(t, const VipStoreScreen(), dark: false, then: () async {
      await t.pump(const Duration(milliseconds: 100));
      await t.tap(find.text(VipStrings.renew));
      await t.pumpAndSettle();
      expect(find.text(VipStrings.confirmThePurchase), findsOneWidget);
      expect(find.textContaining('VIP 2 · '), findsOneWidget, reason: 'the card: level and length');
      expect(find.text(vipIncludesPrivileges(4, 5)), findsWidgets);
      expect(find.text(VipStrings.vipStore), findsOneWidget, reason: 'only the page header says it; the dialog does not');
    });
  });

  testWidgets('the header sits under the status bar', (t) async {
    registerVipScreenBlocs();
    t.view.padding = const FakeViewPadding(top: 24 * 2.75);
    addTearDown(t.view.resetPadding);
    await showVipScreen(t, const VipSettingsScreen(), dark: true, then: () async {
      final double top = t.getTopLeft(find.text(VipStrings.vipSettings).first).dy;
      expect(top, greaterThanOrEqualTo(24), reason: 'the title is not under the status bar');
    });
  });
}
