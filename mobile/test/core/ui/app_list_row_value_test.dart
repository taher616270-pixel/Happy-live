import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// The row of a settings list that carries a value at its end ("Phone number   +20 78", "Language   English >").
///
/// The title was an `Expanded` against a `Flexible(flex: 2)` value, so it got a third of the free width however short the value was:
/// "Phone number" and "Language settings" wrapped to two lines beside "+20•••••••78" and "English" (the account page).
/// The value now takes its own width and the title takes all the rest; and the title comes first, so a long value is cut before a title that
/// fits on one line wraps ("Language settings" beside "Espanol (Latinoamerica)": the value took half the row and the title wrapped with room to
/// spare). The value keeps at least 30% of the row, where a title too long for the rest wraps.
///
/// The page is 375 wide and the row has 16 of padding on each side, a 24 icon and a 12 gap before the title, an 8 gap before the value
/// and, on a row you can tap, an 8 gap and a 12 chevron after it. The widths of the texts are measured, not computed, so the test does
/// not depend on the font it runs with.
void main() {
  const row = 375 - 2 * 16.0;
  const lead = 24 + 12.0;
  const gap = 8.0;
  const chevron = 8 + 12.0;
  const valueFloor = 0.3;

  Future<void> pumpRow(WidgetTester tester, Widget child, {required TextDirection dir, double textScale = 1}) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(kitHost(
      Builder(
        builder: (context) => MediaQuery(
          data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(textScale)),
          child: Align(alignment: Alignment.topCenter, child: child),
        ),
      ),
      dir: dir,
    ));
  }

  Finder titleArea() => find.descendant(of: find.byType(AppListRow), matching: find.byType(Expanded)).first;

  /// The size the title has on a line of its own: what "not wrapped" means whatever the font.
  Future<Size> titleOnItsOwn(WidgetTester tester, String title, {required TextDirection dir}) async {
    await pumpRow(tester, AppListRow(icon: Icons.person, title: title), dir: dir);
    return tester.getSize(find.text(title));
  }

  final cases = <({String name, TextDirection dir, String title, String value, bool tappable})>[
    (name: 'English, no chevron', dir: TextDirection.ltr, title: 'Phone number', value: '+20 78', tappable: false),
    (name: 'English, with chevron', dir: TextDirection.ltr, title: 'Language', value: 'English', tappable: true),
    (name: 'Arabic, no chevron', dir: TextDirection.rtl, title: 'رقم الهاتف', value: '+٢٠ ٧٨', tappable: false),
    (name: 'Arabic, with chevron', dir: TextDirection.rtl, title: 'اللغة', value: 'العربية', tappable: true),
  ];

  for (final c in cases) {
    testWidgets('a short value takes its own width, the title takes the rest and stays on one line (${c.name})', (tester) async {
      final single = await titleOnItsOwn(tester, c.title, dir: c.dir);
      await pumpRow(
        tester,
        AppListRow(icon: Icons.language, title: c.title, value: c.value, onTap: c.tappable ? () {} : null),
        dir: c.dir,
      );
      expect(tester.takeException(), isNull);

      final valueWidth = tester.getSize(find.text(c.value)).width;
      expect(valueWidth, lessThan(row * valueFloor), reason: 'a short value keeps its own width, it does not grow to what the title leaves');

      final free = row - lead - gap - valueWidth - (c.tappable ? chevron : 0);
      expect(tester.getSize(titleArea()).width, closeTo(free, 0.01),
          reason: 'the title has everything the value, the icon and the chevron leave (it had a third of the free width)');
      expect(tester.getSize(find.text(c.title)), single, reason: 'so "${c.title}" is one line, as it is without a value');
    });

    testWidgets('the value sits at the end of the row, after the title (${c.name})', (tester) async {
      await pumpRow(
        tester,
        AppListRow(icon: Icons.language, title: c.title, value: c.value, onTap: c.tappable ? () {} : null),
        dir: c.dir,
      );
      final rtl = c.dir == TextDirection.rtl;
      final value = find.text(c.value);
      final title = find.text(c.title);
      expect(rtl ? tester.getCenter(value).dx < tester.getCenter(title).dx : tester.getCenter(value).dx > tester.getCenter(title).dx, isTrue);
      final edge = rtl ? tester.getTopLeft(value).dx : 375 - tester.getTopRight(value).dx;
      expect(edge, closeTo(c.tappable ? 16 + chevron : 16, 0.01), reason: 'flush with the end padding, or with the chevron');
    });
  }

  for (final dir in TextDirection.values) {
    testWidgets('a long value takes what the title leaves of the row, is cut with an ellipsis, never overflows, and the title is untouched (${dir.name})', (tester) async {
      const bio = 'A very long bio that must be cut with an ellipsis and never overflow the row at all';
      final single = await titleOnItsOwn(tester, 'Bio', dir: dir);
      await pumpRow(tester, AppListRow(icon: Icons.person, title: 'Bio', value: bio, onTap: () {}), dir: dir);
      expect(tester.takeException(), isNull);
      expect(tester.getSize(find.text(bio)).width, closeTo(row - lead - gap - chevron - single.width, 1.01), reason: 'all that the title and the icon leave');
      expect(tester.renderObject<RenderParagraph>(find.text(bio)).didExceedMaxLines, isTrue, reason: 'one line, ellipsised');
      expect(tester.getSize(find.text('Bio')), single);
    });

    testWidgets('a title that fits on its line keeps it beside a long value that would have taken half the row (${dir.name})', (tester) async {
      const title = 'Language';
      const value = 'Espanol (Latinoamerica) and the rest of what is written here';
      final single = await titleOnItsOwn(tester, title, dir: dir);
      expect(row - lead - gap - chevron - row * 0.5, lessThan(single.width), reason: 'the premise: beside a value of half the row the title would wrap');
      expect(row - lead - gap - chevron - row * valueFloor, greaterThan(single.width), reason: 'and it fits beside the least a value keeps');
      await pumpRow(tester, AppListRow(icon: Icons.language, title: title, value: value, onTap: () {}), dir: dir);
      expect(tester.takeException(), isNull);
      expect(tester.getSize(find.text(title)), single, reason: 'the title stays on its one line');
      expect(tester.getSize(find.text(value)).width, closeTo(row - lead - gap - chevron - single.width, 1.01), reason: 'and the value gives way');
      expect(tester.renderObject<RenderParagraph>(find.text(value)).didExceedMaxLines, isTrue);
    });

    testWidgets('a long title and a long value share the row without overflow, the title wraps and the value keeps 30% of it (${dir.name})', (tester) async {
      const title = 'Notification settings for every chat and every group';
      const value = 'Enabled for all the chats and groups you are in';
      await pumpRow(tester, AppListRow(icon: Icons.notifications_none, title: title, value: value, onTap: () {}), dir: dir);
      expect(tester.takeException(), isNull);
      expect(tester.getSize(find.text(value)).width, closeTo(row * valueFloor, 0.01));
      expect(tester.getSize(titleArea()).width, closeTo(row - lead - gap - row * valueFloor - chevron, 0.01));
      expect(tester.getSize(find.text(title)).height, greaterThan(15 * 1.5), reason: 'more than one line');
    });

    testWidgets('the title is measured at the text size in force: at 1.6 times it still keeps its line beside a long value (${dir.name})', (tester) async {
      const value = 'A very long bio that must be cut with an ellipsis and never overflow the row at all';
      await pumpRow(tester, const AppListRow(icon: Icons.person, title: 'Bio'), dir: dir, textScale: 1.6);
      final single = tester.getSize(find.text('Bio'));
      await pumpRow(tester, AppListRow(icon: Icons.person, title: 'Bio', value: value, onTap: () {}), dir: dir, textScale: 1.6);
      expect(tester.takeException(), isNull);
      expect(tester.getSize(find.text('Bio')), single, reason: 'one line, as it is on its own');
      expect(tester.getSize(find.text(value)).width, closeTo(row - lead - gap - chevron - single.width, 1.01));
    });

    testWidgets('at a large text size nothing overflows (${dir.name})', (tester) async {
      await pumpRow(
        tester,
        const AppSection(children: [
          AppListRow(icon: Icons.phone, title: 'Phone number', value: '+20•••••••78'),
          AppListRow(icon: Icons.language, title: 'Language settings', value: 'English', onTap: _noop),
        ]),
        dir: dir,
        textScale: 1.6,
      );
      expect(tester.takeException(), isNull);
    });

    testWidgets('an empty value draws nothing and the title keeps the whole row (${dir.name})', (tester) async {
      await pumpRow(tester, const AppListRow(icon: Icons.person, title: 'Name', value: ''), dir: dir);
      expect(tester.getSize(titleArea()).width, closeTo(row - lead, 0.01));
    });
  }
}

void _noop() {}
