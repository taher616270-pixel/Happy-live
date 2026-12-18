import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/widgets/initials_avatar.dart';

void main() {
  test('initialsOf is one letter: the first of the first word with a letter', () {
    expect(InitialsAvatar.initialsOf('Mona Said'), 'M');
    expect(InitialsAvatar.initialsOf('مها طارق'), 'م');
    expect(InitialsAvatar.initialsOf('  شيماء  جمال أحمد '), 'ش');
    expect(InitialsAvatar.initialsOf('user #2397455'), 'U');
    expect(InitialsAvatar.initialsOf('#1 Sara'), 'S');
    expect(InitialsAvatar.initialsOf('123 456'), '');
    expect(InitialsAvatar.initialsOf(''), '');
  });
  for (final dir in [TextDirection.ltr, TextDirection.rtl]) {
    testWidgets('the avatar draws exactly the first letter, in order, under $dir', (tester) async {
      for (final name in ['Mona Said', 'شيماء جمال', 'שרה כהן']) {
        await tester.pumpWidget(Directionality(textDirection: dir, child: InitialsAvatar(name: name, size: 40)));
        final shown = tester.widgetList<Text>(find.byType(Text)).map((t) => t.data).join();
        expect(shown, InitialsAvatar.initialsOf(name));
      }
    });
  }
}
