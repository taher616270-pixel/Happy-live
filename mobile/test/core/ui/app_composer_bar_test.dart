import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

Widget host(Widget child, {TextDirection dir = TextDirection.ltr}) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        builder: (c, w) => Directionality(textDirection: dir, child: w!),
        home: Scaffold(body: const SizedBox(), bottomNavigationBar: child),
      ),
    );

const mic = ValueKey('composer_mic');
const send = ValueKey('composer_send');
const camera = ValueKey('composer_camera');
const attach = ValueKey('composer_attach');

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final choice in [ThemeChoice.light, ThemeChoice.dark]) {
    testWidgets('AppComposerBar empty: attach, camera, mic; typing swaps mic for send and hides the camera ($choice)', (tester) async {
      AppThemeMode.setForTest(choice);
      final c = TextEditingController();
      int sent = 0, mics = 0;
      await tester.pumpWidget(host(AppComposerBar(
        controller: c,
        onSend: () => sent++,
        onMic: () => mics++,
        onCamera: () {},
        onAttach: () {},
      )));
      expect(find.byKey(attach), findsOneWidget);
      expect(find.byKey(camera), findsOneWidget);
      expect(find.byKey(mic), findsOneWidget);
      expect(find.byKey(send), findsNothing);
      await tester.tap(find.byKey(mic));
      expect(mics, 1);

      await tester.enterText(find.byType(TextField), 'hi');
      await tester.pump();
      expect(find.byKey(send), findsOneWidget);
      expect(find.byKey(mic), findsNothing);
      expect(find.byKey(camera), findsNothing);
      await tester.tap(find.byKey(send));
      expect(sent, 1);

      await tester.enterText(find.byType(TextField), '   ');
      await tester.pump();
      expect(find.byKey(mic), findsOneWidget);
    });
  }

  testWidgets('AppComposerBar blockedText replaces the field', (tester) async {
    await tester.pumpWidget(host(AppComposerBar(controller: TextEditingController(), blockedText: 'read only', onAttach: () {})));
    expect(find.text('read only'), findsOneWidget);
    expect(find.byType(TextField), findsNothing);
    expect(find.byKey(attach), findsNothing);
  });

  testWidgets('AppComposerBar in RTL puts attach at the right and the mic at the left; extra actions and reply preview show', (tester) async {
    await tester.pumpWidget(host(
      AppComposerBar(
        controller: TextEditingController(),
        onAttach: () {},
        onMic: () {},
        replyPreview: const Text('replying'),
        extraActions: const [Icon(Icons.star, key: ValueKey('extra'))],
      ),
      dir: TextDirection.rtl,
    ));
    expect(tester.getCenter(find.byKey(attach)).dx, greaterThan(tester.getCenter(find.byKey(mic)).dx));
    expect(find.byKey(const ValueKey('extra')), findsOneWidget);
    expect(find.text('replying'), findsOneWidget);
  });

  testWidgets('AppComposerBar long press on the mic reports start and end', (tester) async {
    final log = <String>[];
    await tester.pumpWidget(host(AppComposerBar(
      controller: TextEditingController(),
      onMic: () {},
      onMicLongPressStart: () => log.add('start'),
      onMicLongPressEnd: () => log.add('end'),
    )));
    final g = await tester.startGesture(tester.getCenter(find.byKey(mic)));
    await tester.pump(const Duration(seconds: 1));
    await g.up();
    await tester.pump();
    expect(log, ['start', 'end']);
  });

  testWidgets('AppComposerBar draws no mic without a mic handler and no send without onSend', (tester) async {
    final c = TextEditingController();
    await tester.pumpWidget(host(AppComposerBar(controller: c)));
    expect(find.byKey(mic), findsNothing);
    await tester.enterText(find.byType(TextField), 'hi');
    await tester.pump();
    expect(find.byKey(send), findsNothing);
  });

  testWidgets('AppComposerBar draws the mic for a long-press-only handler and hides attach/camera when they are null', (tester) async {
    await tester.pumpWidget(host(AppComposerBar(controller: TextEditingController(), onMicLongPressStart: () {})));
    expect(find.byKey(mic), findsOneWidget);
    expect(find.byKey(attach), findsNothing);
    expect(find.byKey(camera), findsNothing);
  });

  testWidgets('AppComposerBar fieldOverride replaces the field and the typing buttons', (tester) async {
    final c = TextEditingController(text: 'hello');
    await tester.pumpWidget(host(AppComposerBar(
      controller: c,
      onSend: () {},
      onMic: () {},
      onCamera: () {},
      fieldOverride: const Text('recording', key: ValueKey('rec')),
    )));
    expect(find.byKey(const ValueKey('rec')), findsOneWidget);
    expect(find.byType(TextField), findsNothing);
    expect(find.byKey(camera), findsNothing);
  });

  testWidgets('AppComposerBar caps the length, submits and uses the labels it is given', (tester) async {
    String? submitted;
    await tester.pumpWidget(host(AppComposerBar(
      controller: TextEditingController(),
      maxLength: 3,
      textInputAction: TextInputAction.send,
      onSubmitted: (v) => submitted = v,
      onAttach: () {},
      attachLabel: 'Attach file',
    )));
    await tester.enterText(find.byType(TextField), 'abcdef');
    expect(tester.widget<TextField>(find.byType(TextField)).controller!.text, 'abc');
    await tester.testTextInput.receiveAction(TextInputAction.send);
    expect(submitted, 'abc');
    expect(find.bySemanticsLabel('Attach file'), findsOneWidget);
  });

  testWidgets('AppComposerBar micBuilder replaces the mic while empty, stays during fieldOverride, gives way to send when typing', (tester) async {
    final c = TextEditingController();
    int tapped = 0;
    Widget bar({Widget? override}) => AppComposerBar(
          controller: c,
          onSend: () {},
          onMic: () {},
          fieldOverride: override,
          micBuilder: (_) => GestureDetector(behavior: HitTestBehavior.opaque, key: const ValueKey('mine'), onTap: () => tapped++, child: const SizedBox(width: 40, height: 40)),
        );
    await tester.pumpWidget(host(bar()));
    expect(find.byKey(const ValueKey('mine')), findsOneWidget);
    expect(find.byKey(mic), findsNothing);
    await tester.tap(find.byKey(const ValueKey('mine')));
    expect(tapped, 1);

    await tester.pumpWidget(host(bar(override: const Text('rec'))));
    expect(find.byKey(const ValueKey('mine')), findsOneWidget);

    await tester.pumpWidget(host(bar()));
    await tester.enterText(find.byType(TextField), 'hi');
    await tester.pump();
    expect(find.byKey(const ValueKey('mine')), findsNothing);
    expect(find.byKey(send), findsOneWidget);
  });

  testWidgets('AppComposerBar micBuilder alone (no onMic) still draws the slot', (tester) async {
    await tester.pumpWidget(host(AppComposerBar(
      controller: TextEditingController(),
      micBuilder: (_) => const SizedBox(key: ValueKey('mine'), width: 40, height: 40),
    )));
    expect(find.byKey(const ValueKey('mine')), findsOneWidget);
  });

  testWidgets('AppComposerBar send and mic are 48dp circles in the accent', (tester) async {
    final c = TextEditingController();
    await tester.pumpWidget(host(AppComposerBar(controller: c, onSend: () {}, onMic: () {})));
    Finder disc(Key k) => find.descendant(of: find.byKey(k), matching: find.byWidgetPredicate((w) => w is Material && w.shape is RoundedRectangleBorder));
    final micMat = tester.widget<Material>(disc(mic));
    expect(micMat.color, AppRole.accent);
    expect((micMat.shape as RoundedRectangleBorder).borderRadius, BorderRadius.circular(AppRadius.full.r));
    expect(tester.getSize(find.descendant(of: find.byKey(mic), matching: find.byType(InkWell)).first).shortestSide, closeTo(48, 0.5));
    await tester.enterText(find.byType(TextField), 'hi');
    await tester.pump();
    final sendMat = tester.widget<Material>(disc(send));
    expect(sendMat.color, AppRole.accent);
    expect((sendMat.shape as RoundedRectangleBorder).borderRadius, BorderRadius.circular(AppRadius.full.r));
    expect(tester.getSize(find.descendant(of: find.byKey(send), matching: find.byType(InkWell)).first).shortestSide, closeTo(48, 0.5));
  });
}
