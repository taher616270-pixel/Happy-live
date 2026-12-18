import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// The VIP pages: the border of a field in error, the "short by" line on the dark bar, an empty dialog text and the corners of
/// a picture backdrop.
void main() {
  List<int> rgb(Color c) => [(c.r * 255).round(), (c.g * 255).round(), (c.b * 255).round()];

  Future<(ByteData, int)> capture(WidgetTester tester, GlobalKey boundary) async {
    late (ByteData, int) pixels;
    await tester.runAsync(() async {
      final image = await (boundary.currentContext!.findRenderObject()! as RenderRepaintBoundary).toImage(pixelRatio: 1);
      pixels = ((await image.toByteData(format: ui.ImageByteFormat.rawRgba))!, image.width);
    });
    return pixels;
  }

  List<int> at((ByteData, int) img, int x, int y) {
    final o = (y * img.$2 + x) * 4;
    return [img.$1.getUint8(o), img.$1.getUint8(o + 1), img.$1.getUint8(o + 2)];
  }

  Widget framed(GlobalKey key, Widget child) => kitHost(
        Align(alignment: Alignment.topLeft, child: RepaintBoundary(key: key, child: SizedBox(width: 300, child: child))),
      );

  group('AppTextField: the border drawn is danger while the field shows an error', () {
    forEveryIdentity('errorText: the left edge of the box is the danger colour, not the idle grey', (tester, identity, look) async {
      final key = GlobalKey();
      await tester.pumpWidget(framed(key, const AppTextField(hint: 'code', errorText: 'No user has this ID')));
      await tester.pump();
      final box = tester.getRect(find.byType(TextFormField));
      final img = await capture(tester, key);
      final y = box.center.dy.round();
      final want = rgb(AppRole.danger);
      final edge = [for (var x = 0; x < 4; x++) at(img, x, y)];
      expect(edge.any((p) => (p[0] - want[0]).abs() + (p[1] - want[1]).abs() + (p[2] - want[2]).abs() < 24), isTrue,
          reason: '$identity, ${look.name}: want $want, got $edge');
    });

    forEveryIdentity('the same box without an error keeps the idle edge', (tester, identity, look) async {
      final key = GlobalKey();
      await tester.pumpWidget(framed(key, const AppTextField(hint: 'code')));
      await tester.pump();
      final box = tester.getRect(find.byType(TextFormField));
      final img = await capture(tester, key);
      final y = box.center.dy.round();
      final danger = rgb(AppRole.danger);
      final edge = [for (var x = 0; x < 4; x++) at(img, x, y)];
      expect(edge.any((p) => (p[0] - danger[0]).abs() + (p[1] - danger[1]).abs() + (p[2] - danger[2]).abs() < 24), isFalse);
    });
  });

  Widget realTheme(GlobalKey key, Widget child) => ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => MaterialApp(
          theme: LightTheme.theme,
          home: Scaffold(body: Align(alignment: Alignment.topLeft, child: RepaintBoundary(key: key, child: SizedBox(width: 300, child: child)))),
        ),
      );

  void edgeIsDanger(WidgetTester tester, (ByteData, int) img, String where) {
    final box = tester.getRect(find.byType(TextFormField));
    final y = box.center.dy.round();
    final want = rgb(AppRole.danger);
    final x0 = box.left.floor() - 1;
    final edge = [for (var x = x0; x < x0 + 4; x++) at(img, x, y)];
    expect(edge.any((p) => (p[0] - want[0]).abs() + (p[1] - want[1]).abs() + (p[2] - want[2]).abs() < 24), isTrue, reason: '$where: want $want, got $edge');
  }

  group('the recipient sheet and the real theme', () {
    forEveryIdentity('AppRecipientSheet not found: the field edge is danger', (tester, identity, look) async {
      final key = GlobalKey();
      await tester.pumpWidget(realTheme(
        key,
        AppRecipientSheet(
          thumb: const SizedBox(),
          title: 'VIP 1',
          primaryLabel: 'Use now',
          fieldLabel: 'ID',
          controller: TextEditingController(text: '99'),
          lookup: AppRecipientLookup.notFound,
          notFoundText: 'No user has this ID',
          sendLabel: 'Send',
          onPrimary: () {},
        ),
      ));
      await tester.pump();
      edgeIsDanger(tester, await capture(tester, key), '$identity, ${look.name}');
    });

    forEveryIdentity('AppTextField errorText under the real theme: the edge is danger', (tester, identity, look) async {
      final key = GlobalKey();
      await tester.pumpWidget(realTheme(key, const AppTextField(hint: 'code', errorText: 'No user has this ID')));
      await tester.pump();
      edgeIsDanger(tester, await capture(tester, key), '$identity, ${look.name}');
    });
  });

  group('typing an id that is not found (focused, then the error arrives)', () {
    forEveryIdentity('the edge is danger on the very frame the not-found error arrives', (tester, identity, look) async {
      final key = GlobalKey();
      final lookup = ValueNotifier(AppRecipientLookup.idle);
      final c = TextEditingController();
      await tester.pumpWidget(realTheme(
        key,
        ValueListenableBuilder<AppRecipientLookup>(
          valueListenable: lookup,
          builder: (_, l, __) => AppRecipientSheet(
            thumb: const SizedBox(),
            title: 'VIP 1',
            primaryLabel: 'Use now',
            fieldLabel: 'ID',
            controller: c,
            lookup: l,
            notFoundText: 'No user has this ID',
            sendLabel: 'Send',
            onPrimary: () {},
          ),
        ),
      ));
      await tester.tap(find.byType(TextFormField));
      await tester.enterText(find.byType(TextFormField), '99999999');
      await tester.pump();
      lookup.value = AppRecipientLookup.notFound;
      // The frame the error arrives on: the field's own border tween has not moved yet, and the picture is taken on it.
      await tester.pump();
      edgeIsDanger(tester, await capture(tester, key), '$identity, ${look.name}');
    });
  });

  group('AppStoreBottomBar: the "short by" line', () {
    forEveryIdentity('reads 4.5:1 on the dark bar and is still a red, not white', (tester, identity, look) async {
      await tester.pumpWidget(kitHost(Align(
        alignment: Alignment.bottomCenter,
        child: AppStoreBottomBar(price: '1,000', unit: 'coins', shortfall: 'Short by 500 coins', actionLabel: 'Recharge', onAction: () {}, action: AppStoreAction.outlined),
      )));
      final ink = tester.widget<Text>(find.text('Short by 500 coins')).style!.color!;
      final where = '$identity, ${look.name}: ${ink.toARGB32().toRadixString(16)}';
      expect(contrast(ink, AppRole.fixedDarkBg), greaterThanOrEqualTo(4.55), reason: '$where (4.5 is the rule; the bar aims at 4.6 so rounding cannot break it)');
      final c = rgb(ink);
      expect(c[0], greaterThan(c[1] + 40), reason: 'a red, not white ($where)');
      expect(c[0], greaterThan(c[2] + 40), reason: 'a red, not white ($where)');
    });
  });

  group('AppDialog: an empty text takes no room', () {
    for (final empty in ['', null]) {
      testWidgets('body ${empty == null ? "omitted" : "''"}: nothing drawn, one gap between the title and the buttons', (tester) async {
        tester.view.physicalSize = const Size(375, 812);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        await tester.pumpWidget(kitHost(Builder(
          builder: (c) => AppDialog(title: 'Confirm', body: empty ?? '', primaryLabel: 'Go', onPrimary: () {}),
        )));
        expect(find.byWidgetPredicate((w) => w is Text && (w.data ?? '').isEmpty), findsNothing);
        final gap = tester.getTopLeft(find.byType(AppButton)).dy - tester.getBottomLeft(find.text('Confirm')).dy;
        expect(gap, closeTo(AppSpace.xl.h, 0.6));
      });
    }

    testWidgets('a body that has text keeps its gaps', (tester) async {
      tester.view.physicalSize = const Size(375, 812);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(kitHost(AppDialog(title: 'Confirm', body: 'Sure?', primaryLabel: 'Go', onPrimary: () {})));
      expect(find.text('Sure?'), findsOneWidget);
      final gap = tester.getTopLeft(find.text('Sure?')).dy - tester.getBottomLeft(find.text('Confirm')).dy;
      expect(gap, closeTo(AppSpace.md.h, 0.6));
    });
  });

  group('AppItemTile imageBackdrop: the picture box has the card corners', () {
    forEveryIdentity('the corner pixel is the card, the middle is the sunken field', (tester, identity, look) async {
      final key = GlobalKey();
      await tester.pumpWidget(kitHost(Align(
        alignment: Alignment.topLeft,
        child: RepaintBoundary(key: key, child: SizedBox(width: 160, child: AppItemTile(image: const SizedBox.expand(), title: 'VIP', onTap: () {}, imageBackdrop: true))),
      )));
      final box = tester.getRect(find.byWidgetPredicate((w) => w is SizedBox && w.width == 100 && w.height == 110));
      final img = await capture(tester, key);
      final corner = at(img, box.left.floor() + 1, box.top.floor() + 1);
      final middle = at(img, box.center.dx.round(), box.center.dy.round());
      final sunken = rgb(AppRole.surfaceSunken);
      final card = rgb(ColorManager.surfaceCardColor);
      int gap(List<int> a, List<int> b) => (a[0] - b[0]).abs() + (a[1] - b[1]).abs() + (a[2] - b[2]).abs();
      expect(gap(middle, sunken), lessThan(12), reason: '$identity, ${look.name}: middle $middle want $sunken');
      if (gap(sunken, card) > 20) {
        expect(gap(corner, sunken), greaterThan(gap(corner, card)), reason: '$identity, ${look.name}: corner $corner is the backdrop, not the card $card');
      }
    });
  });

  group('pieces for the VIP centre (leading marks, picture marks, a primary retry)', () {
    void phone(WidgetTester tester) {
      tester.view.physicalSize = const Size(375, 812);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
    }

    const mark = SizedBox(key: ValueKey('mark'), width: 10, height: 10);

    testWidgets('AppNextLevelCard: icons and picture marks sit in the same 36 dp rings, icons 20', (tester) async {
      phone(tester);
      await tester.pumpWidget(kitHost(const AppNextLevelCard(
        emblem: SizedBox(),
        caption: 'Next',
        title: 'VIP 2',
        unlocks: [Icons.visibility_off],
        unlockMarks: [mark],
        unlocksItems: 'Hide Read',
      )));
      final ring = find.byWidgetPredicate((w) => w is Container && w.decoration is BoxDecoration && (w.decoration! as BoxDecoration).shape == BoxShape.circle);
      expect(ring, findsNWidgets(2));
      for (final r in ring.evaluate()) {
        expect(tester.getSize(find.byWidget(r.widget)), const Size(36, 36));
      }
      expect(tester.widget<Icon>(find.byIcon(Icons.visibility_off)).size, 20);
      expect(find.byKey(const ValueKey('mark')), findsOneWidget);
    });

    testWidgets('AppNextLevelCard: picture marks alone are enough to show the row', (tester) async {
      phone(tester);
      await tester.pumpWidget(kitHost(const AppNextLevelCard(emblem: SizedBox(), caption: 'Next', title: 'VIP 2', unlockMarks: [mark])));
      expect(find.byKey(const ValueKey('mark')), findsOneWidget);
    });

    testWidgets('AppEmptyState: primaryAction with fullWidthAction draws a full-width primary button; the default stays the quiet one', (tester) async {
      phone(tester);
      await tester.pumpWidget(kitHost(AppEmptyState(actionLabel: 'Retry', onAction: () {}, primaryAction: true, fullWidthAction: true)));
      var b = tester.widget<AppButton>(find.byType(AppButton));
      expect(b.variant, AppButtonVariant.primary);
      expect(b.expand, isTrue);
      await tester.pumpWidget(kitHost(AppEmptyState(actionLabel: 'Retry', onAction: () {}, primaryAction: true)));
      expect(tester.widget<AppButton>(find.byType(AppButton)).expand, isFalse);
      await tester.pumpWidget(kitHost(AppEmptyState(actionLabel: 'Retry', onAction: () {})));
      b = tester.widget<AppButton>(find.byType(AppButton));
      expect(b.variant, AppButtonVariant.secondary);
      expect(b.expand, isFalse);
    });

    testWidgets('AppDialog: primaryLeading is drawn before the primary label', (tester) async {
      phone(tester);
      await tester.pumpWidget(kitHost(AppDialog(title: 'T', body: 'B', primaryLabel: 'Go', onPrimary: () {}, primaryLeading: mark)));
      expect(find.byKey(const ValueKey('mark')), findsOneWidget);
      expect(tester.getCenter(find.byKey(const ValueKey('mark'))).dx, lessThan(tester.getCenter(find.text('Go')).dx));
    });

    for (final l in [AppRecipientLookup.idle, AppRecipientLookup.found]) {
      testWidgets('AppRecipientSheet: sendLeading shows before the send label (${l.name})', (tester) async {
        phone(tester);
        await tester.pumpWidget(kitHost(SingleChildScrollView(
          child: AppRecipientSheet(
            thumb: const SizedBox(),
            title: 'VIP 1',
            primaryLabel: 'Use',
            fieldLabel: 'ID',
            controller: TextEditingController(),
            lookup: l,
            recipientName: 'Sara',
            sendLabel: 'Send gift',
            sendLeading: mark,
            onSend: () {},
            onPrimary: () {},
          ),
        )));
        expect(find.byKey(const ValueKey('mark')), findsOneWidget);
        expect(tester.getCenter(find.byKey(const ValueKey('mark'))).dx, lessThan(tester.getCenter(find.text('Send gift')).dx));
      });
    }
  });

  testWidgets('AppItemTile: the subtitle (how long it lasts) is not under the minimum text size', (tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(kitHost(Align(alignment: Alignment.topLeft, child: SizedBox(width: 160, child: AppItemTile(image: const SizedBox.expand(), title: 'VIP', subtitle: '30 days left', onTap: () {})))));
    expect(tester.widget<Text>(find.text('30 days left')).style!.fontSize, greaterThanOrEqualTo(AppText.minSize));
    expect(tester.takeException(), isNull);
  });
}
