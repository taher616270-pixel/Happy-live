import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

import 'conversation_kit_helpers.dart';

Widget player({
  bool playing = false,
  Duration position = Duration.zero,
  Duration duration = const Duration(seconds: 9),
  VoidCallback? onToggle,
  ValueChanged<Duration>? onSeek,
  bool loading = false,
  bool failed = false,
  VoidCallback? onRetry,
  bool mine = false,
  String? avatar,
  List<double>? amplitudes,
  double speed = 1,
  ValueChanged<double>? onSpeedChange,
  String? timeLabel,
  String? playLabel,
  String? retryLabel,
}) => AppVoicePlayer(
  playing: playing,
  position: position,
  duration: duration,
  onToggle: onToggle ?? () {},
  onSeek: onSeek,
  loading: loading,
  failed: failed,
  onRetry: onRetry,
  mine: mine,
  avatar: avatar,
  avatarName: 'Sara',
  amplitudes: amplitudes,
  speed: speed,
  onSpeedChange: onSpeedChange,
  timeLabel: timeLabel,
  playLabel: playLabel,
  retryLabel: retryLabel,
);

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  testWidgets('shows the length when idle, the position when playing, toggles and clamps', (tester) async {
    var toggles = 0;
    await tester.pumpWidget(kitHost(player(duration: const Duration(seconds: 75), onToggle: () => toggles++)));
    expect(find.text('1:15'), findsOneWidget);
    await tester.tap(find.byIcon(Icons.play_arrow_rounded));
    expect(toggles, 1);
    await tester.pumpWidget(kitHost(player(playing: true, position: const Duration(seconds: 5), duration: const Duration(seconds: 60))));
    expect(find.text('0:05'), findsOneWidget);
    await tester.pumpWidget(kitHost(player(playing: true, position: const Duration(seconds: 90), duration: const Duration(seconds: 60))));
    expect(tester.takeException(), isNull);
  });

  testWidgets('a tap on the wave seeks, mirrored in RTL', (tester) async {
    Duration? seek;
    await tester.pumpWidget(kitHost(player(duration: const Duration(seconds: 10), onSeek: (d) => seek = d)));
    final r = tester.getRect(find.byKey(const ValueKey('voice_wave')));
    await tester.tapAt(Offset(r.left + r.width * 0.25, r.center.dy));
    expect(seek!.inMilliseconds, closeTo(2500, 120));

    await tester.pumpWidget(kitHost(player(duration: const Duration(seconds: 10), onSeek: (d) => seek = d), dir: TextDirection.rtl));
    final rr = tester.getRect(find.byKey(const ValueKey('voice_wave')));
    await tester.tapAt(Offset(rr.left + rr.width * 0.25, rr.center.dy));
    expect(seek!.inMilliseconds, closeTo(7500, 120), reason: 'the start is the right side in RTL');
  });

  testWidgets('loading shows a spinner and blocks the toggle and the seek', (tester) async {
    var toggles = 0;
    Duration? seek;
    await tester.pumpWidget(kitHost(player(loading: true, onToggle: () => toggles++, onSeek: (d) => seek = d)));
    expect(find.byKey(const ValueKey('voice_loading')), findsOneWidget);
    expect(find.byIcon(Icons.play_arrow_rounded), findsNothing);
    await tester.tap(find.byKey(const ValueKey('voice_loading')));
    await tester.tap(find.byKey(const ValueKey('voice_wave')));
    expect((toggles, seek), (0, null));
  });

  testWidgets('a failure shows a retry button that calls onRetry, not play', (tester) async {
    var retries = 0, toggles = 0;
    await tester.pumpWidget(kitHost(player(failed: true, onRetry: () => retries++, onToggle: () => toggles++, retryLabel: 'Retry')));
    expect(find.byIcon(Icons.play_arrow_rounded), findsNothing);
    expect(find.bySemanticsLabel('Retry'), findsOneWidget);
    await tester.tap(find.byIcon(Icons.refresh_rounded));
    expect((retries, toggles), (1, 0));
  });

  testWidgets('the speed chip shows the speed, sends the next one (1, 1.5, 2, 1) and is absent without a handler', (tester) async {
    for (final (now, next) in [(1.0, 1.5), (1.5, 2.0), (2.0, 1.0)]) {
      final heard = <double>[];
      await tester.pumpWidget(kitHost(player(speed: now, onSpeedChange: heard.add)));
      expect(find.text(AppVoicePlayer.speedText(now)), findsOneWidget);
      await tester.tap(find.byKey(const ValueKey('voice_speed')));
      expect(heard, [next]);
    }
    expect(AppVoicePlayer.speedText(1.5), '1.5x');
    await tester.pumpWidget(kitHost(player()));
    expect(find.byKey(const ValueKey('voice_speed')), findsNothing);
  });

  testWidgets('the picture and its mic only when avatar is given; the clock only when given', (tester) async {
    await tester.pumpWidget(kitHost(player()));
    expect(find.byKey(const ValueKey('voice_avatar')), findsNothing);
    expect(find.byKey(const ValueKey('voice_mic')), findsNothing);
    expect(find.byKey(const ValueKey('voice_clock')), findsNothing);
    await tester.pumpWidget(kitHost(player(avatar: '', timeLabel: '11:35')));
    expect(find.byKey(const ValueKey('voice_avatar')), findsOneWidget);
    expect(find.byKey(const ValueKey('voice_mic')), findsOneWidget);
    expect(find.text('S'), findsOneWidget);
    expect(find.text('11:35'), findsOneWidget);
  });

  test('with no amplitudes the shape is fixed by the seed', () {
    expect(AppVoicePlayer.seededWave(3, 40), AppVoicePlayer.seededWave(3, 40));
    expect(AppVoicePlayer.seededWave(3, 40), isNot(AppVoicePlayer.seededWave(4, 40)));
    expect(AppVoicePlayer.seededWave(3, 40).every((v) => v > 0 && v <= 1), isTrue);
  });

  testWidgets('given amplitudes (even too few or empty) lay out without error', (tester) async {
    await tester.pumpWidget(kitHost(player(amplitudes: const [0.1, 0.9, 0.5], position: const Duration(seconds: 3))));
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(kitHost(player(amplitudes: const [])));
    expect(tester.takeException(), isNull);
  });

  testWidgets('RTL puts the button on the right and the picture on the left; no overflow in a narrow bubble', (tester) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(kitHost(
      SizedBox(width: 200, child: player(avatar: '', onSpeedChange: (_) {}, timeLabel: '11:35', playLabel: 'p')),
      dir: TextDirection.rtl,
    ));
    expect(tester.takeException(), isNull);
    expect(tester.getCenter(find.byIcon(Icons.play_arrow_rounded)).dx, greaterThan(tester.getCenter(find.byKey(const ValueKey('voice_avatar'))).dx));
  });

  testWidgets('names its button with the label it is given', (tester) async {
    await tester.pumpWidget(kitHost(player(playLabel: 'Lecture')));
    expect(find.bySemanticsLabel('Lecture'), findsOneWidget);
  });

  for (final mine in [false, true]) {
    forEveryLook('the length, speed and clock read 4.5:1 and the wave 3:1 (mine: $mine)', (tester, look) async {
      final bubble = mine ? AppRole.accent : AppRole.surface;
      await tester.pumpWidget(kitHost(
        ColoredBox(
          color: bubble,
          child: player(mine: mine, avatar: '', onSpeedChange: (_) {}, timeLabel: '11:35', position: const Duration(seconds: 3)),
        ),
      ));
      for (final key in ['voice_time', 'voice_clock']) {
        final ink = tester.widget<Text>(find.byKey(ValueKey(key))).style!.color!;
        expect(contrast(Color.alphaBlend(ink, bubble), bubble), greaterThanOrEqualTo(4.5), reason: '$key $look');
      }
      final speedInk = tester.widget<Text>(find.text('1x')).style!.color!;
      expect(contrast(speedInk, bubble), greaterThanOrEqualTo(4.5), reason: 'speed $look');
      final idle = mine ? AppRole.onAccent.withValues(alpha: 0.45) : AppRole.textSecondary.withValues(alpha: 0.55);
      final played = mine ? AppRole.onAccent : AppRole.accent;
      expect(contrast(played, bubble), greaterThanOrEqualTo(3.0), reason: 'played bars $look');
      expect(contrast(Color.alphaBlend(idle, bubble), bubble), greaterThanOrEqualTo(1.8), reason: 'idle bars still visible $look');
    });
  }

  for (final mine in [true, false]) {
    for (final dir in [TextDirection.ltr, TextDirection.rtl]) {
      testWidgets('player sits in AppMessageShell without an intrinsic-size error and still seeks (mine: $mine, $dir)', (tester) async {
        Duration? seek;
        await tester.pumpWidget(kitHost(
          AppMessageShell(
            mine: mine,
            time: '10:30',
            child: player(mine: mine, onSeek: (d) => seek = d, avatar: null, onSpeedChange: (_) {}, timeLabel: '10:30'),
          ),
          dir: dir,
        ));
        expect(tester.takeException(), isNull);
        expect(find.byKey(const ValueKey('voice_wave')), findsOneWidget);
        expect(tester.getSize(find.byKey(const ValueKey('voice_wave'))).width, greaterThan(80));
        await tester.tapAt(tester.getCenter(find.byKey(const ValueKey('voice_wave'))));
        expect(seek, isNotNull);
        expect(seek!.inMilliseconds, inInclusiveRange(3000, 6000));
      });
    }
  }
}
