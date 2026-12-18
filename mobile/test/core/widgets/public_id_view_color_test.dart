import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/index.dart';

/// The colour of the ordinary ID line and of its copy icon.
///
/// `textStyle` is documented as the look of the line, but the view painted the line in `plainColor ?? secondaryText` whatever colour the
/// style carried: 15 screens (agency, banned, charge agency, family, live, lucky box, pk, room) give `colorExt(...)` in it and got the grey,
/// and the callers that wanted the colour learned to repeat it in `plainColor`. The colour of the style now counts;
/// `plainColor` still wins; with neither the line is the secondary text, as before.
void main() {
  tearDown(Places.clear);

  const mine = Color(0xFF123456);
  const other = Color(0xFF654321);

  Future<void> draw(WidgetTester tester, PublicIdView view) async {
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(home: Scaffold(body: view)),
    ));
    await tester.pump();
  }

  TextStyle line(WidgetTester tester) => tester.widget<Text>(find.text('ID: 1234567')).style!;
  Color? copyIcon(WidgetTester tester) => tester.widget<Icon>(find.byIcon(Icons.copy)).color;

  testWidgets('no style and no plainColor: the secondary text, the icon a lighter step of it (the default look)', (tester) async {
    await draw(tester, const PublicIdView(value: '1234567', animate: false));
    expect(line(tester).color, ColorManager.secondaryText);
    expect(copyIcon(tester), AppRole.textSecondary.withValues(alpha: 0.70));
  });

  testWidgets('the colour the caller gives in textStyle is the colour of the line and of the copy icon', (tester) async {
    await draw(tester, const PublicIdView(value: '1234567', animate: false, textStyle: TextStyle(fontSize: 11, color: mine)));
    expect(line(tester).color, mine);
    expect(line(tester).fontSize, 11);
    expect(copyIcon(tester), mine);
  });

  testWidgets('plainColor wins over the colour of textStyle', (tester) async {
    await draw(tester, const PublicIdView(value: '1234567', animate: false, textStyle: TextStyle(color: mine), plainColor: other));
    expect(line(tester).color, other);
    expect(copyIcon(tester), other);
  });

  testWidgets('a textStyle with no colour in it (only a size) keeps the secondary text', (tester) async {
    await draw(tester, const PublicIdView(value: '1234567', animate: false, textStyle: TextStyle(fontSize: 11)));
    expect(line(tester).color, ColorManager.secondaryText);
    expect(line(tester).fontSize, 11);
    expect(copyIcon(tester), AppRole.textSecondary.withValues(alpha: 0.70));
  });

  testWidgets('a copyable-off line draws no icon and still takes the colour', (tester) async {
    await draw(tester, const PublicIdView(value: '1234567', animate: false, copyable: false, textStyle: TextStyle(color: mine)));
    expect(line(tester).color, mine);
    expect(find.byIcon(Icons.copy), findsNothing);
  });

  group('the filler of the public ID place is handed the same colour', () {
    PublicIdLine? seen;

    setUp(() {
      seen = null;
      Places.register(
        publicIdPlace,
        PlaceEntry(id: 'probe', feature: 'probe', data: {
          'line': (PublicIdLine l) {
            seen = l;
            return const SizedBox(key: ValueKey('filled'));
          },
        }),
      );
    });

    testWidgets('the colour of textStyle', (tester) async {
      await draw(tester, const PublicIdView(value: '1234567', extras: UserExtras({'k': 1}), animate: false, textStyle: TextStyle(color: mine)));
      expect(find.byKey(const ValueKey('filled')), findsOneWidget);
      expect(seen!.plainColor, mine);
    });

    testWidgets('plainColor wins', (tester) async {
      await draw(tester, const PublicIdView(value: '1234567', extras: UserExtras({'k': 1}), animate: false, textStyle: TextStyle(color: mine), plainColor: other));
      expect(seen!.plainColor, other);
    });

    testWidgets('no colour given: none handed on, the filler uses its own default', (tester) async {
      await draw(tester, const PublicIdView(value: '1234567', extras: UserExtras({'k': 1}), animate: false));
      expect(seen!.plainColor, isNull);
    });
  });
}
