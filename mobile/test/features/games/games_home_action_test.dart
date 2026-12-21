import 'dart:io';
import 'package:hive/hive.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/features/games/games_access.dart';
import 'package:general/src/features/games/games_config.dart';
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/widgets/home_actions_row.dart';
import 'package:general/src/features/games/games_module.dart';
import 'package:general/src/features/games/presentation/home_actions/games_home_action.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:get_it/get_it.dart';

class _Bloc extends FetchUserDataBloc {
  _Bloc() : super(_Fake1(), _Fake2());

  // ignore: invalid_use_of_visible_for_testing_member, invalid_use_of_protected_member
  void put(FetchUserDataState s) => emit(s);
}

class _Fake1 extends Fake implements FetchMyDataUseCase {}

class _Fake2 extends Fake implements FetchUserDataUseCase {}

/// The floating games button is the games' home action: it follows `game_available` live, draws the one games icon,
/// and is gone without the games.
void main() {
  setUpAll(() => Hive.init(Directory.systemTemp.createTempSync('feat_hive').path));

  GamesAccess.panelSwitchOn = () => gamesSwitch.value;
  late _Bloc bloc;

  setUp(() {
    bloc = _Bloc();
    GetIt.instance.registerSingleton<FetchUserDataBloc>(bloc);
    gamesSwitch.value = true;
    homeActions.register(gamesHomeAction);
  });

  tearDown(() async {
    homeActions.clear();
    AppFeatures.reset();
    await GetIt.instance.reset();
  });

  Widget screen(Widget app) => ScreenUtilInit(designSize: const Size(375, 812), builder: (_, __) => app);

  Widget host() => screen(const MaterialApp(
        home: Scaffold(
          floatingActionButton: HomeActionsRow(placement: HomeActionPlacement.floating),
        ),
      ));

  FetchUserDataState available(bool v) =>
      FetchUserDataState(userEntity: MyDataEntity(extras: UserExtras({'game_available': v})));

  testWidgets('hidden until the server says the user can play, then appears '
      'without a rebuild of the page', (tester) async {
    bloc.put(available(false));
    await tester.pumpWidget(host());
    expect(find.byType(GamesIcon), findsNothing);
    bloc.put(available(true));
    await tester.pump();
    expect(find.byType(GamesIcon), findsOneWidget);
    bloc.put(available(false));
    await tester.pump();
    await tester.pump();
    expect(bloc.state.userEntity?.extras.flag('game_available'), isFalse);
    expect(find.byType(GamesIcon), findsNothing);
  });

  testWidgets('the panel switch off hides it even for an allowed user',
      (tester) async {
    gamesSwitch.value = false;
    await tester.pumpWidget(host());
    bloc.put(available(true));
    await tester.pump();
    expect(find.byType(GamesIcon), findsNothing);
  });

  testWidgets('tapping opens the games page', (tester) async {
    RouteSettings? pushed;
    await tester.pumpWidget(screen(MaterialApp(
      onGenerateRoute: (s) {
        pushed = s;
        return MaterialPageRoute(builder: (_) => const SizedBox());
      },
      home: const Scaffold(
        floatingActionButton: HomeActionsRow(placement: HomeActionPlacement.floating),
      ),
    )));
    bloc.put(available(true));
    await tester.pump();
    await tester.tap(find.byType(GamesIcon));
    await tester.pump();
    expect(pushed?.name, '/gamesPage');
  });

  for (final size in [const Size(320, 568), const Size(375, 812), const Size(430, 932)]) {
    testWidgets('the touch target is at least 44 logical px on a ${size.width.toInt()}x${size.height.toInt()} screen', (tester) async {
      tester.view.physicalSize = size;
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      bloc.put(available(true));
      await tester.pumpWidget(host());
      await tester.pump();
      final target = find.ancestor(of: find.byType(GamesIcon), matching: find.byType(GestureDetector));
      expect(tester.getSize(target.first).shortestSide, greaterThanOrEqualTo(44));
    });
  }

  testWidgets('a tap on the transparent corner of the button opens the games page', (tester) async {
    RouteSettings? pushed;
    await tester.pumpWidget(screen(MaterialApp(
      onGenerateRoute: (s) {
        pushed = s;
        return MaterialPageRoute(builder: (_) => const SizedBox());
      },
      home: const Scaffold(
        floatingActionButton: HomeActionsRow(placement: HomeActionPlacement.floating),
      ),
    )));
    bloc.put(available(true));
    await tester.pump();
    final target = tester.widget<GestureDetector>(find.ancestor(of: find.byType(GamesIcon), matching: find.byType(GestureDetector)).first);
    expect(target.behavior, HitTestBehavior.opaque, reason: 'a picture with transparent corners must still take the tap');
    final rect = tester.getRect(find.byType(GamesIcon));
    await tester.tapAt(rect.topLeft + const Offset(1, 1));
    await tester.pump();
    expect(pushed?.name, '/gamesPage');
  });

  testWidgets('closing the games feature removes it', (tester) async {
    AppFeatures.applyFromJson({'games': {'enabled': false}});
    await tester.pumpWidget(host());
    bloc.put(available(true));
    await tester.pump();
    expect(find.byType(GamesIcon), findsNothing);
  });

  test('the games module registers it', () {
    homeActions.clear();
    GamesModule().registerDependencies(GetIt.asNewInstance());
    expect(homeActions.all.map((a) => a.id), contains(gamesActionId));
    expect(homeActions.all.single.placement, HomeActionPlacement.floating);
  });
}
