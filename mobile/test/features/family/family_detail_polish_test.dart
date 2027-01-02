// The family detail page (v37 shots): the status bar icons against the bar, the three top controls on one axis, the 1px edge under the pinned
// bar, and the level row that exists only when the panel has family levels defined.

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart' show AppProgress, AppRole;
import 'package:general/src/features/family/presentation/family_screen/view/family_screen.dart';

import 'family_walk_harness.dart';

Map<String, Object?> _show(Object? level) => {
      'id': 5,
      'name': 'Desert Eagles',
      'introduce': 'x',
      'image': '',
      'max_num_of_members': 50,
      'num_of_members': 1,
      'am_i_admin': false,
      'am_i_owner': false,
      'am_i_member': false,
      'requested': false,
      'num_of_requests': 0,
      'owner': {'id': 1, 'name': 'Omar', 'family_id': '5', 'family_status': 2, 'is_family_admin': false, 'profile': {'age': 30, 'gender': 0, 'image': ''}},
      'members': <Object?>[],
      if (level != null) 'level': level,
    };

Map<String, Object?> _level({String name = 'L2', String? next = 'L3', int exp = 1800, int nextExp = 5000, double per = 0.2, bool last = false}) => {
      'level_exp': 1000,
      'level_name': name,
      'level_img': '',
      'family_exp': exp,
      'over_current_level_exp': 800,
      'next_exp': nextExp,
      'next_img': '',
      'next_name': next,
      'per': per,
      'rem': 3200,
      'is_last_level': last,
    };

void main() {
  setUp(walkSetUp);
  tearDown(walkTearDown);

  Future<void> open(WidgetTester t, Object? level, {bool dark = false, bool rtl = false}) async {
    answers['GET /families/show/5'] = _show(level);
    await pumpWalk(t, const FamilyScreen(familyId: '5'), dark: dark, rtl: rtl);
    await settle(t);
  }

  final row = find.byKey(const ValueKey('family_level_row'));

  // What a panel with no family levels sends: a level with empty names, 0 points, no next, and "last level" true.
  final noLevelsShapes = <String, Object?>{
    'no level key': null,
    'empty level (what the server sends)': {'level_exp': 0, 'level_name': '', 'level_img': '', 'family_exp': 0, 'over_current_level_exp': 0, 'next_exp': 0, 'next_name': null, 'next_img': null, 'per': 0, 'rem': 0, 'is_last_level': true},
  };
  for (final c in noLevelsShapes.entries) {
    testWidgets('no levels defined (${c.key}): the level row is not in the tree and no "0/0" is drawn', (t) async {
      await open(t, c.value);
      expect(find.text('Desert Eagles'), findsOneWidget);
      expect(row, findsNothing);
      expect(find.byIcon(Icons.local_fire_department), findsNothing);
      expect(find.byType(AppProgress), findsNothing);
      expect(find.textContaining('0/0'), findsNothing);
      expect(find.textContaining('0 / 0'), findsNothing);
      expect(find.textContaining('Next'), findsNothing);
    });
  }

  for (final rtl in [false, true]) {
    testWidgets('first time on a ladder: flame in the accent ink, "0 / 500" left to right, empty bar on the sunken track, the sentence (${rtl ? 'rtl' : 'ltr'})', (t) async {
      await open(t, _level(name: 'L1', next: 'L2', exp: 0, nextExp: 500, per: 0), rtl: rtl);
      expect(row, findsOneWidget);
      final flame = t.widget<Icon>(find.byIcon(Icons.local_fire_department));
      expect(flame.color, AppRole.accentText);
      final counter = find.byKey(const ValueKey('family_level_counter'));
      expect(t.widget<Text>(counter).data, '0 / 500');
      expect(Directionality.of(t.element(counter)), TextDirection.ltr);
      final bar = t.widget<AppProgress>(find.byType(AppProgress));
      expect(bar.value, 0);
      expect(bar.backgroundColor, AppRole.surfaceSunken);
      expect(find.textContaining('Current level: \u2068L1\u2069. Next: \u2068L2\u2069'), findsOneWidget);
    });
  }

  testWidgets('before the first level: the next level alone, no "current" with an empty name', (t) async {
    await open(t, _level(name: '', next: 'L1', exp: 0, nextExp: 500, per: 0));
    expect(row, findsOneWidget);
    expect(find.textContaining('Next level: \u2068L1\u2069'), findsOneWidget);
    expect(find.textContaining('Current level'), findsNothing);
  });

  final line = find.byKey(const ValueKey('family_level_line'));

  testWidgets('an empty name drops its part of the sentence: no "Current level: ." and no "Next: ."', (t) async {
    await open(t, _level(name: 'L2', next: '', per: 0.5));
    expect(t.widget<Text>(line).data, 'Current level: \u2068L2\u2069');
    expect(find.textContaining('Next'), findsNothing);
    expect(find.textContaining(': .'), findsNothing);
  });

  testWidgets('a long name: at most two lines, an ellipsis, inside the card width', (t) async {
    await open(t, _level(name: 'The Very Long Level Name That Keeps Going ' * 4, next: 'Another Very Long Next Level Name ' * 4));
    final text = t.widget<Text>(line);
    expect(text.maxLines, 2);
    expect(text.overflow, TextOverflow.ellipsis);
    final box = t.renderObject<RenderParagraph>(line);
    expect(box.didExceedMaxLines, isTrue);
    expect(t.getSize(line).height, lessThanOrEqualTo(2 * 1.6 * 14));
    final card = t.getRect(find.byKey(const ValueKey('family_level_row')));
    expect(t.getRect(line).left, greaterThanOrEqualTo(card.left));
    expect(t.getRect(line).right, lessThanOrEqualTo(card.right));
    expect(t.getRect(line).right, lessThanOrEqualTo(375));
  });

  testWidgets('rtl with Latin names: each name is bidi-isolated and the punctuation stays where it was written', (t) async {
    await open(t, _level(name: 'Gold', next: 'Platinum'), rtl: true);
    expect(t.widget<Text>(line).data, 'Current level: \u2068Gold\u2069. Next: \u2068Platinum\u2069');
  });

  testWidgets('a level in progress: the points, the share, the sentence with the real names', (t) async {
    await open(t, _level());
    expect(t.widget<Text>(find.byKey(const ValueKey('family_level_counter'))).data, '1800 / 5000');
    expect(t.widget<AppProgress>(find.byType(AppProgress)).value, 0.2);
    expect(find.textContaining('Current level: \u2068L2\u2069. Next: \u2068L3\u2069'), findsOneWidget);
  });

  testWidgets('the top level: "Top level", the points without a slash, a full bar', (t) async {
    await open(t, _level(name: 'L9', next: null, exp: 90000, nextExp: 0, per: 0, last: true));
    expect(find.text('Top level'), findsOneWidget);
    expect(find.textContaining('Next'), findsNothing);
    expect(t.widget<Text>(find.byKey(const ValueKey('family_level_counter'))).data, '90000');
    expect(t.widget<AppProgress>(find.byType(AppProgress)).value, 1.0);
    expect(find.textContaining(' / '), findsNothing);
  });

  testWidgets('the bar is one text for a screen reader: the counter, nothing from the bar itself', (t) async {
    final handle = t.ensureSemantics();
    await open(t, _level());
    final label = t.getSemantics(find.byKey(const ValueKey('family_level_bar'))).label;
    expect('1800 / 5000'.allMatches(label).length, 1);
    handle.dispose();
  });

  for (final dark in [false, true]) {
    testWidgets('status bar icons follow the bar colour: light on dark, dark on light (${dark ? 'dark' : 'light'})', (t) async {
      await open(t, _level(), dark: dark);
      final bar = t.widget<AppBar>(find.byType(AppBar));
      expect(bar.systemOverlayStyle!.statusBarIconBrightness, dark ? Brightness.light : Brightness.dark);
      // the bar and the band under the status bar are the same surface, so the one rule holds over the cover and pinned
      expect(bar.backgroundColor, AppRole.surface);
    });

    testWidgets('over the cover: back disc, title capsule and menu disc are 40dp on one axis, 48dp touch areas (${dark ? 'dark' : 'light'})', (t) async {
      await open(t, _level(), dark: dark);
      final back = find.byKey(const ValueKey('family_back_button'));
      final more = find.byKey(const ValueKey('family_more_button'));
      final capsule = find.byKey(const ValueKey('family_title_capsule'));
      expect(t.getSize(capsule).height, 40);
      expect(t.getSize(more), const Size(48, 48));
      expect(t.getSize(back).width, greaterThanOrEqualTo(48)); // the bar's leading slot is 56 wide
      expect(t.getSize(back).height, greaterThanOrEqualTo(48));
      final backDisc = find.descendant(of: back, matching: find.byType(InkWell));
      final moreDisc = find.descendant(of: more, matching: find.byType(DecoratedBox)).first;
      expect(t.getSize(backDisc), const Size(40, 40));
      expect(t.getSize(moreDisc), const Size(40, 40));
      final y = t.getCenter(back).dy;
      expect(t.getCenter(more).dy, y);
      expect(t.getCenter(capsule).dy, y);
      expect(t.getCenter(backDisc).dy, y);
      expect(t.getCenter(moreDisc).dy, y);
    });

    testWidgets('pinned: the bar has the 1px border edge; over the cover it has none (${dark ? 'dark' : 'light'})', (t) async {
      await open(t, _level(), dark: dark);
      expect(t.widget<SliverAppBar>(find.byType(SliverAppBar)).shape, isNull);
      await t.drag(find.byType(ListView).first, const Offset(0, -900));
      await t.pump();
      await t.pump(const Duration(seconds: 1));
      final shape = t.widget<SliverAppBar>(find.byType(SliverAppBar)).shape! as Border;
      expect(shape.bottom.width, 1);
      expect(shape.bottom.color, AppRole.border);
      expect(shape.top, BorderSide.none);
    });
  }
}
