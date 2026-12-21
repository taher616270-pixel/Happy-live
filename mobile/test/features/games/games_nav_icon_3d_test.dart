// The games tab draws the one games icon (`games_utd.menu.icon`) in full colour, so the panel's positional nav list
// never replaces it.

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/ui/app_feature_icon.dart';
import 'package:general/src/core/widgets/nav_bar_icon.dart';
import 'package:general/src/features/games/games_assets.dart';
import 'package:general/src/features/games/presentation/home_actions/games_home_action.dart';
import 'package:general/src/features/games/presentation/nav/games_nav_tab.dart';

void main() {
  Future<void> pumpTab(WidgetTester t, {required bool active}) => t.pumpWidget(
        ScreenUtilInit(
          designSize: const Size(375, 812),
          builder: (_, __) => MaterialApp(home: Builder(builder: (c) => gamesNavTab.iconBuilder(c, active: active))),
        ),
      );

  testWidgets('the games tab is the games icon read from the one key, untinted, no nav slot', (t) async {
    await pumpTab(t, active: false);
    expect(find.byType(NavBarIcon), findsNothing);
    expect(find.byType(GamesIcon), findsOneWidget);
    final icon = t.widget<AppFeatureIcon>(find.byType(AppFeatureIcon));
    expect(icon.iconKey, 'games_utd.menu.icon');
    expect(icon.fallbackAsset, GamesAssets.tab);
    expect(icon.tint, isFalse);
    expect(t.widget<Opacity>(find.byType(Opacity)).opacity, lessThan(1));
    await pumpTab(t, active: true);
    expect(t.widget<Opacity>(find.byType(Opacity)).opacity, 1);
  });

  testWidgets('the tab icon is drawn at the size the bar gives it', (t) async {
    await t.pumpWidget(
      ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => MaterialApp(
          home: NavBarIconStyle(
            size: 31,
            child: Builder(builder: (c) => gamesNavTab.iconBuilder(c, active: true)),
          ),
        ),
      ),
    );
    expect(t.widget<GamesIcon>(find.byType(GamesIcon)).size, 31);
    expect(t.widget<AppFeatureIcon>(find.byType(AppFeatureIcon)).size, 31);
  });
}
