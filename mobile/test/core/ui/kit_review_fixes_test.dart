import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

Widget _appThemed(Widget home) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(theme: LightTheme.theme, home: Scaffold(body: home)),
    );

void main() {
  forEveryLook('AppAvatarRing: a clear gap of the page colour (no fill) separates a thick ring from the picture', (tester, look) async {
    await tester.pumpWidget(kitHost(const Center(
      child: AppAvatarRing(state: AppRingState.unseen, child: SizedBox(width: 40, height: 40)),
    )));
    final d = tester.widget<DecoratedBox>(find.byKey(const ValueKey('avatar_ring'))).decoration as BoxDecoration;
    expect(d.color, isNull);
    expect((d.border as Border).top.width, AppRing.stroke);
    expect(AppRing.stroke, greaterThanOrEqualTo(3.5));
    expect(AppRing.gap, greaterThanOrEqualTo(3));
    const side = 2 * (AppRing.stroke + AppRing.gap);
    expect(tester.getSize(find.byKey(const ValueKey('avatar_ring'))), const Size(40 + side, 40 + side));
  });

  forEveryLook('AppAvatarRing: a seen ring is a grey line that reads on the surface and is not the accent', (tester, look) async {
    expect(contrast(AppAvatarRing.seenColor, AppRole.surface), greaterThanOrEqualTo(3.0));
    expect(AppAvatarRing.seenColor, isNot(AppRole.accent));
    await tester.pumpWidget(kitHost(const Center(
      child: AppAvatarRing(state: AppRingState.seen, child: SizedBox(width: 40, height: 40)),
    )));
    final d = tester.widget<DecoratedBox>(find.byKey(const ValueKey('avatar_ring'))).decoration as BoxDecoration;
    expect((d.border as Border).top.width, AppRing.seenStroke);
    expect(AppRing.seenStroke, lessThan(AppRing.stroke));
  });

  forEveryLook('AppMessageShell: the time of my message reads 4.5:1 and the read tick 3:1 on the bubble', (tester, look) async {
    await tester.pumpWidget(kitHost(const Center(
      child: AppMessageShell(mine: true, time: '10:46', status: AppMessageStatus.read, child: Text('hello')),
    )));
    final time = tester.widget<Text>(find.text('10:46')).style!.color!;
    expect(contrast(Color.alphaBlend(time, AppRole.accent), AppRole.accent), greaterThanOrEqualTo(4.5));
    final tick = tester.widget<Icon>(find.byIcon(Icons.done_all_rounded)).color!;
    expect(tick, AppRole.messageReadTick);
    expect(contrast(Color.alphaBlend(tick, AppRole.accent), AppRole.accent), greaterThanOrEqualTo(3.0));
    await tester.pumpWidget(kitHost(const Center(
      child: AppMessageShell(mine: true, time: '10:46', status: AppMessageStatus.delivered, child: Text('hello')),
    )));
    final soft = tester.widget<Icon>(find.byIcon(Icons.done_all_rounded)).color!;
    expect(contrast(Color.alphaBlend(soft, AppRole.accent), AppRole.accent), greaterThanOrEqualTo(3.0));
  });

  forEveryLook('AppFab: no frame around the button in the app theme', (tester, look) async {
    await tester.pumpWidget(_appThemed(const Center(child: AppFab(icon: Icons.add, semanticLabel: 'n', onPressed: null))));
    for (final m in tester.widgetList<Material>(find.descendant(of: find.byType(FloatingActionButton), matching: find.byType(Material)))) {
      final shape = m.shape;
      if (shape is OutlinedBorder) expect(shape.side, BorderSide.none);
    }
    final fab = tester.widget<FloatingActionButton>(find.byType(FloatingActionButton));
    expect((fab.shape as OutlinedBorder?)?.side ?? BorderSide.none, BorderSide.none);
    expect(fab.focusColor, isNull);
  });

  forEveryLook('AppRecordLockedPanel: send is a 48dp circle like the other buttons', (tester, look) async {
    await tester.pumpWidget(kitHost(Align(
      alignment: Alignment.bottomCenter,
      child: AppRecordLockedPanel(
        elapsed: const Duration(seconds: 3),
        amplitudes: const [0.2, 0.9],
        paused: false,
        onDelete: () {},
        onTogglePause: () {},
        onSend: () {},
        sendLabel: 'Send',
      ),
    )));
    final send = find.byKey(const ValueKey('record_send'));
    expect(tester.getSize(send), const Size(48, 48));
    expect(tester.widget<Material>(send).shape, isA<CircleBorder>());
    expect(tester.getSize(find.byKey(const ValueKey('record_delete'))).height, greaterThanOrEqualTo(48));
  });

  forEveryLook('AppTabPills: the frame of a plain pill is 3:1 on the bar', (tester, look) async {
    final c = AppTabPillColors.current();
    expect(contrast(Color.alphaBlend(c.border, c.background), c.background), greaterThanOrEqualTo(3.0));
  });

  test('InitialsAvatar: the Arabic article is skipped and the name gives its first letter only', () {
    expect(InitialsAvatar.initialsOf('شلة الجامعة'), 'ش');
    expect(InitialsAvatar.initialsOf('أخبار التطبيق'), 'أ');
    expect(InitialsAvatar.initialsOf('الجامعة'), 'ج');
    expect(InitialsAvatar.initialsOf('سارة أحمد'), 'س');
    expect(InitialsAvatar.initialsOf('Sara Ahmed'), 'S');
    expect(InitialsAvatar.initialsOf('ال'), 'ا');
  });
}
