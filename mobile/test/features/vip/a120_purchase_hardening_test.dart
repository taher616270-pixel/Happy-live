import 'package:general/src/features/vip/vip_parameters.dart';
import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:general/src/features/payment_google_play/presentation/view/in_app_purchases.dart';
import 'package:general/src/features/vip/domain/repository/vip_base_repository.dart';
import 'package:general/src/features/vip/domain/use_case/buy_vip_use_case.dart';
import 'package:general/src/features/vip/presentation/bloc/buy_vip/buy_vip_bloc.dart';
import 'package:general/src/features/vip/presentation/bloc/buy_vip/buy_vip_event.dart';

/// a#120 (Maryam's 3rd review of a#91) — a disabled button is a UI
/// convention, not a lock. This proves the REAL lock: [droppable()] means a
/// second BuyVipEvent dispatched while the first is still being handled
/// never reaches the repository at all, regardless of what the UI did or
/// didn't disable.
class _DelayedVipRepo implements VipBaseRepository {
  int buyVipCalls = 0;
  final Completer<void> gate = Completer<void>();

  @override
  ResultFuture<String> buyVip(BuyVipParameter buyVipParameter) async {
    buyVipCalls++;
    await gate.future;
    return const Right('ok');
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => throw UnimplementedError();
}

class _FakeContext implements BuildContext {
  @override
  bool get mounted => true;

  @override
  dynamic noSuchMethod(Invocation invocation) => throw UnimplementedError();
}

/// a#120 — proves PurchaseService actually restores pending purchases when
/// the app comes back to the foreground, not just when the store screen
/// happens to reopen.
class _SpyPurchaseService extends PurchaseService {
  int restoreCalls = 0;

  @override
  Future<void> restorePendingPurchases() async {
    restoreCalls++;
  }
}

void main() {
  group('droppable() is a real lock on single-purchase events', () {
    test('a second BuyVipEvent while one is in flight never reaches the '
        'repository', () async {
      final repo = _DelayedVipRepo();
      final bloc = BuyVipBloc(
        buyVipUseCase: BuyVipUseCase(vipBaseRepository: repo),
      );
      addTearDown(bloc.close);

      bloc.add(BuyVipEvent(type: '0', vipId: '3', context: _FakeContext()));
      bloc.add(BuyVipEvent(type: '0', vipId: '3', context: _FakeContext()));

      // Give the bloc's event loop a turn to start processing the first
      // event (and, if droppable() were missing, the second too) before the
      // first ever resolves.
      await Future.delayed(const Duration(milliseconds: 20));

      expect(
        repo.buyVipCalls,
        1,
        reason: 'droppable() must ignore the second event outright while '
            'the first is still in flight — a disabled button alone cannot '
            'guarantee this (a rebuild mid-tap, or two separate widgets, '
            'could still fire two)',
      );

      // Deliberately never completed: this test only needs to observe the
      // call count while the first request is still in flight — completing
      // it would run the bloc's success path, which shows a toast that
      // needs a real widget tree.
    });
  });

  group('PurchaseService restores pending purchases on resume (a#120)', () {
    test('AppLifecycleState.resumed triggers restorePendingPurchases()',
        () async {
      final service = _SpyPurchaseService();

      // Force an actual value change — ValueNotifier only notifies
      // listeners when the value differs from the current one.
      AppLifecycleSignal.state.value = AppLifecycleState.paused;
      AppLifecycleSignal.state.value = AppLifecycleState.resumed;

      expect(
        service.restoreCalls,
        greaterThanOrEqualTo(1),
        reason: 'a purchase can go pending while the app is backgrounded '
            '(e.g. approving payment in the Play Store app) — waiting for '
            'the store screen to reopen is not enough',
      );
    });

    test('a non-resumed transition does not trigger a restore', () async {
      final service = _SpyPurchaseService();

      AppLifecycleSignal.state.value = AppLifecycleState.resumed;
      AppLifecycleSignal.state.value = AppLifecycleState.inactive;
      final callsAfterInactive = service.restoreCalls;
      AppLifecycleSignal.state.value = AppLifecycleState.paused;

      expect(service.restoreCalls, callsAfterInactive,
          reason: 'only resumed means the app is actually back in front of '
              'the user');
    });
  });
}
