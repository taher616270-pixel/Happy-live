import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart' show RequestState, MyDataModel;
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/games/games_access.dart';
import 'package:general/src/features/games/games_config.dart';
import 'package:general/src/features/games/games_module.dart';
import 'package:general/src/features/games/games_routes.dart';
import 'package:general/src/features/games/games_strings.dart';
import 'package:general/src/features/games/presentation/menu/games_menu_entry.dart';
import 'package:general/src/features/layout/presentation/menu/menu_grid_card.dart';
import 'package:get_it/get_it.dart';
import 'package:hive/hive.dart';


class _A implements FetchMyDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _B implements FetchUserDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _Bloc extends FetchUserDataBloc {
  _Bloc() : super(_A(), _B()) {
    // ignore: invalid_use_of_visible_for_testing_member
    emit(state.copyWith(reqState: RequestState.loaded, userEntity: const MyDataModel()));
  }
}

Future<void> _pump(WidgetTester tester) async {
  GetIt.instance.registerSingleton<FetchUserDataBloc>(_Bloc());
  final prev = FlutterError.onError;
  FlutterError.onError = (d) {
    if (d.exceptionAsString().contains('overflowed')) return;
    prev?.call(d);
  };
  addTearDown(() => FlutterError.onError = prev);
  await tester.pumpWidget(ScreenUtilInit(
    designSize: const Size(375, 812),
    builder: (_, __) => const MaterialApp(
      home: Scaffold(body: SingleChildScrollView(child: MenuGridCard())),
    ),
  ));
  await tester.pump();
}

/// The games row of the Me menu comes from the games module: no module, no row; the panel switch off, or a user who
/// may not play, no row; a tap opens the games page.
void main() {
  setUpAll(() {
    Hive.init(Directory.systemTemp.createTempSync('games_menu_hive').path);
  });

  setUp(() {
    gamesSwitch.value = true;
    GamesAccess.panelSwitchOn = () => gamesSwitch.value;
    GamesAccess.liveFlag = () => true;
  });

  tearDown(() async {
    profileMenuEntries.clear();
    navTabs.clear();
    homeActions.clear();
    AppFeatures.reset();
    GamesAccess.liveFlag = null;
    await GetIt.instance.reset();
  });

  test('registering GamesModule puts the games row in the profile menu', () {
    expect(profileMenuEntries.visible(), isEmpty);
    GamesModule().registerDependencies(GetIt.asNewInstance());
    final e = profileMenuEntries.visible().singleWhere((e) => e.id == gamesMenuEntryId);
    expect(e.titleKey, GamesStrings.games);
    expect(e.placement, ProfileMenuPlacement.menu);
    expect(e.feature, 'games');
    expect(e.order, lessThan(900), reason: 'the support and settings rows stay last');
  });

  test('closing the games feature hides the row', () {
    GamesModule().registerDependencies(GetIt.asNewInstance());
    AppFeatures.applyFromJson({'games': {'enabled': false}});
    expect(profileMenuEntries.visible().where((e) => e.id == gamesMenuEntryId), isEmpty);
  });

  testWidgets('with the games installed the menu draws a Games tile', (tester) async {
    GamesModule().registerDependencies(GetIt.asNewInstance());
    await _pump(tester);
    expect(find.text(GamesStrings.games), findsOneWidget);
  });

  testWidgets('without the games installed the menu draws no Games tile', (tester) async {
    await _pump(tester);
    expect(find.text(GamesStrings.games), findsNothing);
  });

  testWidgets('a user who may not play, or the panel switch off, gets no tile', (tester) async {
    GamesModule().registerDependencies(GetIt.asNewInstance());
    GamesAccess.liveFlag = () => false;
    await _pump(tester);
    expect(find.text(GamesStrings.games), findsNothing);
    GamesAccess.liveFlag = () => true;
    gamesSwitch.value = false;
    await tester.pumpWidget(const SizedBox());
    await GetIt.instance.reset();
    await _pump(tester);
    expect(find.text(GamesStrings.games), findsNothing);
  });

  testWidgets('the row opens the games page route', (tester) async {
    final pushed = <String?>[];
    await tester.pumpWidget(MaterialApp(
      onGenerateRoute: (s) {
        pushed.add(s.name);
        return MaterialPageRoute(settings: s, builder: (_) => const SizedBox.shrink());
      },
      home: Builder(
        builder: (context) => TextButton(onPressed: () => gamesMenuEntry.onTap(context), child: const Text('go')),
      ),
    ));
    pushed.clear();
    await tester.tap(find.text('go'));
    await tester.pump();
    expect(pushed, [GamesRoutes.gamesPage]);
  });
}
