import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

import 'conversation_kit_helpers.dart';

Widget page({TextDirection dir = TextDirection.ltr, VoidCallback? onTap, Widget? mark, List<Widget> actions = const []}) => kitHost(
      AppScaffold(
        appBar: AppConversationHeader(
          title: 'Social media apps',
          subtitle: 'Group - 3 members',
          avatar: const SizedBox(key: ValueKey('av'), width: 40, height: 40),
          titleMark: mark,
          onTap: onTap,
          actions: actions,
        ),
        body: const SizedBox(),
      ),
      dir: dir,
      scaffold: false,
    );

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  forEveryLook('AppConversationHeader paints the bar from the palette and the title reads 3:1 on it', (tester, look) async {
    await tester.pumpWidget(page());
    final bar = tester.widget<AppBar>(find.byType(AppBar));
    expect(bar.backgroundColor, AppRole.bar);
    expect(bar.backgroundColor, isNot(const Color(0xFF000000)));
    final ink = tester.widget<Text>(find.byKey(const ValueKey('conversation_title'))).style!.color!;
    expect(contrast(ink, bar.backgroundColor!), greaterThanOrEqualTo(3.0));
    final sub = tester.widget<Text>(find.byKey(const ValueKey('conversation_subtitle'))).style!.color!;
    expect(contrast(Color.alphaBlend(sub, bar.backgroundColor!), bar.backgroundColor!), greaterThanOrEqualTo(3.0));
  });

  testWidgets('AppConversationHeader: the whole title block taps, actions fire, the mark sits beside the title', (tester) async {
    int taps = 0, calls = 0;
    await tester.pumpWidget(page(
      onTap: () => taps++,
      mark: const SizedBox(key: ValueKey('mark'), width: 20, height: 10),
      actions: [AppHeaderAction(icon: Icons.call, onPressed: () => calls++, semanticLabel: 'call')],
    ));
    await tester.tap(find.byKey(const ValueKey('conversation_subtitle')));
    await tester.tap(find.byKey(const ValueKey('av')));
    expect(taps, 2);
    await tester.tap(find.byIcon(Icons.call));
    expect(calls, 1);
    final title = tester.getRect(find.byKey(const ValueKey('conversation_title')));
    final mark = tester.getRect(find.byKey(const ValueKey('mark')));
    expect(mark.left, greaterThanOrEqualTo(title.right));
  });

  testWidgets('AppConversationHeader flips in RTL: picture at the right, actions at the left', (tester) async {
    await tester.pumpWidget(page(dir: TextDirection.rtl, actions: [AppHeaderAction(icon: Icons.call, onPressed: () {}, semanticLabel: 'call')]));
    expect(tester.getCenter(find.byKey(const ValueKey('av'))).dx, greaterThan(200));
    expect(tester.getCenter(find.byIcon(Icons.call)).dx, lessThan(200));
  });

  testWidgets('AppScaffold: the plain bar is never the theme black in the light theme (the owner screenshot bug)', (tester) async {
    AppThemeMode.setForTest(ThemeChoice.light);
    await tester.pumpWidget(kitHost(const AppScaffold(title: 'Name', body: SizedBox()), scaffold: false));
    final bar = tester.widget<AppBar>(find.byType(AppBar));
    expect(bar.backgroundColor, AppRole.bar);
    expect(contrast(AppRole.onBar, AppRole.bar), greaterThanOrEqualTo(3.0));
  });
}
