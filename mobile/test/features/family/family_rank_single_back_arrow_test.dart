// The family rank screen (ranking / families / my family) drew two back arrows: the page's own bar and a second kit bar in the body.
// The kit draws the one bar now.

import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart' show AppBarWidget, AppCountDot, AppRole, BackChevron, MyDataModel, UserImage;
import 'package:general/src/features/family/presentation/family_rank/view/components/top_user_item.dart';
import 'package:general/src/features/family/presentation/family_screen/view/family_screen.dart';
import 'package:general/src/features/family/presentation/create_family/view/create_family_intro.dart';
import 'package:general/src/features/family/presentation/family_rank/view/family_rank_page.dart';

import 'family_walk_harness.dart';

void main() {
  setUp(walkSetUp);
  tearDown(walkTearDown);

  for (final rtl in [false, true]) {
    testWidgets('rank screen shows one back arrow, one bar (${rtl ? 'rtl' : 'ltr'})', (t) async {
      await pumpWalk(t, const FamilyRankPage(), rtl: rtl);
      await settle(t);
      expect(find.byType(AppBar), findsOneWidget);
      expect(find.byType(AppBarWidget), findsOneWidget);
      expect(find.byType(BackChevron), findsOneWidget);
    });
  }

  for (final rtl in [false, true]) {
    testWidgets('podium: badges 1/2/3, rank 2 on the start side and higher than 3 (${rtl ? 'rtl' : 'ltr'})', (t) async {
      answers['POST /families/ranking'] = [
        for (var i = 1; i <= 3; i++)
          {'id': i, 'name': 'Fam$i', 'introduce': '', 'image': '', 'rank': i, 'score': 90000 ~/ i, 'is_me': false, 'gap_to_above': 0}
      ];
      await pumpWalk(t, const FamilyRankPage(), rtl: rtl);
      await settle(t);
      for (final n in [1, 2, 3]) {
        expect(find.byWidgetPredicate((w) => w is AppCountDot && w.count == n), findsOneWidget);
      }
      final first = t.getCenter(find.text('Fam1').last);
      final second = t.getCenter(find.text('Fam2').last);
      final third = t.getCenter(find.text('Fam3').last);
      expect(second.dy, lessThan(third.dy));
      expect(first.dy, lessThan(second.dy));
      expect(rtl ? second.dx > third.dx : second.dx < third.dx, isTrue);
    });
  }

  // `family_id` came as null (the API, a user with no family): null != 0 read as "has a family", so the header said "My family" and opened a
  // family page for the id "null" (an error with a join button).
  for (final entry in <String, Object?>{'null': null, 'zero': 0, 'absent': 'absent'}.entries) {
    testWidgets('no family (family_id ${entry.key}): the header says create a family and opens the intro', (t) async {
      MyDataModel.fromJson({
        'id': 3,
        'name': 'Sara',
        'uid': '1234567',
        'gender': 0,
        'bio': '',
        if (entry.value != 'absent') 'family_id': entry.value,
      });
      await pumpWalk(t, const FamilyRankPage());
      await settle(t);
      expect(find.text('Create Family'), findsWidgets);
      expect(find.text('My Family'), findsNothing);
      await t.tap(find.text('Create Family').first);
      await t.pump();
      await t.pump(const Duration(seconds: 1));
      expect(find.byType(CreateFamilyIntro), findsOneWidget);
    });
  }

  Map<String, Object?> fam(int i, {String? name}) => {'id': i, 'name': name ?? 'Fam$i', 'introduce': '', 'image': '', 'rank': i, 'score': 90000 ~/ i, 'is_me': false, 'gap_to_above': 0};

  testWidgets('podium: the frames of all places are painted first, the name plates of all places over them', (t) async {
    answers['POST /families/ranking'] = [for (var i = 1; i <= 3; i++) fam(i)];
    await pumpWalk(t, const FamilyRankPage());
    await settle(t);
    final layers = t.widgetList<TopUserItem>(find.byType(TopUserItem)).map((w) => w.layer).toList();
    expect(layers, [TopLayer.art, TopLayer.art, TopLayer.art, TopLayer.plate, TopLayer.plate, TopLayer.plate]);
  });

  testWidgets('podium: a place nobody holds has no avatar and no plate, and its frame and badge are faded to 40%', (t) async {
    answers['POST /families/ranking'] = [fam(1)];
    await pumpWalk(t, const FamilyRankPage());
    await settle(t);
    expect(find.byType(UserImage), findsOneWidget);
    expect(find.byKey(const ValueKey('family_podium_name')), findsOneWidget);
    final faded = t.widgetList<Opacity>(find.byType(Opacity)).where((o) => o.opacity == 0.4);
    expect(faded.length, 2);
  });

  testWidgets('podium: a faded place fades its frame only, the rank badge stays at full strength', (t) async {
    answers['POST /families/ranking'] = [fam(1)];
    await pumpWalk(t, const FamilyRankPage());
    await settle(t);
    final badges = find.byKey(const ValueKey('family_podium_badge'));
    expect(badges, findsNWidgets(3));
    final fadedAbove = find.ancestor(of: badges, matching: find.byWidgetPredicate((w) => w is Opacity && w.opacity < 1));
    expect(fadedAbove, findsNothing);
  });

  testWidgets('podium: the rank badge sits on the upper half of the ring, not over the frame text at its foot', (t) async {
    answers['POST /families/ranking'] = [for (var i = 1; i <= 3; i++) fam(i)];
    await pumpWalk(t, const FamilyRankPage());
    await settle(t);
    final ring = t.getCenter(find.byType(UserImage).first);
    final badge = t.getCenter(find.byKey(const ValueKey('family_podium_badge')).first);
    expect(badge.dy, lessThan(ring.dy));
  });

  testWidgets('podium: the name plate is at least 120dp wide', (t) async {
    answers['POST /families/ranking'] = [fam(1, name: 'QA Family Dina')];
    await pumpWalk(t, const FamilyRankPage());
    await settle(t);
    final box = find.ancestor(of: find.byKey(const ValueKey('family_podium_name')).first, matching: find.byType(SizedBox)).first;
    expect(t.getSize(box).width, greaterThanOrEqualTo(120));
  });

  testWidgets('below the podium with nobody else: a short empty state, not an empty white card', (t) async {
    answers['POST /families/ranking'] = [for (var i = 1; i <= 3; i++) fam(i)];
    await pumpWalk(t, const FamilyRankPage());
    await settle(t);
    final empty = find.byKey(const ValueKey('family_no_other_families'));
    expect(empty, findsOneWidget);
    expect(t.getSize(empty).height, lessThan(280));
    expect(find.text('No other families yet'), findsOneWidget);
  });

  for (final c in {'QA Family Dina': TextDirection.ltr, 'عائلة النور': TextDirection.rtl}.entries) {
    testWidgets('podium name "${c.key}" reads in its own direction, one line, ellipsis at the end', (t) async {
      answers['POST /families/ranking'] = [
        {'id': 1, 'name': c.key, 'introduce': '', 'image': '', 'rank': 1, 'score': 5, 'is_me': false, 'gap_to_above': 0}
      ];
      await pumpWalk(t, const FamilyRankPage(), rtl: true);
      await settle(t);
      final name = t.widget<Text>(find.byKey(const ValueKey('family_podium_name')));
      expect(name.textDirection, c.value);
      expect(name.maxLines, 1);
      expect(name.overflow, TextOverflow.ellipsis);
    });
  }

  void showAnswers() {
      answers['GET /families/show/5'] = {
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
        'level': {
          'level_exp': 1000,
          'level_name': 'L2',
          'level_img': '',
          'family_exp': 1800,
          'over_current_level_exp': 800,
          'next_exp': 5000,
          'next_img': '',
          'next_name': 'L3',
          'per': 0.2,
          'rem': 3200,
          'is_last_level': false,
        },
      };
  }

  for (final rtl in [false, true]) {
    testWidgets('family page: one back arrow and one bar (${rtl ? 'rtl' : 'ltr'})', (t) async {
      showAnswers();
      await pumpWalk(t, const FamilyScreen(familyId: '5'), rtl: rtl);
      await settle(t);
      expect(find.byType(BackChevron), findsOneWidget);
      expect(find.byType(AppBar), findsOneWidget); // the pinned sliver bar only; the scaffold's own is off once loaded
      Iterable<BoxDecoration> decos() => t.widgetList<DecoratedBox>(find.byType(DecoratedBox)).map((d) => d.decoration).whereType<BoxDecoration>();
      // the "Family" badge is the strong scrim (55%), the menu button the plain one (45%), both with the scrim edge
      expect(decos().where((d) => d.color == AppRole.coverScrimStrong && d.border != null), isNotEmpty);
      expect(decos().where((d) => d.color == AppRole.coverScrim && d.shape == BoxShape.circle && d.border != null), isNotEmpty);
      // opaque page: the transparent body background let the carousel behind the page show in the status bar
      final bg = t.widget<Scaffold>(find.byType(Scaffold).first).backgroundColor;
      expect(bg, AppRole.surface);
      expect(bg!.a, 1.0);
      // "view all": the word, 13sp, the accent ink, a 48dp target
      final viewAll = find.byKey(const ValueKey('family_view_all'));
      expect(viewAll, findsOneWidget);
      final text = t.widget<Text>(find.descendant(of: viewAll, matching: find.byType(Text)));
      expect(text.style!.fontSize, 13);
      expect(text.style!.color, AppRole.accentText);
      expect(t.getSize(find.ancestor(of: viewAll, matching: find.byType(ConstrainedBox)).first).height, greaterThanOrEqualTo(48));
    });
  }

  for (final dark in [false, true]) {
    testWidgets('podium: the name plate has the 1px scrim edge (${dark ? 'dark' : 'light'})', (t) async {
      answers['POST /families/ranking'] = [fam(1)];
      await pumpWalk(t, const FamilyRankPage(), dark: dark);
      await settle(t);
      final box = t.widget<DecoratedBox>(find.ancestor(of: find.byKey(const ValueKey('family_podium_name')), matching: find.byType(DecoratedBox)).first).decoration as BoxDecoration;
      expect(box.color, AppRole.fixedDarkSurface);
      expect(box.border!.top.color, AppRole.coverScrimBorder);
      expect(box.border!.top.width, 1);
    });
  }

  testWidgets('family page: the strip under the status bar is the opaque page surface, nothing below the page shows through', (t) async {
    t.view.padding = const FakeViewPadding(top: 240);
    t.view.viewPadding = const FakeViewPadding(top: 240);
    answers['GET /families/show/5'] = {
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
      'level': {'level_exp': 1000, 'level_name': 'L2', 'level_img': '', 'family_exp': 1800, 'over_current_level_exp': 800, 'next_exp': 5000, 'next_img': '', 'next_name': 'L3', 'per': 0.2, 'rem': 3200, 'is_last_level': false},
    };
    await pumpWalk(t, const FamilyScreen(familyId: '5'), underneath: const ColoredBox(color: Color(0xFFFF00FF)));
    await settle(t);
    final band = find.byKey(const ValueKey('family_status_band'));
    expect(band, findsOneWidget);
    expect(t.getSize(band).height, 80); // 240 physical px at 3x
    final pixels = await t.runAsync(() async {
      final view = t.binding.renderViews.first;
      final img = await (view.debugLayer! as OffsetLayer).toImage(view.paintBounds, pixelRatio: 1);
      final data = (await img.toByteData(format: ui.ImageByteFormat.rawRgba))!;
      return [for (final y in [0, 40, 120]) [for (var k = 0; k < 3; k++) data.getUint8((y * img.width + 50) * 4 + k)]];
    });
    final want = [(AppRole.surface.r * 255).round(), (AppRole.surface.g * 255).round(), (AppRole.surface.b * 255).round()];
    for (final px in pixels!) {
      expect(px, want);
    }
  });

  for (final dark in [false, true]) {
    testWidgets('family page: the back arrow over the cover is the kit cover disc with white ink (${dark ? 'dark' : 'light'})', (t) async {
      showAnswers();
      await pumpWalk(t, const FamilyScreen(familyId: '5'), dark: dark);
      await settle(t);
      final button = find.byKey(const ValueKey('family_back_button'));
      expect(button, findsOneWidget);
      final disc = t.widget<Material>(find.descendant(of: button, matching: find.byType(Material)).first);
      expect(disc.color, AppRole.coverScrim);
      expect((disc.shape! as RoundedRectangleBorder).side.color, AppRole.coverScrimBorder);
      expect(t.getSize(find.descendant(of: button, matching: find.byType(InkWell))).width, 40);
      final chevron = t.widget<BackChevron>(find.descendant(of: button, matching: find.byType(BackChevron)));
      expect(chevron.color, AppRole.onCover);
    });
  }
}
