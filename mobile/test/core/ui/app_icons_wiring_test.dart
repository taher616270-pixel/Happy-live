import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/app_settings/settings_fetcher.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/core/widgets/home_actions_row.dart';
import 'package:general/src/features/auth/data/model/config_model.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/app_config_dispatch.dart';
import 'package:general/src/features/layout/presentation/menu/menu_grid_card.dart';
import 'package:general/src/features/layout/presentation/menu/menu_rows_slot.dart';
import 'package:general/src/features/layout/view/base_nav_tabs.dart';

/// The base draws the feature icons through the panel's list: a home header glyph, a profile row, a grid tile and the base's own tab take the upload when the
/// panel has one for the key, and the bundled picture otherwise; a stale `icons` cache asks the settings again.
const _link = 'https://cdn.example.test/app-icons/x.webp?v=1';
const _bundled = ValueKey('bundled');

Finder get _upload => find.byWidgetPredicate((w) => w.key is ValueKey && (w.key! as ValueKey).value.toString().startsWith('up:'));

Widget _host(Widget child) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(home: Scaffold(body: Center(child: child))),
    );

class _A implements FetchMyDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _B implements FetchUserDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

void main() {
  setUpAll(() => Hive.init(Directory.systemTemp.createTempSync('app_icons_wiring').path));

  setUp(() {
    RemoteIcons.reset();
    RemoteIcons.keepOnDevice = false;
    AppFeatureIcon.uploadBuilder = (url, size, fit, onLoaded) => SizedBox(key: ValueKey('up:$url'), width: 10, height: 10);
  });
  tearDown(() {
    RemoteIcons.reset();
    AppFeatureIcon.uploadBuilder = null;
    AppFeatures.reset();
    homeActions.clear();
    profileMenuEntries.clear();
  });

  HomeAction action(String? iconKey) => HomeAction(
        id: 'x',
        order: 1,
        iconKey: iconKey,
        builder: (context) => HomeActionStyle.of(context).glyph('x', (c, s) => SizedBox(key: _bundled, width: s, height: s)),
      );

  group('home header glyph', () {
    testWidgets('shows the upload over the bundled glyph when the panel has the key', (t) async {
      homeActions.register(action('x.header.x'));
      RemoteIcons.apply({'app_icons': {'x.header.x': _link}});
      await t.pumpWidget(_host(const HomeActionsRow()));
      expect(_upload, findsOneWidget);
      expect(find.byKey(_bundled), findsOneWidget, reason: 'the glyph stays under the upload: no blink');
    });

    testWidgets('draws the bundled glyph alone when the panel has no upload for the key', (t) async {
      homeActions.register(action('x.header.x'));
      await t.pumpWidget(_host(const HomeActionsRow()));
      expect(_upload, findsNothing);
      expect(find.byKey(_bundled), findsOneWidget);
    });

    testWidgets('an action with no iconKey never takes an upload', (t) async {
      homeActions.register(action(null));
      RemoteIcons.apply({'app_icons': {'x.header.x': _link}});
      await t.pumpWidget(_host(const HomeActionsRow()));
      expect(_upload, findsNothing);
      expect(find.byKey(_bundled), findsOneWidget);
    });

    testWidgets('a panel upload arriving later repaints the open header', (t) async {
      homeActions.register(action('x.header.x'));
      await t.pumpWidget(_host(const HomeActionsRow()));
      expect(_upload, findsNothing);
      RemoteIcons.apply({'app_icons': {'x.header.x': _link}});
      await t.pump();
      expect(_upload, findsOneWidget);
    });
  });

  ProfileMenuEntry entry(String? iconKey, {ProfileMenuShape shape = ProfileMenuShape.list}) => ProfileMenuEntry(
        id: 'row',
        order: 1,
        titleKey: 'Row',
        iconBuilder: (_) => const SizedBox(key: _bundled, width: 10, height: 10),
        onTap: (_) {},
        iconKey: iconKey,
        shape: shape,
      );

  group('profile menu', () {
    testWidgets('a list row shows the upload over its bundled icon', (t) async {
      profileMenuEntries.register(entry('x.menu.icon'));
      RemoteIcons.apply({'app_icons': {'x.menu.icon': _link}});
      await t.pumpWidget(_host(const MenuRowsSlot()));
      expect(_upload, findsOneWidget);
      expect(find.byKey(_bundled), findsOneWidget);
    });

    testWidgets('a list row with no upload keeps the bundled icon only', (t) async {
      profileMenuEntries.register(entry('x.menu.icon'));
      await t.pumpWidget(_host(const MenuRowsSlot()));
      expect(_upload, findsNothing);
      expect(find.byKey(_bundled), findsOneWidget);
    });

    testWidgets('a row with no iconKey never takes an upload', (t) async {
      profileMenuEntries.register(entry(null));
      RemoteIcons.apply({'app_icons': {'x.menu.icon': _link}});
      await t.pumpWidget(_host(const MenuRowsSlot()));
      expect(_upload, findsNothing);
      expect(find.byKey(_bundled), findsOneWidget);
    });

    testWidgets('a grid tile takes the upload the same way', (t) async {
      GetIt.instance.registerSingleton<FetchUserDataBloc>(FetchUserDataBloc(_A(), _B()));
      addTearDown(GetIt.instance.reset);
      profileMenuEntries.register(entry('x.menu.icon', shape: ProfileMenuShape.grid));
      RemoteIcons.apply({'app_icons': {'x.menu.icon': _link}});
      await t.pumpWidget(_host(const MenuGridCard()));
      expect(_upload, findsOneWidget);
      expect(find.byKey(_bundled), findsOneWidget);
    });
  });

  testWidgets("the base's profile tab is the fifth slot of the bar's icon list", (t) async {
    await t.pumpWidget(_host(Builder(builder: (c) => profileNavTab.iconBuilder(c, active: false))));
    final icon = t.widget<NavBarIcon>(find.byType(NavBarIcon));
    expect(icon.iconKey, 'base.nav.slot_5');
    expect(icon.tabIndex, 4);
  });

  group('a stale icons cache', () {
    late Directory tmp;
    var asked = 0;

    setUp(() async {
      TestWidgetsFlutterBinding.ensureInitialized();
      tmp = await Directory.systemTemp.createTemp('app_icons_stale');
      Hive.init(tmp.path);
      await Hive.openBox(KeysManager.USER_BOX);
      asked = 0;
      SettingsFetcher.reset();
      Places.clearPlace('app.settings');
      Places.register(
        'app.settings',
        PlaceEntry(id: 't', data: {
          'call': (Map<String, Object?> args) async {
            asked++;
            return const <String, Object?>{};
          },
        }),
      );
      SettingsFetcher.firstDelay = const Duration(days: 1);
      SettingsFetcher.connectivity = () => const Stream<bool>.empty();
      try {
        await SecureTokenStore.savePrimaryToken('t');
      } catch (_) {}
    });
    tearDown(() async {
      SettingsFetcher.reset();
      Places.clearPlace('app.settings');
      try {
        await SecureTokenStore.clearPrimaryToken();
      } catch (_) {}
      await Hive.close();
      if (tmp.existsSync()) tmp.deleteSync(recursive: true);
    });

    test('icons marked stale asks the settings again', () async {
      await dispatchAppConfig(const ConfigModel(staleCaches: {'icons'}), modules: const []);
      expect(asked, 1);
    });

    test('other stale caches, or none, do not', () async {
      await dispatchAppConfig(const ConfigModel(staleCaches: {'colors'}), modules: const []);
      await dispatchAppConfig(const ConfigModel(), modules: const []);
      expect(asked, 0);
    });
  });
}
