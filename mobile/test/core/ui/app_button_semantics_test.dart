// ignore_for_file: implementation_imports
import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// A screen reader says what the button shows: the label goes through the same translation as the drawn text.
void main() {
  tearDown(() => Localization.load(const Locale('en'), translations: Translations({})));

  testWidgets('the semantics label of a button is the translated one', (tester) async {
    Localization.load(const Locale('ar'), translations: Translations({'Try again': 'حاول مرة أخرى'}));
    final handle = tester.ensureSemantics();
    await tester.pumpWidget(kitHost(Center(child: AppButton(label: 'Try again', onPressed: () {}))));

    expect(find.text('حاول مرة أخرى'), findsOneWidget);
    expect(tester.getSemantics(find.byType(AppButton)).label, 'حاول مرة أخرى');
    handle.dispose();
  });
}
