// When the boot has stopped asking, the retry icon has one sentence beside it, in the language of the
// phone (Arabic where the server has it, English otherwise), in the colour of the circle and the icon. The circle never has it.
//
// Mutations that must turn this red: the sentence shown with the circle; the sentence missing when failed; Arabic left to run
// left-to-right; an unknown language not falling back to English; the sentence in a colour other than the icon's; the sentence
// taking the phone's brightness the wrong way round.

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/boot/boot_screen.dart';

const _arabic = 'الإنترنت واقف أو ضعيف';
const _english = 'Internet is off or weak';

Future<ValueNotifier<bool>> _pump(WidgetTester tester, {required String language, bool failed = true, Brightness dark = Brightness.light, Brightness? brightness}) async {
  tester.platformDispatcher.localeTestValue = Locale(language);
  tester.platformDispatcher.platformBrightnessTestValue = dark;
  addTearDown(tester.platformDispatcher.clearAllTestValues);
  final stopped = ValueNotifier<bool>(failed);
  addTearDown(stopped.dispose);
  await tester.pumpWidget(AppBootScreen(failed: stopped, onRetry: () {}, brightness: brightness));
  return stopped;
}

void main() {
  testWidgets('failed: the Arabic sentence beside the retry icon, right to left, in the icon colour', (tester) async {
    await _pump(tester, language: 'ar');
    expect(find.text(_arabic), findsOneWidget);
    expect(find.byIcon(Icons.refresh_rounded), findsOneWidget);
    expect(find.byType(CircularProgressIndicator), findsNothing);
    expect(Directionality.of(tester.element(find.text(_arabic))), TextDirection.rtl);
    final icon = tester.widget<Icon>(find.byIcon(Icons.refresh_rounded));
    expect(tester.widget<Text>(find.text(_arabic)).style!.color, icon.color);
  });

  testWidgets('failed: English on an English phone, left to right', (tester) async {
    await _pump(tester, language: 'en');
    expect(find.text(_english), findsOneWidget);
    expect(find.text(_arabic), findsNothing);
    expect(Directionality.of(tester.element(find.text(_english))), TextDirection.ltr);
  });

  testWidgets('failed: a language the app does not know gets the English sentence', (tester) async {
    await _pump(tester, language: 'fr');
    expect(find.text(_english), findsOneWidget);
    await _pump(tester, language: 'zz');
    expect(find.text(_english), findsOneWidget);
  });

  testWidgets('not failed: the circle alone, with no sentence in either language', (tester) async {
    for (final language in const ['ar', 'en', 'fr']) {
      await _pump(tester, language: language, failed: false);
      expect(find.byType(CircularProgressIndicator), findsOneWidget);
      expect(find.text(_arabic), findsNothing);
      expect(find.text(_english), findsNothing);
      expect(find.byType(Text), findsNothing);
    }
  });

  testWidgets('no failed listenable at all: the circle alone', (tester) async {
    tester.platformDispatcher.localeTestValue = const Locale('ar');
    addTearDown(tester.platformDispatcher.clearAllTestValues);
    await tester.pumpWidget(const AppBootScreen());
    expect(find.byType(Text), findsNothing);
  });

  testWidgets('the sentence appears when the boot gives up, and goes with the circle when it asks again', (tester) async {
    final stopped = await _pump(tester, language: 'en', failed: false);
    expect(find.text(_english), findsNothing);
    stopped.value = true;
    await tester.pump();
    expect(find.text(_english), findsOneWidget);
    stopped.value = false;
    await tester.pump();
    expect(find.text(_english), findsNothing);
    expect(find.byType(CircularProgressIndicator), findsOneWidget);
  });

  testWidgets('light phone: dark sentence on white; dark phone: white sentence on black (the colour of the circle)', (tester) async {
    await _pump(tester, language: 'en', dark: Brightness.light);
    expect(tester.widget<ColoredBox>(find.byType(ColoredBox)).color, Colors.white);
    expect(tester.widget<Text>(find.text(_english)).style!.color, Colors.black);
    await _pump(tester, language: 'en', dark: Brightness.dark);
    expect(tester.widget<ColoredBox>(find.byType(ColoredBox)).color, Colors.black);
    expect(tester.widget<Text>(find.text(_english)).style!.color, Colors.white);
  });

  testWidgets('the retry icon still answers a tap with the sentence beside it', (tester) async {
    var taps = 0;
    tester.platformDispatcher.localeTestValue = const Locale('ar');
    addTearDown(tester.platformDispatcher.clearAllTestValues);
    await tester.pumpWidget(AppBootScreen(failed: ValueNotifier(true), onRetry: () => taps++));
    await tester.tap(find.byIcon(Icons.refresh_rounded));
    expect(taps, 1);
  });

  test('offlineFor: Arabic is right to left, everything else is English left to right', () {
    expect(AppBootScreen.offlineFor('ar'), (_arabic, TextDirection.rtl));
    for (final code in const ['en', 'fr', 'he', 'fa', 'ur', '', 'AR']) {
      expect(AppBootScreen.offlineFor(code), (_english, TextDirection.ltr), reason: code);
    }
  });

  testWidgets('the ground follows the brightness the caller hands in (the app own answer) and the phone when it hands none', (tester) async {
    Color ground() => tester.widget<ColoredBox>(find.descendant(of: find.byType(AppBootScreen), matching: find.byType(ColoredBox)).first).color;
    await _pump(tester, language: 'en', dark: Brightness.dark);
    expect(ground(), Colors.black, reason: 'nothing handed in: the phone');
    await _pump(tester, language: 'en', dark: Brightness.dark, brightness: Brightness.light);
    expect(ground(), Colors.white, reason: 'a light app on a dark phone');
    await _pump(tester, language: 'en', dark: Brightness.light, brightness: Brightness.dark);
    expect(ground(), Colors.black, reason: 'a dark pick on a light phone');
  });
}
