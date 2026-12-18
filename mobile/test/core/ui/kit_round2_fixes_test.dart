import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

const _tabs = ['All', 'Unread', 'Groups', 'Channels', 'Favourites', 'Status'];

Widget _pills(TextDirection dir, int index) => kitHost(
      DefaultTabController(
        length: _tabs.length,
        initialIndex: index,
        child: AppScaffold(
          appBar: AppTabsAppBar(tabs: [for (final t in _tabs) AppHeaderTab(label: t)]),
          body: const SizedBox(),
        ),
      ),
      dir: dir,
      scaffold: false,
    );

void main() {
  for (final dir in TextDirection.values) {
    forEveryLook('j1: the selected pill is fully on screen with a 16dp margin even when it is the last one, from the first frame ($dir)', (tester, look) async {
      await tester.pumpWidget(_pills(dir, _tabs.length - 1));
      await tester.pumpAndSettle();
      final r = tester.getRect(find.text('Status'));
      expect(r.left, greaterThanOrEqualTo(16), reason: '$r');
      expect(r.right, lessThanOrEqualTo(375 - 16), reason: '$r');
    });

    forEveryLook('j1: selecting the first pill again brings it back on screen ($dir)', (tester, look) async {
      await tester.pumpWidget(_pills(dir, _tabs.length - 1));
      await tester.pumpAndSettle();
      DefaultTabController.of(tester.element(find.text('Status'))).animateTo(0);
      await tester.pumpAndSettle();
      final r = tester.getRect(find.text('All'));
      expect(r.left, greaterThanOrEqualTo(0));
      expect(r.right, lessThanOrEqualTo(375));
    });
  }

  forEveryLook('j6: the plain pill frame reads 3:1 on the page, a plain one too', (tester, look) async {
    await tester.pumpWidget(_pills(TextDirection.ltr, 0));
    for (final onPage in [false, true]) {
      final c = AppTabPillColors.current(onPage: onPage);
      expect(contrast(c.border, c.background), greaterThanOrEqualTo(3.0));
    }
  });

  forEveryLook('j4: no text the kit draws is under the minimum size', (tester, look) async {
    await tester.pumpWidget(kitHost(Column(children: [
      const AppCountDot(count: 5),
      const AppMessageShell(mine: false, time: '10:30', child: Text('x')),
      Builder(builder: (c) => Text('m', style: AppText.micro(c))),
    ])));
    for (final t in tester.widgetList<Text>(find.byType(Text))) {
      final size = t.style?.fontSize;
      if (size != null) expect(size, greaterThanOrEqualTo(AppText.minSize), reason: t.data);
    }
    expect(find.text('10:30'), findsOneWidget);
  });

  test('j4: the kit sources never name a font size under the minimum', () {
    final bad = <String>[];
    for (final f in Directory('lib/src/core/ui').listSync().whereType<File>().where((f) => f.path.endsWith('.dart'))) {
      final lines = f.readAsLinesSync();
      for (var i = 0; i < lines.length; i++) {
        final m = RegExp(r'\.size\((\d+(\.\d+)?)\)|fontSize: *(\d+(\.\d+)?)[,)]').firstMatch(lines[i]);
        final n = m == null ? null : double.tryParse(m.group(1) ?? m.group(3) ?? '');
        if (n != null && n > 0 && n < AppText.minSize) bad.add('${f.path}:${i + 1}');
      }
    }
    expect(bad, isEmpty);
  });

  forEveryLook('j5: a text status inside the ring shows one readable letter that fits', (tester, look) async {
    await tester.pumpWidget(kitHost(const Center(
      child: AppAvatarRing(state: AppRingState.unseen, child: AppStatusTextDisc(text: 'صباح الخير عليكم جميعا', size: 40)),
    )));
    final t = tester.widget<Text>(find.descendant(of: find.byKey(const ValueKey('status_text_disc')), matching: find.byType(Text)));
    expect(t.data, 'ص');
    expect(t.style!.fontSize, greaterThanOrEqualTo(AppText.minSize));
    expect(contrast(t.style!.color!, AppRole.accent), greaterThanOrEqualTo(4.5));
    final disc = tester.getRect(find.byKey(const ValueKey('status_text_disc')));
    expect(tester.getRect(find.text('ص')).size.width, lessThanOrEqualTo(disc.width));
  });

  testWidgets('Arabic initials are one letter, never a joined pair', (tester) async {
    await tester.pumpWidget(kitHost(const InitialsAvatar(name: 'شلة الجامعة', size: 40)));
    expect(find.text('ش'), findsOneWidget);
    expect(find.text('ج'), findsNothing);
    expect(find.text('شج'), findsNothing);
  });
}
