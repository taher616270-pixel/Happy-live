import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/ui/app_level_hero.dart';
import 'package:general/src/features/vip/domain/entity/vip_bag_item_entity.dart' as bag;
import 'package:general/src/features/vip/presentation/center/vip_bag_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_cubit.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_logic.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_models.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_settings_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_store_screen.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_parameters.dart';
import 'package:general/src/features/vip/vip_plural.dart';
import 'package:general/src/features/vip/vip_routes.dart';
import 'package:general/src/features/vip/vip_strings.dart';
import 'package:general/src/features/wallet/spend/spend_guard.dart';
import 'package:general/src/features/wallet/spend/wallet_spend_places.dart';

import 'vip_screen_harness.dart';

/// The four screens of the VIP centre (centre, settings, bag, store), driven the way a person drives them: what is on each, what a tap sends and
/// what it must not. The levels, the bag, the settings and the gifts come from the fakes of the harness; nothing here asks a network.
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

  final pushed = <RouteSettings>[];
  Route<dynamic> record(RouteSettings s) {
    pushed.add(s);
    return MaterialPageRoute(settings: s, builder: (_) => Scaffold(body: Text('route:${s.name}')));
  }

  setUp(() {
    pushed.clear();
    vipTestOnGenerateRoute = record;
  });

  group('the centre', () {
    testWidgets('a member sees his level, the days left, his privileges, the next level, the gifts and the three doors', (t) async {
      registerVipScreenBlocs();
      await showVipScreen(t, const VipCenterScreen(), dark: true, then: () async {
        expect(find.text('VIP 2'), findsWidgets, reason: 'the level that runs');
        expect(find.text(vipDaysLeftOf(12, 30)), findsOneWidget);
        expect(find.text(VipStrings.renew), findsOneWidget);
        expect(find.text('VIP Icon'), findsOneWidget, reason: 'a privilege his level unlocks');
        expect(find.text('Hidden last seen'), findsNothing, reason: 'one his level does not have is not listed as his');
        expect(find.text(VipStrings.nextLevel), findsOneWidget);
        expect(find.text('VIP 3'), findsOneWidget);
        await t.drag(find.byType(ListView).first, const Offset(0, -700));
        await t.pump();
        expect(find.text('Sent to Sara Mahmoud'), findsOneWidget);
        expect(find.text('Received from Mona Ali'), findsOneWidget);
        for (final door in [VipStrings.vipSettings, VipStrings.vipBag, VipStrings.vipStore]) {
          expect(find.text(door), findsOneWidget, reason: door);
        }
        expect(find.text(VipStrings.itemsCount.tr(namedArgs: {'count': '4'})), findsOneWidget, reason: 'the bag door counts what is in it, not what ended');
      });
    });

    testWidgets('someone with no running level sees the pitch and what a VIP gets, and no Renew', (t) async {
      registerVipScreenBlocs(member: false);
      await showVipScreen(t, const VipCenterScreen(), dark: false, then: () async {
        expect(find.text(VipStrings.joinVip), findsOneWidget);
        expect(find.text(VipStrings.whatYouGet), findsOneWidget);
        expect(find.text(VipStrings.renew), findsNothing);
        expect(find.text(VipStrings.myPrivileges), findsNothing);
        expect(find.text(VipStrings.vipStore), findsOneWidget, reason: 'the store door lives in the bottom row only; the hero must not repeat it');
        expect(find.descendant(of: find.byType(AppLevelHero), matching: find.byType(InkWell)), findsNothing, reason: 'no button inside the guest hero');
      });
    });

    testWidgets('each door opens its own page; Renew opens the store on the level that runs', (t) async {
      registerVipScreenBlocs();
      await showVipScreen(t, const VipCenterScreen(), dark: true, then: () async {
        await t.tap(find.text(VipStrings.vipSettings));
        await t.pumpAndSettle();
        expect(pushed.last.name, VipRoutes.settingsScreen);
        Navigator.of(t.element(find.byType(Scaffold).last)).pop();
        await t.pumpAndSettle();
        await t.tap(find.text(VipStrings.vipBag));
        await t.pumpAndSettle();
        expect(pushed.last.name, VipRoutes.bagScreen);
        Navigator.of(t.element(find.byType(Scaffold).last)).pop();
        await t.pumpAndSettle();
        await t.tap(find.text(VipStrings.renew));
        await t.pumpAndSettle();
        expect(pushed.last.name, VipRoutes.storeScreen);
        expect((pushed.last.arguments as NavigateVipParameter).vip, 2);
      });
    });
  });

  group('the settings', () {
    testWidgets('every privilege is listed: a switch where he can, "On" where there is no button, locked where his level lacks it', (t) async {
      registerVipScreenBlocs();
      await showVipScreen(t, const VipSettingsScreen(), dark: true, then: () async {
        for (final name in ['VIP Icon', 'Colored Name', 'Hide Country', 'Hide profile visits', 'Hidden last seen']) {
          expect(find.text(name), findsOneWidget, reason: name);
        }
        expect(find.byType(AppSwitch), findsNWidgets(4), reason: 'every privilege of his has a button of its own (the fifth is locked)');
        expect(find.text(VipStrings.availableInVip.tr(namedArgs: {'level': '3'})), findsOneWidget);
        expect(find.text(VipStrings.on), findsNothing, reason: 'no privilege of his sits there as a bare "On" with no button');
        expect(find.text(vipPrivilegesInLevel(4, 5)), findsOneWidget);
      });
    });

    testWidgets('a switch is sent to the server once and keeps its place when the server agrees', (t) async {
      final h = registerVipScreenBlocs();
      await showVipScreen(t, const VipSettingsScreen(), dark: false, then: () async {
        final country = find.byType(AppSwitch).at(2);
        await t.tap(country);
        await t.pumpAndSettle();
        expect(h.api.switched, [(13, true)]);
        expect(t.widget<AppSwitch>(find.byType(AppSwitch).at(2)).value, isTrue);
      });
    });

    testWidgets('a switch the server refuses goes back where it was', (t) async {
      final h = registerVipScreenBlocs();
      h.api.refuseSwitch = true;
      await showVipScreen(t, const VipSettingsScreen(), dark: false, then: () async {
        await t.tap(find.byType(AppSwitch).at(2));
        await t.pumpAndSettle();
        expect(h.api.switched, [(13, true)]);
        expect(t.widget<AppSwitch>(find.byType(AppSwitch).at(2)).value, isFalse, reason: 'refused: the button shows what the server still has');
        await t.pump(const Duration(seconds: 5));
      });
    });

    testWidgets('a locked privilege answers no tap', (t) async {
      final h = registerVipScreenBlocs();
      await showVipScreen(t, const VipSettingsScreen(), dark: false, then: () async {
        await t.tap(find.text('Hidden last seen'), warnIfMissed: false);
        await t.pump();
        expect(h.api.switched, isEmpty);
      });
    });
  });

  group('the bag', () {
    testWidgets('every VIP is a tile with where it stands: running, stopped, or waiting for its first use', (t) async {
      registerVipScreenBlocs();
      await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
        expect(find.byType(AppItemTile), findsNWidgets(4));
        expect(find.text(VipStrings.inUse), findsOneWidget);
        expect(find.text(VipStrings.paused), findsOneWidget);
        expect(find.text(vipDaysLeftOf(12, 30)), findsOneWidget);
        expect(find.text(VipStrings.startsOnFirstUse.tr(namedArgs: {'days': '7 days'})), findsOneWidget);
        expect(find.text(VipStrings.startsOnFirstUse.tr(namedArgs: {'days': '30 days'})), findsOneWidget);
        expect(find.text(VipStrings.youHaveItems.tr(namedArgs: {'count': '4'})), findsOneWidget);
      });
    });

    testWidgets('a level tab shows only that level', (t) async {
      registerVipScreenBlocs();
      await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
        await t.tap(find.descendant(of: find.byType(AppTabBar), matching: find.text('VIP 3')));
        await t.pumpAndSettle();
        expect(find.byType(AppItemTile), findsOneWidget);
        await t.tap(find.descendant(of: find.byType(AppTabBar), matching: find.text(VipStrings.bagAll)));
        await t.pumpAndSettle();
        expect(find.byType(AppItemTile), findsNWidgets(4));
      });
    });

    testWidgets('Use on a waiting one starts it; on the running one it stops it; nothing is sent before a tile is picked', (t) async {
      final h = registerVipScreenBlocs();
      await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
        h.center.events.clear();
        await t.tap(find.text(VipStrings.use));
        await t.pump();
        expect(h.center.events.whereType<UseAndUnuseVipEvent>(), isEmpty, reason: 'no tile picked, no request');

        await t.tap(find.byType(AppItemTile).last);
        await t.pump();
        await t.tap(find.text(VipStrings.use));
        await t.pump();
        var use = h.center.events.whereType<UseAndUnuseVipEvent>().single;
        expect((use.type, use.targetId), ('1', '14'));

        h.center.events.clear();
        await t.tap(find.byType(AppItemTile).first);
        await t.pump();
        expect(find.text(VipStrings.unUse), findsOneWidget, reason: 'the running one offers to stop');
        await t.tap(find.text(VipStrings.unUse));
        await t.pump();
        use = h.center.events.whereType<UseAndUnuseVipEvent>().single;
        expect((use.type, use.targetId), ('0', '11'));
      });
    });

    testWidgets('only one still in the bag can be given: the running and the stopped one cannot', (t) async {
      registerVipScreenBlocs();
      await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
        AppButton gift() => t.widget<AppButton>(find.widgetWithText(AppButton, VipStrings.sendAsGift));
        expect(gift().onPressed, isNull, reason: 'nothing picked');
        await t.tap(find.byType(AppItemTile).at(0));
        await t.pump();
        expect(gift().onPressed, isNull, reason: 'running');
        await t.tap(find.byType(AppItemTile).at(1));
        await t.pump();
        expect(gift().onPressed, isNull, reason: 'stopped');
        await t.tap(find.byType(AppItemTile).at(2));
        await t.pump();
        expect(gift().onPressed, isNotNull, reason: 'waiting for its first use');
      });
    });

    testWidgets('a gift: the ID is looked up, the person is confirmed, and the send goes by his users.id', (t) async {
      final h = registerVipScreenBlocs();
      // the number people see (482910) is not the account id (101)
      h.api.people['482910'] = const VipRecipient(userId: 101, name: 'Sara Mahmoud', number: '482910');
      await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
        await t.tap(find.byType(AppItemTile).at(3));
        await t.pump();
        await t.tap(find.widgetWithText(AppButton, VipStrings.sendAsGift));
        await t.pumpAndSettle();

        await t.enterText(find.byType(TextField), '482910');
        await t.pump(const Duration(milliseconds: 500));
        await t.pump();
        expect(h.api.looked, ['482910']);
        expect(find.text('Sara Mahmoud'), findsOneWidget);
        await t.tap(find.text(VipStrings.sendGift).last);
        await t.pumpAndSettle();

        expect(find.text(VipStrings.confirmTheGift), findsOneWidget);
        expect(h.send.sent, isEmpty, reason: 'nothing is sent before the person confirms');
        await t.tap(find.text(VipStrings.confirmAndSend));
        await t.pumpAndSettle();

        final sent = h.send.sent.single;
        expect(sent.toUserId, '101');
        expect(sent.vipId, '14');
        expect(find.text(VipStrings.giftSent), findsOneWidget);
      });
    });

    testWidgets('an ID nobody has says so and offers no send; typing again looks again', (t) async {
      final h = registerVipScreenBlocs();
      await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
        await t.tap(find.byType(AppItemTile).at(2));
        await t.pump();
        await t.tap(find.widgetWithText(AppButton, VipStrings.sendAsGift));
        await t.pumpAndSettle();
        await t.enterText(find.byType(TextField), '99999999');
        await t.pump(const Duration(milliseconds: 500));
        await t.pump();
        expect(find.text(VipStrings.noUserWithId), findsOneWidget);
        await t.tap(find.text(VipStrings.sendGift).last, warnIfMissed: false);
        await t.pumpAndSettle();
        expect(find.text(VipStrings.confirmTheGift), findsNothing);
        expect(h.send.sent, isEmpty);
      });
    });

    testWidgets('Back in the confirmation sends nothing', (t) async {
      final h = registerVipScreenBlocs();
      h.api.people['482910'] = const VipRecipient(userId: 101, name: 'Sara Mahmoud', number: '482910');
      await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
        await t.tap(find.byType(AppItemTile).at(2));
        await t.pump();
        await t.tap(find.widgetWithText(AppButton, VipStrings.sendAsGift));
        await t.pumpAndSettle();
        await t.enterText(find.byType(TextField), '482910');
        await t.pump(const Duration(milliseconds: 500));
        await t.pump();
        await t.tap(find.text(VipStrings.sendGift).last);
        await t.pumpAndSettle();
        await t.tap(find.text(VipStrings.back));
        await t.pumpAndSettle();
        expect(h.send.sent, isEmpty);
      });
    });

    testWidgets('a bag that could not load says so and Try again asks the server again', (t) async {
      final h = registerVipScreenBlocs();
      h.center.show(const VipStates(requestState: RequestState.loaded, requestStateVipBag: RequestState.error));
      await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
        h.center.events.clear();
        expect(find.text(VipStrings.bagLoadFailed), findsOneWidget);
        await t.tap(find.text(VipStrings.tryAgain));
        await t.pump();
        expect(h.center.events.whereType<GetVipBagEvent>(), hasLength(1));
      });
    });

    testWidgets('an empty bag says so and offers the store', (t) async {
      final h = registerVipScreenBlocs();
      h.center.show(const VipStates(requestState: RequestState.loaded, requestStateVipBag: RequestState.loaded, vip: [], vipBag: []));
      await showVipScreen(t, const VipBagScreen(), dark: false, then: () async {
        expect(find.text(VipStrings.bagIsEmpty), findsOneWidget);
        expect(find.text(VipStrings.goToStore), findsOneWidget);
        expect(find.byType(AppItemTile), findsNothing);
      });
    });
  });

  group('the store', () {
    setUp(() {
      registerSpendPlaces();
      SpendGuard.quoteLoader = ({String? priceConfigKey}) async => const SpendQuote(balance: 5000000);
    });

    testWidgets('one tab per level, opening on the level that runs, with its price grouped and Renew', (t) async {
      registerVipScreenBlocs();
      await showVipScreen(t, const VipStoreScreen(), dark: true, then: () async {
        await t.pump(const Duration(milliseconds: 100));
        expect(find.text('VIP 1'), findsWidgets);
        expect(find.text('VIP 3'), findsWidgets);
        expect(find.text('2,500,000'), findsOneWidget);
        expect(find.text(VipStrings.renew), findsOneWidget, reason: 'it is the level he is on');
        expect(find.text(vipIncludesPrivileges(4, 5)), findsOneWidget);
      });
    });

    testWidgets('swiping to another level shows its price and Buy', (t) async {
      registerVipScreenBlocs();
      await showVipScreen(t, const VipStoreScreen(), dark: true, then: () async {
        await t.pump(const Duration(milliseconds: 100));
        await t.fling(find.byType(PageView), const Offset(-600, 0), 1500);
        await t.pumpAndSettle();
        expect(find.text('30,000'), findsOneWidget);
        expect(find.text(VipStrings.buy), findsOneWidget);
        expect(find.text(VipStrings.renew), findsNothing);
      });
    });

    testWidgets('a tap on a level tab goes to that level\'s page, and the bar follows it', (t) async {
      registerVipScreenBlocs(member: false);
      await showVipScreen(t, const VipStoreScreen(), dark: true, then: () async {
        await t.pump(const Duration(milliseconds: 100));
        expect(find.text('1,000,000'), findsOneWidget, reason: 'no level runs: the first tab');
        await t.tap(find.descendant(of: find.byType(AppTabBar), matching: find.text('VIP 3')));
        await t.pumpAndSettle();
        expect(find.text('30,000'), findsOneWidget);
        expect(find.text('1,000,000'), findsNothing);
      });
    });

    testWidgets('a balance below the price says how much is missing and offers Recharge, not Buy', (t) async {
      SpendGuard.quoteLoader = ({String? priceConfigKey}) async => const SpendQuote(balance: 1200000);
      registerVipScreenBlocs();
      await showVipScreen(t, const VipStoreScreen(), dark: true, then: () async {
        await t.pump(const Duration(milliseconds: 100));
        expect(find.text(VipStrings.youNeedMoreCoins.tr(namedArgs: {'amount': '1,300,000'})), findsOneWidget);
        expect(find.text(VipStrings.recharge), findsOneWidget);
        expect(find.text(VipStrings.buy), findsNothing);
        expect(find.text(VipStrings.renew), findsNothing);
      });
    });

    testWidgets('a server with no level shows the empty state and nothing to buy', (t) async {
      final h = registerVipScreenBlocs();
      h.center.show(const VipStates(requestState: RequestState.empty, requestStateVipBag: RequestState.empty, vip: [], vipBag: []));
      await showVipScreen(t, const VipStoreScreen(), dark: false, then: () async {
        expect(find.byType(AppEmptyState), findsOneWidget);
        expect(find.byType(AppStoreBottomBar), findsNothing);
      });
    });
  });

  group('the cubit', () {
    test('a privilege that is locked or has no button never reaches the server', () async {
      final answer = sampleVipSettings();
      final api = FakeVipCenterApi()
        ..settingsAnswer = VipSettingsData(level: answer.level, unlocked: 5, total: 6, rows: [...answer.rows, const VipSettingRow(type: 99, name: 'No button', unlocked: true)]);
      final cubit = VipCenterCubit(api);
      await cubit.loadSettings();
      final rows = cubit.state.settings.rows;
      await cubit.switchPrivilege(rows.firstWhere((r) => !r.unlocked), true);
      await cubit.switchPrivilege(rows.firstWhere((r) => r.unlocked && !r.switchable), false);
      expect(api.switched, isEmpty);
      await cubit.switchPrivilege(rows.firstWhere((r) => r.unlocked && r.switchable), false);
      expect(api.switched, hasLength(1));
      await cubit.close();
    });
  });

  group('what the screens decide', () {
    bag.VipBagItemEntity row(String state, {int? endsAt, int total = 30, int level = 1}) =>
        bag.VipBagItemEntity(targetId: level * 10 + state.length, state: state, endsAt: endsAt, totalDays: total, vip: bag.VipEntity(id: level, level: level));
    final now = DateTime.utc(2026, 11, 6, 12);
    int at(int days) => now.add(Duration(days: days)).millisecondsSinceEpoch ~/ 1000;

    test('the running one is the one with the word active and an end that has not passed', () {
      final rows = [row(bag.VipBagItemEntity.stateBag), row(bag.VipBagItemEntity.stateActive, endsAt: at(-1), level: 2), row(bag.VipBagItemEntity.stateActive, endsAt: at(5), level: 3)];
      expect(VipCenterLogic.running(rows, now: now)?.vip?.level, 3);
      expect(VipCenterLogic.running([row(bag.VipBagItemEntity.statePaused, endsAt: at(5))], now: now), isNull);
    });

    test('days left count a started day as a day, never started or ended is 0, no end is null', () {
      expect(VipCenterLogic.daysLeft(row('active', endsAt: now.add(const Duration(hours: 1)).millisecondsSinceEpoch ~/ 1000), now: now), 1);
      expect(VipCenterLogic.daysLeft(row('active', endsAt: at(12)), now: now), 12);
      expect(VipCenterLogic.daysLeft(row('bag'), now: now), 0);
      expect(VipCenterLogic.daysLeft(row('active', endsAt: at(-3)), now: now), 0);
      expect(VipCenterLogic.daysLeft(row('active', endsAt: 0), now: now), isNull);
    });

    test('the bar fills with what is left of the length', () {
      expect(VipCenterLogic.progress(row('active', endsAt: at(15)), now: now), 0.5);
      expect(VipCenterLogic.progress(row('active', endsAt: at(90)), now: now), 1.0);
      expect(VipCenterLogic.progress(row('active', endsAt: at(5), total: 0), now: now), isNull);
    });

    test('the bag lists what has not ended, the running one first, and only a waiting one can be given', () {
      final rows = [row('bag', level: 1), row('ended', level: 1), row('active', endsAt: at(2), level: 2), row('paused', endsAt: at(2), level: 1)];
      final shown = VipCenterLogic.bagRows(rows);
      expect(shown.map((r) => r.state), ['active', 'bag', 'paused']);
      expect(VipCenterLogic.bagRows(rows, level: 1).map((r) => r.state), ['bag', 'paused']);
      expect(VipCenterLogic.bagLevels(rows), [1, 2]);
      expect([for (final r in shown) VipCenterLogic.canGive(r)], [false, true, false]);
    });

    test('prices are written with their thousands grouped by the one formatter, the center keeps none of its own', () {
      expect(AppNum.full(0), '0');
      expect(AppNum.full(999), '999');
      expect(AppNum.full(1000), '1,000');
      expect(AppNum.full(2500000), '2,500,000');
      expect(File('lib/src/features/vip/presentation/center/vip_center_logic.dart').readAsStringSync(), isNot(contains('String grouped(')));
      expect(File('lib/src/features/vip/presentation/center/vip_store_screen.dart').readAsStringSync(), isNot(contains('.grouped(')));
    });

    test('the next level is the one just above, and what it adds is what the current one lacks', () {
      final levels = sampleVipLevels();
      expect(VipCenterLogic.next(levels, 1)?.level, 2);
      expect(VipCenterLogic.next(levels, 3), isNull);
      expect(VipCenterLogic.next(levels, null), isNull);
      expect(VipCenterLogic.addedBy(levels[1], levels[0]).map((p) => p.id), [3]);
      expect(VipCenterLogic.addedBy(levels[0], null).length, 3);
    });
  });
}
