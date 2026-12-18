import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:shimmer/shimmer.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// The ranking page: the period switch over the stage and the loading blocks over it.
///  - AppTabKind.onPicturePill: a segmented pill over a stage that is dark in both looks. Nothing in it follows the buyer's colour or the look.
///  - AppSkeleton(onPicture: true): the block is the dark look's text at 18%, because the text ink is dark in the light look and the block vanished.
const _stages = [('black', Color(0xFF000000)), ('dark grey', Color(0xFF3A3A3A)), ('mid grey', Color(0xFF5C5C5C))];

Future<void> _pump(WidgetTester tester, Color stage) async {
  tester.view.physicalSize = const Size(375, 812);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(kitHost(
    ColoredBox(
      color: stage,
      child: const Align(alignment: Alignment.topCenter, child: DefaultTabController(length: 4, child: AppTabBar(kind: AppTabKind.onPicturePill, labels: ['Hour', 'Day', 'Week', 'Month']))),
    ),
    scaffold: false,
  ));
}

void main() {
  forEveryIdentity('onPicturePill: the track, the fill and the inks are the dark look roles, the same in every identity and look', (tester, identity, look) async {
    await _pump(tester, _stages.first.$2);
    final bar = tester.widget<TabBar>(find.byType(TabBar));
    expect((bar.indicator! as BoxDecoration).color, AppRole.fixedDarkText, reason: 'the selected section is filled with the dark look text ($identity ${look.name})');
    expect(bar.labelColor, AppRole.fixedDarkBg);
    expect(bar.unselectedLabelColor, AppRole.fixedDarkText.withValues(alpha: 0.85));
    final track = tester.widget<Container>(find.byKey(appTabPicturePillTrackKey)).decoration! as BoxDecoration;
    expect(track.color, AppRole.shadow(0.35));
    expect((track.border! as Border).top.color, AppRole.fixedDarkText.withValues(alpha: 0.16));
    expect((track.border! as Border).top.width, 1);
    expect(contrast(bar.labelColor!, AppRole.fixedDarkText), greaterThanOrEqualTo(4.5), reason: 'the selected label on its fill');
  });

  for (final (name, stage) in _stages) {
    forEveryIdentity('onPicturePill over a $name stage: the idle label reads 4.5:1 on the track', (tester, identity, look) async {
      await _pump(tester, stage);
      final bar = tester.widget<TabBar>(find.byType(TabBar));
      final track = Color.alphaBlend(AppRole.shadow(0.35), stage);
      final idle = Color.alphaBlend(bar.unselectedLabelColor!, track);
      expect(contrast(idle, track), greaterThanOrEqualTo(4.5), reason: '$identity ${look.name}');
    });
  }

  testWidgets('onPicturePill: 36 tall, the four sections are the same width, and a tap moves the selection', (tester) async {
    await _pump(tester, _stages.first.$2);
    expect(tester.getSize(find.byKey(appTabPicturePillTrackKey)).height, 36.h);
    final centres = [for (final l in ['Hour', 'Day', 'Week', 'Month']) tester.getCenter(find.text(l)).dx];
    final track = tester.getRect(find.byKey(appTabPicturePillTrackKey));
    final section = (track.width - 4 - 2) / 4;
    for (var i = 0; i < 4; i++) {
      expect(centres[i], closeTo(track.left + 3 + section * (i + 0.5), 1.0), reason: 'section $i is a quarter of the track');
    }
    expect(DefaultTabController.of(tester.element(find.byType(TabBar))).index, 0);
    await tester.tap(find.text('Week'));
    await tester.pumpAndSettle();
    expect(DefaultTabController.of(tester.element(find.byType(TabBar))).index, 2);
  });

  testWidgets('onPicturePill: preferredSize is 36 tall', (tester) async {
    expect(const AppTabBar(kind: AppTabKind.onPicturePill, labels: ['a']).preferredSize.height, 36.h);
  });

  testWidgets('onPicturePill: after a tap on another tab the selected fill is the whole section wide, not the label wide', (tester) async {
    await _pump(tester, _stages.first.$2);
    await tester.tap(find.text('Week'));
    await tester.pumpAndSettle();
    final canvas = TestRecordingCanvas();
    final bar = tester.renderObject(find.byType(TabBar)) as RenderBox;
    bar.paint(TestRecordingPaintingContext(canvas), Offset.zero);
    final fills = [
      for (final c in canvas.invocations)
        if (c.invocation.memberName == #drawRRect) (c.invocation.positionalArguments[0] as RRect).outerRect,
    ];
    final track = tester.getRect(find.byKey(appTabPicturePillTrackKey));
    final section = (track.width - 4 - 2) / 4;
    expect(fills, isNotEmpty);
    expect(fills.last.width, closeTo(section, 1.0), reason: 'the section, not the label');
    expect(fills.last.width, greaterThan(tester.getSize(find.text('Week')).width + 8));
  });

  testWidgets('onPicturePill: four long Arabic labels on 360 stay whole: none cut, none under 12; when the four cannot share the track it scrolls', (tester) async {
    tester.view.physicalSize = const Size(360, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(kitHost(
      const Padding(
        padding: EdgeInsets.symmetric(horizontal: 20),
        child: DefaultTabController(length: 4, child: AppTabBar(kind: AppTabKind.onPicturePill, labels: ['كل ساعة', 'يومي', 'أسبوعي', 'شهري'])),
      ),
    ));
    expect(tester.takeException(), isNull);
    final track = tester.getRect(find.byKey(appTabPicturePillTrackKey));
    final bool scrolls = tester.widget<TabBar>(find.byType(TabBar)).isScrollable;
    for (final l in ['كل ساعة', 'يومي', 'أسبوعي', 'شهري']) {
      expect(tester.renderObject<RenderParagraph>(find.text(l)).didExceedMaxLines, isFalse, reason: l);
      expect(tester.widget<Text>(find.text(l)).style?.fontSize ?? DefaultTextStyle.of(tester.element(find.text(l))).style.fontSize!, greaterThanOrEqualTo(12), reason: l);
      if (!scrolls) {
        final r = tester.getRect(find.text(l));
        expect(r.left, greaterThanOrEqualTo(track.left));
        expect(r.right, lessThanOrEqualTo(track.right));
      }
    }
  });

  forEveryLook('AppSkeleton onPicture: the dark look text at 18%, whatever the look, and it shows on a dark stage', (tester, look) async {
    await tester.pumpWidget(kitHost(
      const ColoredBox(
        color: Color(0xFF000000),
        child: Row(children: [AppSkeleton(width: 100, height: 14, onPicture: true), AppSkeleton.circle(size: 52, onPicture: true), AppSkeleton.card(width: 50, height: 10, onPicture: true)]),
      ),
      scaffold: false,
    ));
    for (final s in tester.widgetList<Shimmer>(find.byType(Shimmer))) {
      final colors = (s.gradient as LinearGradient).colors;
      expect(colors.first, AppRole.fixedDarkText.withValues(alpha: 0.18), reason: look.toString());
      expect(colors[2], AppRole.fixedDarkText.withValues(alpha: 0.30), reason: '$look: the band is lighter than the block');
      expect(contrast(Color.alphaBlend(colors.first, const Color(0xFF000000)), const Color(0xFF000000)), greaterThanOrEqualTo(1.25), reason: '$look: the block on the stage');
    }
  });

  forEveryLook('AppSkeleton without onPicture is unchanged: the text ink at 12%', (tester, look) async {
    await tester.pumpWidget(kitHost(const AppSkeleton(width: 100, height: 14)));
    final colors = (tester.widget<Shimmer>(find.byType(Shimmer)).gradient as LinearGradient).colors;
    expect(colors.first, AppRole.textPrimary.withValues(alpha: 0.12));
  });
}
