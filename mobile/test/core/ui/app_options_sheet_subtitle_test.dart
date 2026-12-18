import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

Future<void> _open(WidgetTester t, {String? subtitle, TextDirection dir = TextDirection.ltr}) async {
  await t.pumpWidget(ScreenUtilInit(
    designSize: const Size(375, 812),
    builder: (_, __) => MaterialApp(
      builder: (c, child) => Directionality(textDirection: dir, child: child!),
      home: Builder(
        builder: (c) => TextButton(
          onPressed: () => showAppOptionsSheet(
            c,
            title: 'T',
            subtitle: subtitle,
            options: [AppSheetOption(icon: Icons.photo_camera, label: 'cam', onTap: () {})],
          ),
          child: const Text('open'),
        ),
      ),
    ),
  ));
  await t.tap(find.text('open'));
  await t.pumpAndSettle();
}

void main() {
  const key = ValueKey('app_sheet_subtitle');

  testWidgets('without a subtitle the sheet has no extra element', (t) async {
    await _open(t);
    expect(find.byKey(key), findsNothing);
    final column = t.widget<Column>(find.ancestor(of: find.byType(AppListRow), matching: find.byType(Column)).first);
    expect(column.children.length, 1);
  });

  testWidgets('with a subtitle it shows under the title and above the choices', (t) async {
    await _open(t, subtitle: 'sub line');
    final sub = t.getTopLeft(find.byKey(key)).dy;
    expect(sub, greaterThan(t.getBottomLeft(find.text('T')).dy));
    expect(sub, lessThan(t.getTopLeft(find.text('cam')).dy));
    final style = t.widget<Text>(find.byKey(key)).style!;
    expect(style.color, AppRole.textSecondary);
  });

  testWidgets('an Arabic sentence keeps 1080×890 in its written order', (t) async {
    const sentence = 'المقاس المفضل 1080×890 بكسل';
    await _open(t, subtitle: sentence, dir: TextDirection.rtl);
    final shown = t.widget<Text>(find.byKey(key)).data!;
    expect(shown, contains('\u20661080×890\u2069'));
    expect(shown.replaceAll('\u2066', '').replaceAll('\u2069', ''), sentence);
  });

  test('isolateNumbers wraps each number run and leaves the rest', () {
    expect(isolateNumbers('a 3.5 b 10:30'), 'a \u20663.5\u2069 b \u206610:30\u2069');
    expect(isolateNumbers('no digits'), 'no digits');
  });
}
