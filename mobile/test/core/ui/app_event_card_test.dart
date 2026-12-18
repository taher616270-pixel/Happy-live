import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

Widget _card(AppEventCardState state, {VoidCallback? onTap, String title = 'Star of the week', String? subtitle = 'Shine this week'}) => Padding(
      padding: const EdgeInsets.all(16),
      child: AppEventCard(
        title: title,
        subtitle: subtitle,
        art: const SizedBox(key: ValueKey('art'), width: 192, height: 192, child: ColoredBox(color: Color(0xFFCC8800))),
        state: state,
        stateLabel: switch (state) {
          AppEventCardState.running => 'Running',
          AppEventCardState.upcoming => 'Upcoming',
          AppEventCardState.ended => 'Ended',
        },
        countdown: 'Ends in 6 days 19 hours',
        onTap: onTap,
      ),
    );

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    for (final state in AppEventCardState.values) {
      testWidgets('${state.name} card in $look: tile, chip tone, minimum height', (tester) async {
        AppThemeMode.setForTest(look);
        await tester.pumpWidget(kitHost(_card(state)));

        expect(find.text('Star of the week'), findsOneWidget);
        expect(find.text('Shine this week'), findsOneWidget);
        expect(find.text('Ends in 6 days 19 hours'), findsOneWidget);
        final chip = tester.widget<AppChip>(find.byType(AppChip));
        expect(chip.tone, state == AppEventCardState.running ? AppChipTone.accent : AppChipTone.neutral);
        expect(tester.getSize(find.byType(AppCard)).height, greaterThanOrEqualTo(104));
        final tile = find.byWidgetPredicate((w) => w is Container && w.decoration is BoxDecoration && (w.decoration as BoxDecoration).color == AppRole.accentSoft);
        expect(tester.getSize(tile), Size(80.w, 80.w));
        expect(tester.getSize(find.byType(FittedBox)), Size(64.w, 64.w));
        // The text keeps its full ink on an ended card; only the art is faded.
        final ink = tester.widget<Text>(find.text('Star of the week')).style!.color!;
        expect(ink.a, 1.0);
        expect(find.byType(ColorFiltered), state == AppEventCardState.ended ? findsOneWidget : findsNothing);
        expect(find.byType(Opacity), state == AppEventCardState.ended ? findsOneWidget : findsNothing);
      });
    }
  }

  testWidgets('an ended card draws its art at 60% opacity and half saturation, in one semantics node', (tester) async {
    final handle = tester.ensureSemantics();
    await tester.pumpWidget(kitHost(_card(AppEventCardState.ended, onTap: () {})));

    expect(tester.widget<Opacity>(find.byType(Opacity)).opacity, 0.6);
    // Half saturation: 0.5 of the colour plus 0.5 of its luminance (0.2126, 0.7152, 0.0722) on every row.
    expect(
      tester.widget<ColorFiltered>(find.byType(ColorFiltered)).colorFilter,
      const ColorFilter.matrix(<double>[
        0.6063, 0.3575, 0.0361, 0, 0, //
        0.1063, 0.8575, 0.0361, 0, 0, //
        0.1063, 0.3575, 0.5361, 0, 0, //
        0, 0, 0, 1, 0,
      ]),
    );
    // The chip and the countdown are read inside the card's own label, not as nodes of their own.
    expect(tester.widget<Semantics>(find.descendant(of: find.byType(AppEventCard), matching: find.byType(Semantics)).first).excludeSemantics, isTrue);
    final node = tester.getSemantics(find.byType(AppEventCard));
    expect(node.label, 'Star of the week, Ended, Ends in 6 days 19 hours');
    var children = 0;
    node.visitChildren((_) {
      children++;
      return true;
    });
    expect(children, 0);
    handle.dispose();
  });

  testWidgets('the chip keeps a horizontal padding of 8 to 10 dp', (tester) async {
    await tester.pumpWidget(kitHost(_card(AppEventCardState.running)));
    final padding = tester.widget<Padding>(find.descendant(of: find.byType(AppChip), matching: find.byType(Padding)).first).padding.resolve(TextDirection.ltr);
    expect(padding.left, inInclusiveRange(8.w, 10.w));
    expect(padding.right, inInclusiveRange(8.w, 10.w));
  });

  testWidgets('RTL: art at the right, chevron on the left; LTR the other way', (tester) async {
    for (final dir in [TextDirection.rtl, TextDirection.ltr]) {
      await tester.pumpWidget(kitHost(_card(AppEventCardState.running), dir: dir));
      final art = tester.getCenter(find.byKey(const ValueKey('art'))).dx;
      final chevron = tester.getCenter(find.byType(ForwardChevron)).dx;
      expect(art > chevron, dir == TextDirection.rtl, reason: '$dir');
      final icon = tester.widget<Icon>(find.descendant(of: find.byType(ForwardChevron), matching: find.byType(Icon)));
      expect(icon.icon!.matchTextDirection, isTrue, reason: '$dir');
    }
  });

  testWidgets('a long title takes two lines and the card grows; the tap and the semantics label work', (tester) async {
    final handle = tester.ensureSemantics();
    var taps = 0;
    await tester.pumpWidget(kitHost(_card(AppEventCardState.upcoming, onTap: () => taps++, title: 'A very long title of an occasion that needs more than one line to be read in full on a phone')));
    expect(tester.getSize(find.byType(AppCard)).height, greaterThan(104));
    final title = tester.widget<Text>(find.textContaining('A very long title'));
    expect(title.maxLines, 2);
    await tester.tap(find.byType(AppEventCard));
    expect(taps, 1);
    final node = tester.getSemantics(find.byType(AppEventCard));
    expect(node.label, contains('Upcoming'));
    expect(node.label, contains('Ends in 6 days 19 hours'));
    handle.dispose();
  });

  testWidgets('no sentence and no countdown: only the title and the chip', (tester) async {
    await tester.pumpWidget(kitHost(const AppEventCard(title: 'T', art: SizedBox(), state: AppEventCardState.ended, stateLabel: 'Ended')));
    expect(find.byIcon(Icons.schedule_outlined), findsNothing);
    expect(find.text('Ended'), findsOneWidget);
  });

  testWidgets('the skeleton has the card shape: art tile, three bars, the minimum height', (tester) async {
    await tester.pumpWidget(kitHost(const AppEventCardSkeleton()));
    expect(find.byType(AppSkeleton), findsNWidgets(4));
    expect(tester.getSize(find.byType(AppCard)).height, greaterThanOrEqualTo(104));
    expect(find.byType(AppChip), findsNothing);
  });
}
