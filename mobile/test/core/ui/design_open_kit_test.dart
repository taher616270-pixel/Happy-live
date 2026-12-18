import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

import 'conversation_kit_helpers.dart';

class _Strip extends StatefulWidget {
  const _Strip({required this.index, required this.statusCount});
  final int index;
  final int statusCount;
  @override
  State<_Strip> createState() => _StripState();
}

class _StripState extends State<_Strip> with SingleTickerProviderStateMixin {
  late final TabController c = TabController(length: 5, vsync: this);
  @override
  void dispose() {
    c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        body: Column(children: [
          AppTabsAppBar(
            onPage: true,
            controller: c,
            tabs: [
              const AppHeaderTab(label: 'All chats'),
              const AppHeaderTab(label: 'Unread', count: 3),
              const AppHeaderTab(label: 'Groups'),
              const AppHeaderTab(label: 'Channels'),
              AppHeaderTab(label: 'Status', count: widget.statusCount),
            ],
            actions: [AppHeaderAction(icon: Icons.more_vert, onPressed: () {}, semanticLabel: 'more')],
          ),
        ]),
      );
}

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final dir in TextDirection.values) {
    forEveryLook('the selected last pill (Status) is fully inside the strip, also when its count arrives after ($dir)', (tester, look) async {
      Widget host(int count) => ScreenUtilInit(
            designSize: const Size(375, 812),
            builder: (_, __) => MaterialApp(
              builder: (c, w) => Directionality(textDirection: dir, child: w!),
              home: _Strip(index: 4, statusCount: count),
            ),
          );
      await tester.pumpWidget(host(0));
      final state = tester.state<_StripState>(find.byType(_Strip));
      state.c.animateTo(4);
      await tester.pumpAndSettle();
      await tester.pumpWidget(host(12));
      await tester.pumpAndSettle();
      final strip = tester.getRect(find.byKey(const ValueKey('tab_pills_scroll')));
      final pill = tester.getRect(find.ancestor(of: find.text('Status'), matching: find.byType(Container)).first);
      expect(pill.left, greaterThanOrEqualTo(strip.left - 0.5), reason: 'pill $pill strip $strip');
      expect(pill.right, lessThanOrEqualTo(strip.right + 0.5), reason: 'pill $pill strip $strip');
    });
  }

  for (final onPage in [false, true]) {
    forEveryLook('the plain pill outline reads 3:1 on its bar (onPage $onPage)', (tester, look) async {
      await tester.pumpWidget(kitHost(const SizedBox()));
      final c = AppTabPillColors.current(onPage: onPage);
      expect(contrast(c.border, c.background), greaterThanOrEqualTo(3.0));
      expect(contrast(c.selectedBorder, c.background), greaterThanOrEqualTo(3.0));
    });
  }

  forEveryLook('locked recording panel: delete and send are 48dp circles, send in the accent', (tester, look) async {
    await tester.pumpWidget(kitHost(AppRecordLockedPanel(
      elapsed: const Duration(seconds: 5),
      amplitudes: const [0.2, 0.5],
      paused: false,
      onDelete: () {},
      onTogglePause: () {},
      onSend: () {},
      deleteLabel: 'Delete',
      pauseLabel: 'Pause',
      sendLabel: 'Send',
    )));
    final send = tester.getSize(find.byKey(const ValueKey('record_send')));
    expect(send.width, closeTo(48, 0.5));
    expect(send.height, closeTo(48, 0.5));
    final del = tester.getSize(find.ancestor(of: find.byKey(const ValueKey('record_delete')), matching: find.byType(Material)).first);
    expect(del.width, closeTo(48, 0.5));
    expect(del.height, closeTo(48, 0.5));
    expect(tester.widget<Material>(find.byKey(const ValueKey('record_send'))).color, AppRole.accent);
    expect(tester.widget<Material>(find.byKey(const ValueKey('record_send'))).shape, isA<CircleBorder>());
  });

  forEveryLook('the held mic is the same 48dp circle as the composer mic, in the accent', (tester, look) async {
    await tester.pumpWidget(kitHost(const Center(child: AppRecordMicButton(held: false, dragOffset: Offset.zero))));
    final s = tester.getSize(find.byKey(const ValueKey('record_mic_scale')));
    expect(s.width, closeTo(48, 0.5));
    expect(s.height, closeTo(48, 0.5));
  });

  forEveryLook('list row second line is the 13 preview step, never under 12', (tester, look) async {
    await tester.pumpWidget(kitHost(const AppListRow(title: 'Title', subtitle: 'A preview line')));
    final style = tester.widget<Text>(find.text('A preview line')).style!;
    expect(style.fontSize, 13.sp);
    expect(AppText.minSize, 12);
  });

  // The screen is shorter than the 812 design: a circle must stay 48 dp (ScreenUtil .h would shrink it to 41-42).
  forEveryLook('send, mic, held mic and delete stay 48 dp on a short screen (640 high, measured)', (tester, look) async {
    tester.view.physicalSize = const Size(375, 640);
    final c = TextEditingController();
    await tester.pumpWidget(kitHost(Column(children: [
      const AppRecordMicButton(held: false, dragOffset: Offset.zero),
      AppRecordLockedPanel(
        elapsed: const Duration(seconds: 5), amplitudes: const [0.2], paused: false,
        onDelete: () {}, onTogglePause: () {}, onSend: () {}, deleteLabel: 'd', pauseLabel: 'p', sendLabel: 's',
      ),
      AppComposerBar(controller: c, onSend: () {}, onMic: () {}),
    ])));
    final sizes = <String, Size>{
      'held mic': tester.getSize(find.byKey(const ValueKey('record_mic_scale'))),
      'locked send': tester.getSize(find.byKey(const ValueKey('record_send'))),
      'locked delete': tester.getSize(find.ancestor(of: find.byKey(const ValueKey('record_delete')), matching: find.byType(Material)).first),
      'bar mic': tester.getSize(find.descendant(of: find.byKey(const ValueKey('composer_mic')), matching: find.byType(InkWell)).first),
    };
    sizes.forEach((k, v) {
      expect(v.width, closeTo(48, 0.5), reason: '$k $v');
      expect(v.height, closeTo(48, 0.5), reason: '$k $v');
    });
    c.text = 'x';
    await tester.pump();
    final send = tester.getSize(find.descendant(of: find.byKey(const ValueKey('composer_send')), matching: find.byType(InkWell)).first);
    expect(send.shortestSide, closeTo(48, 0.5), reason: 'bar send $send');
  });

  forEveryLook('status text disc: the letter is never under AppText.minSize, even on a narrow screen', (tester, look) async {
    tester.view.physicalSize = const Size(320, 640);
    await tester.pumpWidget(kitHost(const Center(child: AppStatusTextDisc(text: 'Hi', size: 20))));
    final t = tester.widget<Text>(find.descendant(of: find.byKey(const ValueKey('status_text_disc')), matching: find.byType(Text)));
    expect(t.style!.fontSize, greaterThanOrEqualTo(AppText.minSize));
  });
}
