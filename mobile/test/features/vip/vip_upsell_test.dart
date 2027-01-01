import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/vip/vip_upsell.dart';

void main() {
  tearDown(VipUpsell.clear);

  testWidgets('no VIP feature: open does nothing', (tester) async {
    late BuildContext ctx;
    await tester.pumpWidget(Builder(builder: (c) {
      ctx = c;
      return const SizedBox();
    }));
    expect(VipUpsell.available, isFalse);
    VipUpsell.open(ctx, level: 3);
  });

  testWidgets('the provided opener gets the context and the level', (tester) async {
    late BuildContext ctx;
    await tester.pumpWidget(Builder(builder: (c) {
      ctx = c;
      return const SizedBox();
    }));
    final seen = <int?>[];
    BuildContext? seenContext;
    VipUpsell.provide((c, level) {
      seenContext = c;
      seen.add(level);
    });
    VipUpsell.open(ctx, level: 3);
    VipUpsell.open(ctx);
    expect(seen, [3, null]);
    expect(seenContext, same(ctx));
  });

  testWidgets('providing twice replaces, clear forgets', (tester) async {
    late BuildContext ctx;
    await tester.pumpWidget(Builder(builder: (c) {
      ctx = c;
      return const SizedBox();
    }));
    var a = 0, b = 0;
    VipUpsell.provide((_, __) => a++);
    VipUpsell.provide((_, __) => b++);
    VipUpsell.open(ctx);
    expect([a, b], [0, 1]);
    VipUpsell.clear();
    VipUpsell.open(ctx);
    expect(b, 1);
  });
}
