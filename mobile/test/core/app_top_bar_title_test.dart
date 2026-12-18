// The bar's plain title goes through the translation: a page that hands its title as the English key (the agency page: "Agency") shows the Arabic, a text with no key and an Arabic text stay as they are.
import 'package:easy_localization/src/localization.dart' show Localization;
import 'package:easy_localization/src/translations.dart' show Translations;
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

Future<void> _bar(WidgetTester tester, String title) async {
  Localization.load(const Locale('ar'), translations: Translations(const <String, dynamic>{'Agency': 'الوكالة'}));
  tester.view.physicalSize = const Size(390, 300);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(ScreenUtilInit(
    designSize: const Size(390, 844),
    builder: (_, __) => MaterialApp(home: Scaffold(appBar: AppTopBar(title: title), body: const SizedBox())),
  ));
  await tester.pump();
}

void main() {
  testWidgets('a title that is a translation key shows its Arabic', (tester) async {
    await _bar(tester, 'Agency');
    expect(find.text('الوكالة'), findsOneWidget);
    expect(find.text('Agency'), findsNothing);
  });

  testWidgets('a title with no key stays as it is', (tester) async {
    await _bar(tester, 'No such key here');
    expect(find.text('No such key here'), findsOneWidget);
  });

  testWidgets('an Arabic title is not changed', (tester) async {
    await _bar(tester, 'الوكالة');
    expect(find.text('الوكالة'), findsOneWidget);
  });
}
