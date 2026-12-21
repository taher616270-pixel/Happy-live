import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/games/games_assets.dart';
import 'package:general/src/features/games/presentation/home_actions/games_home_action.dart';
import 'package:general/src/features/games/presentation/menu/games_menu_entry.dart';

/// The games icon is ONE picture with ONE key (`games_utd.menu.icon`): every place that draws it reads that key in
/// full colour, and without an upload draws the bundled file.
const _link = 'https://cdn.example.test/app-icons/games-icon-ab12.webp?v=1';

Future<void> _pump(WidgetTester tester, Widget child) async {
  await tester.pumpWidget(
    ScreenUtilInit(
      designSize: const Size(390, 844),
      builder: (_, __) => MaterialApp(home: Scaffold(body: Center(child: child))),
    ),
  );
}

Finder get _upload => find.byKey(const ValueKey('app_feature_icon_upload'));

void main() {
  setUpAll(() => Hive.init(Directory.systemTemp.createTempSync('games_icon').path));
  setUp(() {
    RemoteIcons.reset();
    RemoteIcons.keepOnDevice = false;
    AppFeatureIcon.uploadBuilder = (url, size, fit, onLoaded) {
      WidgetsBinding.instance.addPostFrameCallback((_) => onLoaded());
      return SizedBox(key: ValueKey('up:$url'), width: size, height: size);
    };
  });
  tearDown(() {
    RemoteIcons.reset();
    AppFeatureIcon.uploadBuilder = null;
  });

  test('the home action and the menu row name the one key the server declares', () {
    expect(gamesIconKey, 'games_utd.menu.icon');
    expect(gamesHomeAction.iconKey, 'games_utd.menu.icon');
    expect(gamesMenuEntry.iconKey, 'games_utd.menu.icon');
  });

  testWidgets('without an upload it draws the bundled 3D picture, full colour, in no frame', (tester) async {
    await _pump(tester, const GamesIcon(size: 60));
    final icon = tester.widget<AppFeatureIcon>(find.byType(AppFeatureIcon));
    expect(icon.iconKey, 'games_utd.menu.icon');
    expect(icon.fallbackAsset, GamesAssets.tab);
    expect(icon.tint, isFalse);
    expect(_upload, findsNothing);
    expect(find.byType(CircleAvatar), findsNothing);
    expect(File(GamesAssets.tab).existsSync(), isTrue);
  });

  testWidgets('with an upload it draws the upload, not recoloured', (tester) async {
    RemoteIcons.apply({'app_icons': {'games_utd.menu.icon': _link}});
    await _pump(tester, const GamesIcon(size: 60));
    await tester.pump();
    await tester.pump();
    expect(_upload, findsOneWidget);
    expect(find.byKey(const ValueKey('up:$_link')), findsOneWidget);
    expect(find.descendant(of: _upload, matching: find.byType(ColorFiltered)), findsNothing);
  });

  testWidgets('the profile row draws the same icon', (tester) async {
    await _pump(tester, Builder(builder: gamesMenuEntry.iconBuilder));
    expect(tester.widget<AppFeatureIcon>(find.byType(AppFeatureIcon)).iconKey, 'games_utd.menu.icon');
  });
}
