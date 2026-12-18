import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

Widget host(Widget child, {TextDirection dir = TextDirection.ltr}) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        builder: (c, w) => Directionality(textDirection: dir, child: w!),
        home: Scaffold(body: Center(child: child)),
      ),
    );

List<TextSpan> spans(WidgetTester t) {
  final out = <TextSpan>[];
  t.widget<Text>(find.byType(Text).first).textSpan!.visitChildren((s) {
    if (s is TextSpan && s.text != null) out.add(s);
    return true;
  });
  return out;
}

TextSpan linkSpan(WidgetTester t) {
  return spans(t).firstWhere((s) => s.recognizer != null);
}

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final choice in [ThemeChoice.light, ThemeChoice.dark]) {
    testWidgets('AppLinkedText link part uses the accent text colour and taps ($choice)', (tester) async {
      AppThemeMode.setForTest(choice);
      int taps = 0;
      await tester.pumpWidget(host(AppLinkedText(parts: [
        const AppTextPart('see '),
        AppTextPart('site', onTap: () => taps++),
      ])));
      final span = linkSpan(tester);
      expect(span.style!.color, AppRole.accentText);
      expect(span.style!.decoration, TextDecoration.underline);
      (span.recognizer as TapGestureRecognizer).onTap!();
      expect(taps, 1);
    });
  }

  testWidgets('AppLinkedText keeps part order in RTL and plain parts have no recogniser', (tester) async {
    await tester.pumpWidget(host(
      AppLinkedText(parts: [const AppTextPart('أ '), AppTextPart('ب', onTap: () {}), const AppTextPart(' ج')]),
      dir: TextDirection.rtl,
    ));
    final all = spans(tester);
    expect(all.map((s) => s.text).join(), 'أ ب ج');
    expect(all.where((s) => s.recognizer == null).length, 2);
  });

  testWidgets('AppLinkedText uses the linkColor it is given', (tester) async {
    await tester.pumpWidget(host(AppLinkedText(
      linkColor: const Color(0xFF00AA00),
      parts: [AppTextPart('x', onTap: () {})],
    )));
    expect(linkSpan(tester).style!.color, const Color(0xFF00AA00));
  });
}
