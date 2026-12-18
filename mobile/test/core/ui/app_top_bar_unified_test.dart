import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// AppTopBar has the shape of AppBarWidget: the title is centred by default, and the automatic leading is the app's BackChevron (none on a first page).
void main() {
  Future<void> pump(WidgetTester tester, {required bool pushed, bool? centerTitle, bool implyLeading = true}) async {
    tester.view.physicalSize = const Size(400, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    AppTopBar bar() => centerTitle == null
        ? AppTopBar(title: 'Wallet', automaticallyImplyLeading: implyLeading)
        : AppTopBar(title: 'Wallet', centerTitle: centerTitle, automaticallyImplyLeading: implyLeading);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(400, 800),
      builder: (_, __) => MaterialApp(
        home: Builder(
          builder: (context) => Scaffold(
            appBar: pushed ? null : bar(),
            body: pushed
                ? TextButton(
                    onPressed: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => Scaffold(appBar: bar()))),
                    child: const Text('go'),
                  )
                : null,
          ),
        ),
      ),
    ));
    if (pushed) {
      await tester.tap(find.text('go'));
      await tester.pumpAndSettle();
    }
  }

  testWidgets('a first page has no leading at all', (tester) async {
    await pump(tester, pushed: false);
    expect(find.byType(BackChevron), findsNothing);
    expect(find.byType(BackButton), findsNothing);
  });

  testWidgets('a pushed page shows the app BackChevron, not the Material BackButton, and it goes back', (tester) async {
    await pump(tester, pushed: true);
    expect(find.byType(BackChevron), findsOneWidget);
    expect(find.byType(BackButton), findsNothing);
    await tester.tap(find.byType(BackChevron));
    await tester.pumpAndSettle();
    expect(find.text('go'), findsOneWidget);
  });

  testWidgets('the title is centred by default, and a bar can still ask for the start', (tester) async {
    await pump(tester, pushed: false);
    expect(tester.getCenter(find.text('Wallet')).dx, closeTo(200, 1));
    await pump(tester, pushed: false, centerTitle: false);
    expect(tester.getCenter(find.text('Wallet')).dx, lessThan(150));
  });

  testWidgets('a pushed page that says automaticallyImplyLeading: false has no back control at all', (tester) async {
    await pump(tester, pushed: true, implyLeading: false);
    expect(find.byType(BackChevron), findsNothing);
    expect(find.byType(BackButton), findsNothing);
  });
}
