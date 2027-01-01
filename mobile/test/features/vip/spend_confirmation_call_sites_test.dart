import 'dart:io';

import 'package:flutter/gestures.dart' show kDoubleTapTimeout;
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/vip/presentation/center/vip_store_screen.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_strings.dart';
import 'package:general/src/features/wallet/spend/spend_confirm_dialog.dart';
import 'package:general/src/features/wallet/spend/spend_guard.dart';
import 'package:general/src/features/wallet/spend/wallet_spend_places.dart';
import 'package:general/src/features/wallet/wallet_module.dart';
import 'package:general/src/features/wallet/wallet_routes.dart';

import 'vip_screen_harness.dart';

/// The real purchase button of the VIP store behind SpendGuard (#108): the request goes out exactly once after Confirm, never after Cancel, and
/// never on a short balance (the bar offers Recharge, which opens the wallet).
void main() {
  late Directory tmp;
  final opened = <String?>[];

  setUpAll(() async {
    tmp = await initVipTestHive();
  });

  tearDownAll(() async {
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  setUp(() {
    opened.clear();
    registerSpendPlaces();
    Places.register('wallet.open', walletOpenEntry);
    vipTestOnGenerateRoute = (s) {
      opened.add(s.name);
      return MaterialPageRoute(settings: s, builder: (_) => const Scaffold(body: SizedBox()));
    };
  });

  tearDown(() async {
    vipTestOnGenerateRoute = null;
    Places.clear();
    await GetIt.instance.reset();
  });

  /// AnimatedDialog's confirm button sits in an InkWell with onDoubleTap, so a tap resolves only after the double-tap window.
  Future<void> tapDialogButton(WidgetTester tester, String label) async {
    await tester.tap(find.text(label));
    await tester.pump(kDoubleTapTimeout + const Duration(milliseconds: 50));
    await tester.pumpAndSettle();
  }

  group('VIP store: Buy', () {
    Future<FakeBuy> withStore(WidgetTester t, {required int balance, required Future<void> Function() then}) async {
      SpendGuard.quoteLoader = ({String? priceConfigKey}) async => SpendQuote(balance: balance);
      final h = registerVipScreenBlocs(member: false);
      await showVipScreen(t, const VipStoreScreen(), dark: true, then: () async {
        await t.pump(const Duration(milliseconds: 100));
        await then();
      });
      return h.buy;
    }

    testWidgets('Confirm buys exactly once, at the confirmed price', (tester) async {
      final buy = await withStore(tester, balance: 8000000, then: () async {
        await tester.tap(find.text(VipStrings.buy));
        await tester.pumpAndSettle();
        expect(find.byType(SpendConfirmDialog), findsOneWidget);
        await tapDialogButton(tester, StringManager.confirm);
      });

      expect(buy.bought, hasLength(1));
      expect(buy.bought.single.vipId, '1');
      expect(buy.bought.single.price, 1000000);
    });

    testWidgets('Cancel buys nothing', (tester) async {
      final buy = await withStore(tester, balance: 8000000, then: () async {
        await tester.tap(find.text(VipStrings.buy));
        await tester.pumpAndSettle();
        await tester.tap(find.text(StringManager.cancel));
        await tester.pumpAndSettle();
        expect(find.byType(SpendConfirmDialog), findsNothing);
      });

      expect(buy.bought, isEmpty);
    });

    testWidgets('a short balance offers Recharge, which opens the wallet, and buys nothing', (tester) async {
      final buy = await withStore(tester, balance: 1200, then: () async {
        expect(find.text(VipStrings.buy), findsNothing);
        await tester.tap(find.text(VipStrings.recharge));
        await tester.pumpAndSettle();
      });

      expect(buy.bought, isEmpty);
      expect(opened, contains(WalletRoutes.coinsPage));
    });
  });
}
