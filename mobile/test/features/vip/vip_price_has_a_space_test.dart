import 'dart:io';

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/vip/domain/entity/vip_center_entity.dart';
import 'package:general/src/features/vip/presentation/center/vip_store_screen.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_plural.dart';

import '../../support/translation_files.dart';
import 'vip_screen_harness.dart';

/// Khaled's V5 (certificate final-review-khaled-2026-11-05): the bar under a level read "5000Coins /30 days" and "5000عملات", the number glued to
/// its unit. The store's bar writes the price with its thousands grouped and its unit apart ("1,000,000" then "Coins"), in both languages.
///
/// And the unit takes the form its count takes (the coordinator, 11-05): "5000 عملات" and "30 يوم" were wrong. Arabic says «5000 عملة»,
/// «30 يومًا», «عملتان», «3 عملات», the way the store writes the time left (plural rules of the language, the texts of the feature's own file on
/// the server: I18N_SERVER_REPO names the backend checkout).
void main() {
  final server = Platform.environment['I18N_SERVER_REPO'];
  final skip = server == null ? 'set I18N_SERVER_REPO to the backend checkout' : null;

  late Directory hiveFolder;
  setUpAll(() async => hiveFolder = await initVipTestHive());
  tearDownAll(() async {
    await Hive.close();
    if (hiveFolder.existsSync()) hiveFolder.deleteSync(recursive: true);
  });

  Future<void> english() async {
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'en');
    Localization.load(const Locale('en'), translations: Translations(const {}));
  }

  tearDown(() async {
    await english();
    await GetIt.instance.reset();
  });

  group('English: a language with no other form writes the plain text for every count', () {
    setUp(english);

    test('a price of a million is written with its thousands grouped', () {
      expect(vipCoins(1000000), '1,000,000 Coins');
      expect(vipCoinsOf('1000000'), '1,000,000 Coins');
    });

    test('the counts', () {
      expect(vipCoins(1), '1 Coins');
      expect(vipCoins(2), '2 Coins');
      expect(vipCoins(5000), '5,000 Coins');
      expect(vipDays(2), '2 days');
      expect(vipDays(30), '30 days');
    });

    test('the coin word alone is the unit of vipCoins with no number in it', () {
      for (final count in [1, 2, 5000, 1000000]) {
        expect(vipCoinsUnit(count), 'Coins');
      }
    });

    testWidgets('the store bar: the price grouped, the unit and the length apart', (t) async {
      registerVipScreenBlocs(member: false);
      await showVipScreen(t, const VipStoreScreen(), dark: true, then: () async {
        await t.pump(const Duration(milliseconds: 100));
        expect(find.text('1,000,000'), findsOneWidget);
        expect(find.text('coins'), findsOneWidget);
        expect(find.text('for 30 days'), findsOneWidget);
      });
    });
  });

  group('Arabic, from the texts the server hands the app', () {
    setUp(() async => useVipArabic('$server/Modules'));

    test('a count of one is the plain text, two the dual, three to ten the plural, eleven to ninety-nine and a hundred or more the singular', () {
      expect(vipCoins(1), '1 عملة');
      expect(vipCoins(2), 'عملتان');
      expect(vipCoins(3), '3 عملات');
      expect(vipCoins(10), '10 عملات');
      expect(vipCoins(11), '11 عملة');
      expect(vipCoins(99), '99 عملة');
      expect(vipCoins(100), '100 عملة');
      expect(vipCoins(5000), '5,000 عملة');
      expect(vipCoins(1000000), '1,000,000 عملة');
      expect(vipCoins(12000), '12,000 عملة');
      expect(vipDays(1), '1 يوم');
      expect(vipDays(2), 'يومان');
      expect(vipDays(7), '7 أيام');
      expect(vipDays(30), '30 يومًا');
      expect(vipDays(100), '100 يوم');
    });

    test('the coin word alone follows the form of the count and carries no digit', () {
      expect(vipCoinsUnit(2), 'عملتان');
      expect(vipCoinsUnit(3), 'عملات');
      expect(vipCoinsUnit(11), 'عملة');
      expect(vipCoinsUnit(1000000), 'عملة');
    });

    test('a price or a length that is no whole number is written as it came, with the plain unit', () {
      expect(vipCoinsOf('abc'), 'abc عملة');
      expect(vipDaysOf(''), ' يوم');
    });

    test('every form the app asks for is a text the server has in Arabic, each with the {count} of its key but the two duals', () {
      final ar = translationsOf('ar');
      for (final key in ['{count} Coins', '{count} Coins few', '{count} Coins many', 'two coins', '{count} days', '{count} days few', '{count} days many', 'two days']) {
        expect(ar[key].toString().trim(), isNotEmpty, reason: key);
        if (!key.startsWith('two ')) expect(ar[key].toString(), contains('{count}'), reason: key);
      }
    });

    testWidgets('the store bar: "1,000,000" then the unit in the form of its count, and the length', (t) async {
      registerVipScreenBlocs(member: false);
      await pumpVipScreen(t, const VipStoreScreen(), dark: true, rtl: true);
      try {
        await t.pump(const Duration(milliseconds: 100));
        expect(find.text('1,000,000'), findsOneWidget);
        expect(find.text('عملة'), findsOneWidget);
        expect(find.text('لمدة 30 يومًا'), findsOneWidget);
      } finally {
        await leaveVipScreen(t);
      }
    });

    // a price of 2 or 3 or 11 has its own form of the unit: a bar that wrote the unit of one price for every level would pass the 1,000,000 test above
    for (final (price, unit) in [(2, 'عملتان'), (3, 'عملات'), (11, 'عملة')]) {
      testWidgets('the store bar: a price of $price is followed by "$unit"', (t) async {
        final blocs = registerVipScreenBlocs(member: false);
        blocs.center.show(VipStates(
          requestState: RequestState.loaded,
          requestStateVipBag: RequestState.loaded,
          vip: [for (final l in sampleVipLevels(arabic: true)) VipCenterEntity(id: l.id, level: l.level, name: l.name, img1: l.img1, price: price, expire: l.expire, privilgesData: l.privilgesData)],
          vipBag: const [],
        ));
        await pumpVipScreen(t, const VipStoreScreen(), dark: true, rtl: true);
        try {
          await t.pump(const Duration(milliseconds: 100));
          expect(find.text('$price'), findsOneWidget);
          expect(find.text(unit), findsOneWidget);
        } finally {
          await leaveVipScreen(t);
        }
      });
    }
  }, skip: skip);
}
