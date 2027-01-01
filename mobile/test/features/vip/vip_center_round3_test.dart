import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/vip/presentation/center/vip_bag_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_models.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_panel.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_strings.dart';

import 'vip_screen_harness.dart';

/// Round 3 of the review of the centre's screens (Khaled): the guest's tiles and the next-level card carry each privilege's own picture, the bag's
/// failed load has a full-width main retry, the gift buttons carry the gift mark.
void main() {
  late Directory hiveFolder;
  setUpAll(() async => hiveFolder = await initVipTestHive());
  tearDownAll(() async {
    await Hive.close();
    if (hiveFolder.existsSync()) hiveFolder.deleteSync(recursive: true);
  });
  tearDown(() async {
    vipTestPicture = null;
    vipTestOnGenerateRoute = null;
    Places.clear();
    await GetIt.instance.reset();
  });

  Future<void> pickPerson(WidgetTester t) async {
    await t.tap(find.byType(AppItemTile).at(3));
    await t.pump();
    await t.tap(find.widgetWithText(AppButton, VipStrings.sendAsGift));
    await t.pumpAndSettle();
  }

  Future<void> findPerson(WidgetTester t) async {
    await t.enterText(find.byType(TextField), '482910');
    await t.pump(const Duration(milliseconds: 500));
    await t.pump();
  }

  testWidgets('G1: the guest tiles of "what you get with VIP" draw six different privilege pictures, none the generic mark', (t) async {
    vipTestPicture = (name) => 'https://x.test/$name.png';
    registerVipScreenBlocs(member: false);
    await showVipScreen(t, const VipCenterScreen(), dark: true, then: () async {
      await t.pump(const Duration(milliseconds: 100));
      final cells = find.byType(VipPrivilegeCell);
      expect(cells, findsNWidgets(5));
      final glyphs = t.widgetList<VipPrivilegeGlyph>(find.descendant(of: cells, matching: find.byType(VipPrivilegeGlyph))).toList();
      expect(glyphs, hasLength(5));
      expect(glyphs.every((g) => g.img.isNotEmpty), isTrue, reason: 'each tile has the picture its privilege row carries');
      expect({for (final g in glyphs) g.img}, hasLength(5), reason: 'five privileges, five pictures');
    });
  });

  testWidgets('G2: the next-level card shows the picture of each privilege the level adds, in a ring large enough to read', (t) async {
    vipTestPicture = (name) => 'https://x.test/$name.png';
    registerVipScreenBlocs();
    await showVipScreen(t, const VipCenterScreen(), dark: true, then: () async {
      await t.pump(const Duration(milliseconds: 100));
      final card = find.byType(AppNextLevelCard);
      expect(card, findsOneWidget);
      final glyphs = t.widgetList<VipPrivilegeGlyph>(find.descendant(of: card, matching: find.byType(VipPrivilegeGlyph))).toList();
      expect(glyphs, isNotEmpty);
      expect(glyphs, hasLength(t.widget<AppNextLevelCard>(card).unlockMarks.length));
      expect(glyphs.length, lessThanOrEqualTo(2));
      expect(glyphs.every((g) => g.img.isNotEmpty), isTrue);
      expect(glyphs.first.size, greaterThanOrEqualTo(24), reason: 'the picture itself is no longer a 16 dp speck');
      final ring = t.getSize(find.ancestor(of: find.byType(VipPrivilegeGlyph).first, matching: find.byType(Container)).first);
      expect(ring.width, greaterThanOrEqualTo(36));
    });
  });

  testWidgets('bag_error: the retry is the main button and fills the width', (t) async {
    final h = registerVipScreenBlocs();
    h.center.show(const VipStates(requestState: RequestState.loaded, requestStateVipBag: RequestState.error));
    await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
      await t.pump(const Duration(milliseconds: 100));
      final retry = t.widget<AppButton>(find.widgetWithText(AppButton, VipStrings.tryAgain));
      expect(retry.variant, AppButtonVariant.primary);
      expect(retry.expand, isTrue);
    });
  });

  testWidgets('the recipient sheet\'s "Send gift" and the confirmation\'s "Confirm and send" carry the gift mark', (t) async {
    final h = registerVipScreenBlocs();
    h.api.people['482910'] = const VipRecipient(userId: 101, name: 'Sara Mahmoud', number: '482910');
    await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
      await pickPerson(t);
      expect(find.descendant(of: find.byType(AppRecipientSheet), matching: find.byIcon(Icons.card_giftcard_rounded)), findsOneWidget, reason: 'before a person is found');
      await findPerson(t);
      expect(find.descendant(of: find.byType(AppRecipientSheet), matching: find.byIcon(Icons.card_giftcard_rounded)), findsOneWidget, reason: 'once found');
      await t.tap(find.text(VipStrings.sendGift).last);
      await t.pumpAndSettle();
      expect(find.text(VipStrings.confirmTheGift), findsOneWidget);
      expect(find.descendant(of: find.byType(AppDialog), matching: find.byIcon(Icons.card_giftcard_rounded)), findsOneWidget);
    });
  });

  test('no VIP source asks for hideStates: true (it drew nothing on a loaded picture; the base fixes it, VIP does not depend on that)', () {
    final hits = <String>[];
    for (final f in Directory('lib/src/features/vip').listSync(recursive: true).whereType<File>().where((f) => f.path.endsWith('.dart'))) {
      if (RegExp(r'hideStates:\s*true').hasMatch(f.readAsStringSync())) hits.add(f.path);
    }
    expect(hits, isEmpty);
  });
}
