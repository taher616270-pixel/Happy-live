import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// A special ID may carry letters: the recipient field must let them be typed and hand them to the screen untouched.
void main() {
  Future<EditableText> pumpSheet(WidgetTester tester, List<String> typed) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final c = TextEditingController();
    await tester.pumpWidget(kitHost(SingleChildScrollView(
      child: AppRecipientSheet(
        thumb: const SizedBox.expand(),
        title: 't',
        controller: c,
        lookup: AppRecipientLookup.idle,
        primaryLabel: 'Use',
        sendLabel: 'Send',
        fieldLabel: 'ID',
        onChanged: typed.add,
      ),
    )));
    return tester.widget<EditableText>(find.byType(EditableText));
  }

  testWidgets('letters are typed and reach the screen as they are', (tester) async {
    final typed = <String>[];
    await pumpSheet(tester, typed);
    await tester.enterText(find.byType(EditableText), 'Ab_12x');
    expect(typed.last, 'Ab_12x');
    expect(tester.widget<EditableText>(find.byType(EditableText)).controller.text, 'Ab_12x');
  });

  testWidgets('the keyboard is a text one without suggestions, and no formatter filters digits', (tester) async {
    final field = await pumpSheet(tester, []);
    expect(field.keyboardType, isNot(TextInputType.number));
    expect(field.autocorrect, isFalse);
    expect(field.enableSuggestions, isFalse);
    var v = const TextEditingValue(text: 'ZG7x', selection: TextSelection.collapsed(offset: 4));
    for (final f in field.inputFormatters ?? const <TextInputFormatter>[]) {
      v = f.formatEditUpdate(const TextEditingValue(), v);
    }
    expect(v.text, 'ZG7x');
  });
}
