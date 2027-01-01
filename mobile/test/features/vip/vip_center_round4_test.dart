import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/vip/presentation/center/vip_bag_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_settings_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_store_screen.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_plural.dart';
import 'package:general/src/features/vip/vip_strings.dart';

import 'vip_screen_harness.dart';

/// Round 4 (the coordinator's look at screens4, 11-06): only the privileges the open features registered on the phone, every privilege with a button of its own, the
/// Arabic counts in the form their number takes, the bag's time left written as the centre writes it, the gift texts in the app's formal Arabic, and the
/// store tiles named as the centre names them.
void main() {
  final server = Platform.environment['I18N_SERVER_REPO'];
  final skip = server == null ? 'set I18N_SERVER_REPO to the backend checkout' : null;

  late Directory hiveFolder;
  setUpAll(() async => hiveFolder = await initVipTestHive());
  tearDownAll(() async {
    await Hive.close();
    if (hiveFolder.existsSync()) hiveFolder.deleteSync(recursive: true);
  });
  tearDown(() async {
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'en');
    vipTestOnGenerateRoute = null;
    Places.clear();
    await GetIt.instance.reset();
  });

  testWidgets('only the privileges the open features registered are listed in the centre, the settings and the store', (t) async {
    registerVipScreenBlocs();
    for (final screen in [const VipCenterScreen(), const VipSettingsScreen(), const VipStoreScreen()]) {
      await showVipScreen(t, screen, dark: true, then: () async {
        await t.pump(const Duration(milliseconds: 100));
        for (final p in sampleVipSettings().rows) {
          expect([10, 18, 13, 19, 20], contains(p.type), reason: 'only the kinds the open features register');
        }
      });
    }
  });

  testWidgets('every privilege in the settings has a button of its own: there is no bare "On" and no row without a switch', (t) async {
    registerVipScreenBlocs();
    await showVipScreen(t, const VipSettingsScreen(), dark: true, then: () async {
      final rows = sampleVipSettings().rows;
      expect(rows.every((r) => r.switchable), isTrue);
      expect(find.byType(AppSwitch), findsNWidgets(rows.where((r) => r.unlocked).length), reason: 'a switch on each of his; the one he lacks says where it opens');
      expect(find.text(VipStrings.availableInVip.tr(namedArgs: {'level': '3'})), findsOneWidget);
      expect(find.text(VipStrings.on), findsNothing);
    });
  });

  testWidgets('the store tiles are named as the centre names the same privileges, not "Privilege 1..6"', (t) async {
    registerVipScreenBlocs();
    await showVipScreen(t, const VipStoreScreen(), dark: true, then: () async {
      await t.pump(const Duration(milliseconds: 100));
      expect(find.textContaining('Privilege '), findsNothing);
      expect(find.text('VIP Icon'), findsWidgets);
    });
  });

  testWidgets('the bag writes the time left as the centre does: "12 of 30 days left"', (t) async {
    registerVipScreenBlocs();
    await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
      expect(find.text(vipDaysLeftOf(12, 30)), findsOneWidget);
      expect(find.textContaining('days left - '), findsNothing, reason: 'the old "12 days left - 30 days"');
    });
  });

  group('Arabic, from the server texts', () {
    setUp(() async => useVipArabic('$server/Modules'));

    test('the unit follows its number: 3 to 10 take the plural, 11 and more the singular, 2 the dual', () {
      expect(vipPrivileges(3), '3 امتيازات');
      expect(vipPrivileges(6), '6 امتيازات');
      expect(vipPrivileges(10), '10 امتيازات');
      expect(vipPrivileges(11), '11 امتيازًا');
      expect(vipPrivileges(2), 'امتيازان');
      expect(vipPrivilegesOf(4, 6), '4 من 6 امتيازات');
      expect(vipPrivilegesOf(6, 6), '6 من 6 امتيازات');
      expect(vipPrivilegesOf(4, 11), '4 من 11 امتيازًا');
      expect(vipPrivilegesOf(1, 2), '1 من امتيازين');
      expect(vipPrivilegesInLevel(4, 6), '4 من 6 امتيازات في مستواك');
      expect(vipIncludesPrivileges(6, 6), 'يتضمن 6 من 6 امتيازات');
      expect(vipIncludesPrivileges(5, 12), 'يتضمن 5 من 12 امتيازًا');
      expect(vipUnlocksPrivileges(3), 'يفتح 3 امتيازات:');
      expect(vipUnlocksPrivileges(12), 'يفتح 12 امتيازًا:');
    });

    test('the days left follow the days left, not the length: 3 of 5 is «3 أيام» and 12 of 30 is «12 يومًا»', () {
      expect(vipDaysLeftOf(3, 5), 'باقي 3 أيام من 5');
      expect(vipDaysLeftOf(12, 30), 'باقي 12 يومًا من 30');
      expect(vipDaysLeftOf(1, 30), 'باقي يوم واحد من 30');
      expect(vipDaysLeftOf(2, 30), 'باقي يومان من 30');
      expect(vipDaysLeftOnly(7), 'باقي 7 أيام');
      expect(vipYourLevelDaysLeft(3), 'مستواك الحالي - باقي 3 أيام');
      expect(vipYourLevelDaysLeft(20), 'مستواك الحالي - باقي 20 يومًا');
    });

    testWidgets('the bag in Arabic: «باقي 12 يومًا من 30»', (t) async {
      registerVipScreenBlocs(arabic: true);
      await showVipScreen(t, const VipBagScreen(), dark: false, rtl: true, then: () async {
        expect(find.text('باقي 12 يومًا من 30'), findsOneWidget);
      });
    });
  }, skip: skip);

  test('the gift texts are formal Arabic: «أرسل هدية», never «ابعت»', () {
    final ar = jsonDecode(File('$server/Modules/Vip/Resources/i18n/app/ar.json').readAsStringSync()) as Map<String, dynamic>;
    expect(ar['Send as gift'], 'أرسل هدية');
    expect(ar['Send gift'], 'أرسل هدية');
    for (final e in ar.entries) {
      expect(e.value.toString(), isNot(contains('ابعت')), reason: e.key);
      expect(e.value.toString(), isNot(contains('دلوقتي')), reason: e.key);
      expect(e.value.toString(), isNot(contains('علشان')), reason: e.key);
    }
  }, skip: skip);
}
