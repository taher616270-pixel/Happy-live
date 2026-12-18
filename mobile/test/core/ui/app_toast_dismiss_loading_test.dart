import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

void main() {
  late BuildContext ctx;

  Future<void> build(WidgetTester tester) async {
    addTearDown(AppToast.resetForTest);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        home: Builder(builder: (c) {
          ctx = c;
          return const Scaffold();
        }),
      ),
    ));
    addTearDown(() async {
      await tester.pumpWidget(const SizedBox());
      await tester.pump(const Duration(seconds: 20));
    });
  }

  final card = find.byKey(const ValueKey('app_toast_card'));

  testWidgets('dismissLoading takes the visible "please wait" away before its two seconds are up', (tester) async {
    await build(tester);
    AppToast.show(ctx, '', tone: AppToastTone.success, loading: true);
    await tester.pump(const Duration(milliseconds: 300));
    expect(card, findsOneWidget);

    AppToast.dismissLoading();
    await tester.pump(const Duration(milliseconds: 400));

    expect(card, findsNothing);
  });

  testWidgets('dismissLoading leaves an ordinary toast alone', (tester) async {
    await build(tester);
    AppToast.show(ctx, 'Saved', tone: AppToastTone.success);
    await tester.pump(const Duration(milliseconds: 300));

    AppToast.dismissLoading();
    await tester.pump(const Duration(milliseconds: 400));

    expect(card, findsOneWidget);
  });

  testWidgets('a "please wait" asked again right after being dismissed is shown, not swallowed as a repeat', (tester) async {
    await build(tester);
    AppToast.show(ctx, '', tone: AppToastTone.success, loading: true);
    await tester.pump(const Duration(milliseconds: 300));
    AppToast.dismissLoading();
    await tester.pump(const Duration(milliseconds: 400));

    AppToast.show(ctx, '', tone: AppToastTone.success, loading: true);
    await tester.pump(const Duration(milliseconds: 300));

    expect(card, findsOneWidget);
  });

  testWidgets('a queued "please wait" is dropped too', (tester) async {
    await build(tester);
    AppToast.show(ctx, 'Saved', tone: AppToastTone.success);
    AppToast.show(ctx, '', tone: AppToastTone.success, loading: true);
    await tester.pump(const Duration(milliseconds: 300));

    AppToast.dismissLoading();
    await tester.pump(const Duration(seconds: 5));

    expect(card, findsNothing);
  });
}
