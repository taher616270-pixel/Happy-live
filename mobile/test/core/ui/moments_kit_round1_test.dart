import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// The moments screens: the status cards show the first letter when there is no picture, the letter
/// reads on every disc (white on the dark look's green #06A779 was 3.08:1), and the search box shows its focus as the 1.5px edge alone.
void main() {
  group('AppStatusStrip without a picture', () {
    testWidgets('a card with no picture shows the first letter of the person, and "mine" uses the person, not the label', (tester) async {
      tester.view.physicalSize = const Size(375, 812);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(kitHost(const AppStatusStrip(items: [
        AppStatusItem(name: 'My status', personName: 'Sara Ali', canAdd: true),
        AppStatusItem(name: 'Noura', state: AppRingState.unseen),
        AppStatusItem(name: 'كريم', state: AppRingState.seen),
      ])));
      expect(find.descendant(of: find.byKey(const ValueKey('status_item')), matching: find.text('S')), findsOneWidget);
      expect(find.descendant(of: find.byKey(const ValueKey('status_item')), matching: find.text('N')), findsOneWidget);
      expect(find.descendant(of: find.byKey(const ValueKey('status_item')), matching: find.text('ك')), findsOneWidget);
      expect(find.descendant(of: find.byKey(const ValueKey('status_item')), matching: find.text('M')), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('a given picture is still drawn as it is', (tester) async {
      tester.view.physicalSize = const Size(375, 812);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(kitHost(const AppStatusStrip(items: [
        AppStatusItem(name: 'Noura', avatar: SizedBox(key: ValueKey('pic'), width: 28, height: 28)),
      ])));
      expect(find.byKey(const ValueKey('pic')), findsOneWidget);
      expect(find.text('N'), findsNothing);
    });
  });

  forEveryIdentity('the letter of InitialsAvatar reads 4.5:1 on every disc', (tester, identity, look) async {
    final names = [for (int c = 0x41; c <= 0x5A; c++) '${String.fromCharCode(c)}name', 'ش', 'ن', 'Ahmed', 'Mona', 'Karim', 'Noura'];
    await tester.pumpWidget(kitHost(Wrap(children: [for (final n in names) InitialsAvatar(name: n, size: 40)])));
    final seen = <int>{};
    for (final avatar in tester.widgetList<InitialsAvatar>(find.byType(InitialsAvatar))) {
      final box = tester.widget<Container>(find.descendant(of: find.byWidget(avatar), matching: find.byType(Container)).first);
      final disc = (box.decoration! as BoxDecoration).color!;
      final ink = tester.widget<Text>(find.descendant(of: find.byWidget(avatar), matching: find.byType(Text)).first).style!.color!;
      seen.add(disc.toARGB32());
      expect(contrast(ink, disc), greaterThanOrEqualTo(4.5), reason: '${avatar.name} on ${disc.toARGB32().toRadixString(16)} ($identity, ${look.name})');
    }
    expect(seen.length, greaterThan(3), reason: 'the names cover several discs');
  });

  testWidgets('the dark default: the green disc takes the dark ink (onAccent), not white', (tester) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    AppThemeMode.setForTest(ThemeChoice.dark);
    PanelColors.install({'dark': {'avatar_initials_1': '#06A779'}});
    await tester.pumpWidget(kitHost(const InitialsAvatar(name: 'x', size: 40)));
    final disc = (tester.widget<Container>(find.descendant(of: find.byType(InitialsAvatar), matching: find.byType(Container)).first).decoration! as BoxDecoration).color!;
    if (disc == const Color(0xFF06A779)) {
      final ink = tester.widget<Text>(find.descendant(of: find.byType(InitialsAvatar), matching: find.byType(Text)).first).style!.color!;
      expect(contrast(ink, disc), greaterThanOrEqualTo(4.5));
      expect(ink, isNot(const Color(0xFFFFFFFF)));
    }
  });

  group('AppSearchField focus', () {
    Future<void> focused(WidgetTester tester) async {
      await tester.pumpWidget(kitHost(const Padding(padding: EdgeInsets.all(16), child: AppSearchField(autofocus: true, hint: 'Search'))));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));
    }

    forEveryIdentity('focused: no halo around the box, and the 1.5px edge reads 3:1 on the page and on the field', (tester, identity, look) async {
      await focused(tester);
      final halos = tester.widgetList<DecoratedBox>(find.descendant(of: find.byType(AppSearchField), matching: find.byType(DecoratedBox)));
      for (final b in halos) {
        final d = b.decoration;
        expect(d is BoxDecoration ? (d.boxShadow ?? const []) : const [], isEmpty, reason: 'no halo ($identity, ${look.name})');
      }
      final dec = tester.widget<InputDecorator>(find.byType(InputDecorator)).decoration;
      final edge = dec.focusedBorder!.borderSide;
      expect(edge.width, 1.5);
      expect(contrast(edge.color, ColorManager.scaffoldBg), greaterThanOrEqualTo(3.0), reason: 'on the page ($identity, ${look.name})');
      expect(contrast(edge.color, dec.fillColor!), greaterThanOrEqualTo(3.0), reason: 'on the field ($identity, ${look.name})');
    });
  });
}
