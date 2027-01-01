import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/vip/presentation/bloc/buy_vip/buy_vip_event.dart';
import 'package:general/src/features/vip/presentation/bloc/vip_center/vip_center_event.dart';

/// a#91 (Maryam's 2nd review — the design itself, not a follow-up):
/// `PurchaseIntentKeyStore` is gone. Every purchase/gift/send request object
/// now mints its OWN idempotency key at construction — one per tap — and
/// never regenerates it for its own lifetime. This is what makes the three
/// required behaviors true simultaneously, checked here for every request
/// type that carries a key:
///
/// 1. Five taps (five constructions) -> five different keys.
/// 2. A network retry with no response reuses the SAME request object
///    (never constructs a new one) -> the same key, by construction.
/// 3. After a 4xx (or any other response), the NEXT tap is a NEW
///    construction -> a new key — nothing pins the old one around.
void main() {
  final factories = <String, String Function()>{
    'BuyVipEvent': () => BuyVipEvent(
          type: '0',
          vipId: '3',
          context: _FakeContext(),
        ).idempotencyKey,
    'SendVipEvent': () => SendVipEvent(
          toUserId: '7',
          targetId: 'u2',
          context: _FakeContext(),
        ).idempotencyKey,
  };

  for (final entry in factories.entries) {
    group(entry.key, () {
      test('five taps produce five different keys', () {
        final keys = List.generate(5, (_) => entry.value());
        expect(
          keys.toSet().length,
          5,
          reason: 'each construction is a fresh tap — reusing a key across '
              'unrelated taps is exactly the v1 regression (rapid '
              'double-tap AND deliberate repeat gifts both got coalesced)',
        );
      });

      test('a tap after this one gets a new key — nothing pins the old one',
          () {
        final first = entry.value();
        final second = entry.value();
        expect(second, isNot(first),
            reason: 'no shared store means nothing can accidentally keep a '
                'key alive past its own request, e.g. after a 4xx');
      });
    });
  }

  group('a network retry (no response at all) reuses the SAME object', () {
    test('BuyVipEvent keeps one key across as many reads as a retry needs',
        () {
      final event = BuyVipEvent(
        type: '0',
        vipId: '3',
        context: _FakeContext(),
      );

      final readAcrossRetries =
          List.generate(3, (_) => event.idempotencyKey);

      expect(readAcrossRetries.toSet().length, 1,
          reason: 'a connection-level retry (no response) must resend the '
              'SAME event/request object, never construct a new one — that '
              'is what keeps the key stable for a genuine retry without any '
              'shared store');
    });
  });
}

/// A BuildContext is never actually used by these constructors beyond being
/// stored — this satisfies the `required BuildContext context` parameter
/// without needing a widget tree or a mocking package.
class _FakeContext implements BuildContext {
  @override
  dynamic noSuchMethod(Invocation invocation) => throw UnimplementedError();
}
