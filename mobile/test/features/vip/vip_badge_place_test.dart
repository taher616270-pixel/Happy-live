import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/features/vip/presentation/view/components/vip_badge.dart';

void main() {
  testWidgets('the vip.badge entry draws a VipBadge from the reader values', (t) async {
    final builder = vipBadgeEntry.get<PlaceWidgetBuilder>('builder')!;
    late Widget made;
    await t.pumpWidget(Builder(builder: (context) {
      made = builder(context, {'image': 'v.png', 'width': 35, 'height': 15});
      return const SizedBox();
    }));
    final badge = made as VipBadge;
    expect(badge.image, 'v.png');
    expect(badge.width, 35.0);
    expect(badge.height, 15.0);
    expect(vipBadgeEntry.id, 'vip');
  });
}
