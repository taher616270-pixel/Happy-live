// The family page's pinned bar (once the page scrolled past the cover) wears the header every page wears: the theme's gradient and ink, light and dark,
// and no colour of the family's own. Over the cover it stays the page surface. The delete page's header comes from the scaffold, the danger red is the picture and the yes button.
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/ui/theme_header.dart';
import 'package:general/src/core/index.dart' show AppRole, BackChevron;
import 'package:general/src/features/family/presentation/family_screen/view/components/delete_family.dart';
import 'package:general/src/features/family/presentation/family_screen/view/family_screen.dart';
import 'package:general/src/features/themes/themes_palettes.dart';

import 'family_walk_harness.dart';

/// Every theme the themes feature registers: read from its registry, so a new theme is checked without a change here.
List<String> _themes() {
  registerThemePalettes();
  final ids = [
    for (final e in lookRegistry.all)
      if (e.point == themesPalettePoint) e.look,
  ];
  lookRegistry.clear();
  return ids;
}

void _answers() {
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
}

Future<void> _open(WidgetTester t, String? theme, bool dark) async {
  if (theme != null) Look.apply({themesPalettePoint: theme});
  _answers();
  await pumpWalk(t, const FamilyScreen(familyId: '5'), dark: dark);
  await settle(t);
}

Future<void> _scrollPastCover(WidgetTester t) async {
  await t.drag(find.byType(ListView).first, const Offset(0, -500));
  await t.pump(const Duration(milliseconds: 400));
}

void main() {
  setUp(() {
    walkSetUp();
    lookRegistry.clear();
    registerThemePalettes();
    Look.reset();
  });
  tearDown(() {
    walkTearDown();
    Look.reset();
    lookRegistry.clear();
  });

  final themes = _themes();
  test('the themes are read from the registry', () => expect(themes, isNotEmpty));

  for (final id in themes) {
    for (final dark in [false, true]) {
      testWidgets('family page pinned bar under $id (${dark ? 'dark' : 'light'}) is the theme header gradient and ink', (t) async {
        await _open(t, id, dark);
        final colors = themeColors(dark ? Brightness.dark : Brightness.light)!;
        // over the cover: no header fill yet, the bar is the page surface
        expect(find.byKey(const ValueKey('page_header_fill')), findsNothing);
        expect(t.widget<AppBar>(find.byType(AppBar)).backgroundColor, AppRole.surface);
        await _scrollPastCover(t);
        final bar = t.widget<AppBar>(find.byType(AppBar));
        expect(bar.backgroundColor, Colors.transparent);
        final fill = t.widget<DecoratedBox>(find.byKey(const ValueKey('page_header_fill')));
        final gradient = (fill.decoration as BoxDecoration).gradient! as LinearGradient;
        final band = colors.headerBand;
        expect(gradient.colors.first, band != null && band.length > 1 ? band.first : colors.headerTop);
        expect(t.widget<BackChevron>(find.byType(BackChevron)).color, colors.onHeader);
        final title = t.widget<Text>(find.descendant(of: find.byKey(const ValueKey('family_title_capsule')), matching: find.byType(Text)));
        expect(title.style!.color, colors.onHeader);
      });
    }
  }

  for (final dark in [false, true]) {
    testWidgets('family page pinned bar with no named theme is the panel bar, never the family surface by choice (${dark ? 'dark' : 'light'})', (t) async {
      await _open(t, null, dark);
      await _scrollPastCover(t);
      expect(find.byKey(const ValueKey('page_header_fill')), findsNothing);
      final bar = t.widget<AppBar>(find.byType(AppBar));
      expect(bar.backgroundColor!.a, 1.0);
      expect(t.widget<BackChevron>(find.byType(BackChevron)).color, AppRole.onBar);
    });
  }

  for (final dark in [false, true]) {
    testWidgets('delete family page: the bar is the scaffold header (no page colour on it), danger stays on the picture and the yes button (${dark ? 'dark' : 'light'})', (t) async {
      Look.apply({themesPalettePoint: themes.first});
      await pumpWalk(t, const DeleteScreen(familyId: '5'), dark: dark);
      await settle(t);
      final colors = themeColors(dark ? Brightness.dark : Brightness.light)!;
      expect(t.widget<AppBar>(find.byType(AppBar)).foregroundColor, colors.onHeader);
      // the theme's ONE header is painted behind the page (ThemeHeader), the bar is see-through over it and has no fill of its own
      expect(find.byType(ThemeHeader), findsOneWidget);
      expect(find.byKey(const ValueKey('page_header_fill')), findsNothing);
      expect(find.byKey(const ValueKey('theme_header_gradient')), findsWidgets);
    });
  }

  test('the family screen source holds no surface colour on the pinned bar by itself', () {
    final src = File('lib/src/features/family/presentation/family_screen/view/family_screen.dart').readAsStringSync();
    expect(src, contains('PageHeaderPaint.of('));
    expect(src, isNot(contains('_statusIcons(AppRole.surface)')));
    final delete = File('lib/src/features/family/presentation/family_screen/view/components/delete_family.dart').readAsStringSync();
    expect(delete, isNot(contains('backgroundColor: AppRole.danger,\n          body')));
  });
}
