import 'package:general/src/features/family/family_strings.dart';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/family/presentation/manger_family/view/components/family_create_button.dart';

/// The create button printed "Create ( coins)" whenever the held
/// family price was blank, and the server refuses the create anyway while the
/// price is not positive. It now shows the price the server charges, and when
/// there is none it is disabled and says so.
void main() {
  late Directory tmp;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_family_button_test');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  Widget app(Widget home) => ScreenUtilInit(
        designSize: const Size(390, 844),
        builder: (_, __) => MaterialApp(home: Scaffold(body: Center(child: home))),
      );

  Future<void> pumpButton(
    WidgetTester tester, {
    required String? held,
    required Future<int?> Function() live,
    required VoidCallback onPressed,
  }) async {
    await tester.pumpWidget(app(FamilyCreateButton(
      heldPrice: held,
      loadPrice: live,
      onPressed: onPressed,
    )));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 20));
  }

  ElevatedButton button(WidgetTester tester) =>
      tester.widget<ElevatedButton>(find.byType(ElevatedButton));

  final price = '${FamilyStrings.create.tr()} (500000 ${FamilyStrings.coins.tr()})';
  final unavailable = FamilyStrings.familyCreateUnavailable.tr();

  testWidgets('a held 500000 shows the price and the button works',
      (tester) async {
    var taps = 0;
    await pumpButton(tester,
        held: '500000', live: () async => 500000, onPressed: () => taps++);
    expect(find.text(price), findsOneWidget);
    expect(button(tester).onPressed, isNotNull);
    await tester.tap(find.byType(ElevatedButton));
    expect(taps, 1);
  });

  testWidgets('a blank held price is filled from the live read',
      (tester) async {
    await pumpButton(tester,
        held: '', live: () async => 500000, onPressed: () {});
    expect(find.text(price), findsOneWidget,
        reason: 'the live config read supplies what my-data lost');
    expect(find.textContaining('( '), findsNothing,
        reason: 'never a label with a hole in it');
    expect(button(tester).onPressed, isNotNull);
  });

  testWidgets('no price anywhere: disabled, says so, never "( coins)"',
      (tester) async {
    var taps = 0;
    await pumpButton(tester,
        held: '', live: () async => null, onPressed: () => taps++);
    expect(find.text(unavailable), findsOneWidget);
    expect(find.textContaining(FamilyStrings.coins.tr()), findsNothing);
    expect(button(tester).onPressed, isNull);
    await tester.tap(find.byType(ElevatedButton), warnIfMissed: false);
    expect(taps, 0);
  });

  testWidgets('a price of 0 is "not available", not free', (tester) async {
    await pumpButton(tester,
        held: '0', live: () async => 0, onPressed: () {});
    expect(find.text(unavailable), findsOneWidget);
    expect(button(tester).onPressed, isNull);
  });

  testWidgets('while the live read is out and nothing is held it waits',
      (tester) async {
    await tester.pumpWidget(app(FamilyCreateButton(
      heldPrice: '',
      loadPrice: () => Future<int?>.delayed(
          const Duration(milliseconds: 500), () => 500000),
      onPressed: () {},
    )));
    await tester.pump();
    expect(find.text(unavailable), findsNothing,
        reason: 'not "unavailable" before the read answered');
    expect(button(tester).onPressed, isNull);
    await tester.pump(const Duration(milliseconds: 600));
    expect(find.text(price), findsOneWidget);
    expect(button(tester).onPressed, isNotNull);
  });

  testWidgets('a live answer that is not positive closes a stale held price',
      (tester) async {
    var taps = 0;
    await pumpButton(tester,
        held: '500000', live: () async => null, onPressed: () => taps++);
    expect(find.text(unavailable), findsOneWidget,
        reason: 'the server answered "no price": it refuses the create, so the '
            'older held price is stale');
    expect(button(tester).onPressed, isNull);
    await tester.tap(find.byType(ElevatedButton), warnIfMissed: false);
    expect(taps, 0);

    await pumpButton(tester,
        held: '500000', live: () async => 0, onPressed: () => taps++);
    expect(find.text(unavailable), findsOneWidget);
    expect(button(tester).onPressed, isNull);
  });

  testWidgets('a failed read with nothing held offers a retry, not "closed"',
      (tester) async {
    var reads = 0;
    var taps = 0;
    await pumpButton(tester, held: '', live: () async {
      reads++;
      if (reads == 1) throw StateError('offline');
      return 500000;
    }, onPressed: () => taps++);
    expect(find.text(StringManager.tryAgain.tr()), findsOneWidget);
    expect(find.text(unavailable), findsNothing,
        reason: 'an unknown price is not a closed feature');
    expect(taps, 0);

    await tester.tap(find.byType(ElevatedButton));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 20));
    expect(reads, 2);
    expect(find.text(price), findsOneWidget,
        reason: 'the retry read the live price');
    expect(button(tester).onPressed, isNotNull);
  });

  testWidgets('a held price stays usable when the live read fails',
      (tester) async {
    await pumpButton(tester,
        held: '500000',
        live: () async => throw StateError('offline'),
        onPressed: () {});
    expect(find.text(price), findsOneWidget);
    expect(button(tester).onPressed, isNotNull);
  });
}
