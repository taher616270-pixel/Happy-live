import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/update_dialog.dart';

import '../ui/conversation_kit_helpers.dart';

/// A forced update with no store link (the panel's `app_url` empty) used to be a dialog nobody could close and whose button opened nothing: the user
/// was locked out of the app. With no link the button is off and says the update comes from the store, and the notice can be closed; with a link a
/// forced update still has no way out and an optional one can be closed.
void main() {
  tearDown(() => ConstantsManager.appURL = '');

  Future<void> open(WidgetTester tester, {required bool isForce}) async {
    await tester.pumpWidget(kitHost(
      Builder(
        builder: (context) => TextButton(
          onPressed: () => ForceUpdateDialog.show(context, isForce: isForce),
          child: const Text('open'),
        ),
      ),
    ));
    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();
    expect(find.text(StringManager.updateNow), findsOneWidget);
  }

  AppButton updateButton(WidgetTester tester) => tester.widget<AppButton>(find.widgetWithText(AppButton, StringManager.updateNow));

  testWidgets('forced, no link: the button is off, a line points to the store, and the notice closes on a tap outside', (tester) async {
    ConstantsManager.appURL = '';
    await open(tester, isForce: true);

    expect(updateButton(tester).onPressed, isNull);
    expect(find.textContaining(StringManager.updateFromStore), findsOneWidget);

    await tester.tapAt(const Offset(5, 5));
    await tester.pumpAndSettle();
    expect(find.text(StringManager.updateNow), findsNothing);
  });

  testWidgets('forced, a blank link counts as none: Back closes the notice', (tester) async {
    ConstantsManager.appURL = '   ';
    await open(tester, isForce: true);

    expect(updateButton(tester).onPressed, isNull);
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.text(StringManager.updateNow), findsNothing);
  });

  testWidgets('forced, with a link: the button is on and the notice has no way out', (tester) async {
    ConstantsManager.appURL = 'https://example.com/store';
    await open(tester, isForce: true);

    expect(updateButton(tester).onPressed, isNotNull);
    expect(find.textContaining(StringManager.updateFromStore), findsNothing);
    expect(find.text(StringManager.maybeLater), findsNothing);

    await tester.tapAt(const Offset(5, 5));
    await tester.pumpAndSettle();
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.text(StringManager.updateNow), findsOneWidget);
  });

  testWidgets('optional, with a link: the button is on and Maybe Later closes it', (tester) async {
    ConstantsManager.appURL = 'https://example.com/store';
    await open(tester, isForce: false);

    expect(updateButton(tester).onPressed, isNotNull);
    await tester.tap(find.text(StringManager.maybeLater));
    await tester.pumpAndSettle();
    expect(find.text(StringManager.updateNow), findsNothing);
  });

  testWidgets('optional, no link: the button is off and Maybe Later still closes it', (tester) async {
    ConstantsManager.appURL = '';
    await open(tester, isForce: false);

    expect(updateButton(tester).onPressed, isNull);
    await tester.tap(find.text(StringManager.maybeLater));
    await tester.pumpAndSettle();
    expect(find.text(StringManager.updateNow), findsNothing);
  });
}
