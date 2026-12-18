import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

import 'conversation_kit_helpers.dart';

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  forEveryLook('AppMiniLabel: every tone reads 3:1 on its own fill over the surface', (tester, look) async {
    await tester.pumpWidget(kitHost(Wrap(children: [
      for (final t in AppMiniLabelTone.values) AppMiniLabel(label: t.name, tone: t),
    ])));
    for (final t in AppMiniLabelTone.values) {
      final (fill, ink) = AppMiniLabel(label: 'x', tone: t).colors;
      expect(contrast(ink, Color.alphaBlend(fill, AppRole.surface)), greaterThanOrEqualTo(3.0), reason: t.name);
      expect(find.text(t.name), findsOneWidget);
    }
  });

  forEveryLook('AppAvatarRing: unseen is the accent edge, seen the border colour, none transparent at the same size', (tester, look) async {
    Future<(Color, Size)> measure(AppRingState s) async {
      await tester.pumpWidget(kitHost(Center(child: AppAvatarRing(state: s, child: const SizedBox(width: 40, height: 40)))));
      final d = tester.widget<DecoratedBox>(find.byKey(const ValueKey('avatar_ring'))).decoration as BoxDecoration;
      return ((d.border as Border).top.color, tester.getSize(find.byKey(const ValueKey('avatar_ring'))));
    }

    final unseen = await measure(AppRingState.unseen);
    final seen = await measure(AppRingState.seen);
    final none = await measure(AppRingState.none);
    expect(unseen.$1, AppRole.accentEdge);
    expect(seen.$1, AppAvatarRing.seenColor);
    expect(unseen.$1, isNot(seen.$1));
    expect(none.$1.a, 0);
    expect(none.$2, unseen.$2);
  });
}
