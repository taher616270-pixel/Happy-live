import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

import 'arrow_direction_helpers.dart';
import 'conversation_kit_helpers.dart';

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final dir in TextDirection.values) {
    forEveryLook('recording, holding: the mic grows and follows the finger, the lock pill closes at 1 ($dir)', (tester, look) async {
      Widget build({bool held = false, Offset drag = Offset.zero, double lock = 0}) => kitHost(
            Center(child: Column(mainAxisSize: MainAxisSize.min, children: [
              AppRecordLockPill(progress: lock),
              AppRecordMicButton(held: held, dragOffset: drag),
            ])),
            dir: dir,
          );
      await tester.pumpWidget(build());
      final home = tester.getCenter(find.byKey(const ValueKey('record_mic_move')));
      expect(tester.widget<AnimatedScale>(find.byKey(const ValueKey('record_mic_scale'))).scale, 1);
      expect(find.byKey(const ValueKey('record_lock_open')), findsOneWidget);
      await tester.pumpWidget(build(held: true, drag: const Offset(-40, -30)));
      await tester.pumpAndSettle();
      expect(tester.widget<AnimatedScale>(find.byKey(const ValueKey('record_mic_scale'))).scale, greaterThan(1));
      final moved = tester.getCenter(find.byKey(const ValueKey('record_mic_scale')));
      expect(moved - home, const Offset(-40, -30));
      await tester.pumpWidget(build(lock: 0.5));
      final tall = tester.getSize(find.byKey(const ValueKey('record_lock_pill'))).height;
      await tester.pumpWidget(build(held: true, drag: const Offset(0, -80), lock: 1));
      expect(find.byKey(const ValueKey('record_lock_closed')), findsOneWidget);
      expect(tester.getSize(find.byKey(const ValueKey('record_lock_pill'))).height, lessThan(tall));
    });

    forEveryLook('recording, holding: the slide bar has a red mic, the time and a hint that points the cancel way ($dir)', (tester, look) async {
      Widget build(double p) => kitHost(AppRecordSlideBar(elapsed: const Duration(seconds: 3), slideLabel: 'Slide to cancel', cancelProgress: p), dir: dir);
      await tester.pumpWidget(build(0));
      expect(find.text('0:03'), findsOneWidget);
      expect(find.byKey(ValueKey(dir == TextDirection.rtl ? 'record_arrow_right' : 'record_arrow_left')), findsOneWidget);
      expect(arrowIsDrawnPointingRight(tester, find.byKey(ValueKey(dir == TextDirection.rtl ? 'record_arrow_right' : 'record_arrow_left'))), dir == TextDirection.rtl,
          reason: 'the arrow is DRAWN pointing the way the hint slides (toward the start side), not just named so: $dir');
      expect(tester.widget<Icon>(find.byKey(const ValueKey('record_dot'))).color, AppRole.dangerText);
      final hintAtRest = tester.getCenter(find.text('Slide to cancel')).dx;
      await tester.pumpWidget(build(0.6));
      expect(tester.widget<Opacity>(find.byKey(const ValueKey('record_slide_hint'))).opacity, closeTo(0.4, 1e-9));
      final shift = tester.getCenter(find.text('Slide to cancel')).dx - hintAtRest;
      expect(dir == TextDirection.rtl ? shift > 0 : shift < 0, isTrue);
      final time = tester.widget<Text>(find.text('0:03')).style!.color!;
      expect(contrast(time, AppRole.surfaceSunken), greaterThanOrEqualTo(3.0));
    });

    forEveryLook('recording, locked: wave and time, red delete, pause/resume, send ($dir)', (tester, look) async {
      int del = 0, toggles = 0, sends = 0;
      Widget build(bool paused) => kitHost(
            Align(
              alignment: Alignment.bottomCenter,
              child: AppRecordLockedPanel(
                elapsed: const Duration(seconds: 11),
                amplitudes: const [0.2, 0.9, 0.5, 0.7],
                paused: paused,
                onDelete: () => del++,
                onTogglePause: () => toggles++,
                onSend: () => sends++,
                pauseLabel: 'Pause',
                resumeLabel: 'Resume',
                sendLabel: 'Send',
              ),
            ),
            dir: dir,
          );
      await tester.pumpWidget(build(false));
      expect(find.text('0:11'), findsOneWidget);
      expect(find.text('Pause'), findsOneWidget);
      expect(find.byKey(const ValueKey('record_icon_pause')), findsOneWidget);
      expect(tester.widget<Icon>(find.descendant(of: find.byKey(const ValueKey('record_delete')), matching: find.byType(Icon))).color, AppRole.dangerText);
      await tester.tap(find.byKey(const ValueKey('record_delete')));
      await tester.tap(find.byKey(const ValueKey('record_toggle')));
      await tester.tap(find.byKey(const ValueKey('record_send')));
      expect([del, toggles, sends], [1, 1, 1]);
      await tester.pumpWidget(build(true));
      expect(find.text('Resume'), findsOneWidget);
      expect(find.byKey(const ValueKey('record_icon_resume')), findsOneWidget);
      // delete is at the start side in both directions; send at the end
      final d = tester.getCenter(find.byKey(const ValueKey('record_delete'))).dx;
      final s = tester.getCenter(find.byKey(const ValueKey('record_send'))).dx;
      expect(dir == TextDirection.ltr ? d < s : d > s, isTrue);
    });
  }
}
