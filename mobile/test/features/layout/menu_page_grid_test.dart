// The base menu page (the "me" tab of the app on its own, MenuPage) draws the grid card: a tile for every entry a feature registered in
// `profileMenuEntries`, above the list card with settings. No feature code is in the page; a feature that registers a row is a tile.
// The profile's own page has its own test (profile_menu_grid_test): this one is the page of the base alone.

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart' show RequestState, MyDataModel;
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/layout/presentation/menu/menu_grid_card.dart';
import 'package:general/src/features/layout/presentation/menu/menu_page.dart';
import 'package:general/src/features/layout/presentation/menu/third_card_body.dart';
import 'package:get_it/get_it.dart';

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
    answer('Sara');
  }

  /// The answer of the server about the user: a new name is a new answer, so the page rebuilds.
  void answer(String name) {
    // ignore: invalid_use_of_visible_for_testing_member
    emit(state.copyWith(
      reqState: RequestState.loaded,
      userEntity: MyDataModel.fromJson({'id': 3, 'name': name, 'uid': '1234567'}),
    ));
  }
}

ProfileMenuEntry _entry(
  String id, {
  int order = 10,
  ProfileMenuShape shape = ProfileMenuShape.grid,
  bool Function(BuildContext)? visible,
  Map<ProfileMenuSkin, ProfileMenuSpot> spots = const {},
  void Function(BuildContext)? onTap,
}) =>
    ProfileMenuEntry(
      id: id,
      order: order,
      titleKey: id,
      iconBuilder: (_) => const Icon(Icons.star),
      onTap: onTap ?? (_) {},
      shape: shape,
      visible: visible,
      spots: spots,
    );

void main() {
  tearDown(() async {
    profileMenuEntries.clear();
    await GetIt.instance.reset();
  });

  Future<_Bloc> pumpPage(WidgetTester tester) async {
    final bloc = _Bloc();
    GetIt.instance.registerSingleton<FetchUserDataBloc>(bloc);
    final prev = FlutterError.onError;
    FlutterError.onError = (d) {
      if (d.exceptionAsString().contains('overflowed')) return;
      prev?.call(d);
    };
    addTearDown(() => FlutterError.onError = prev);
    tester.view.physicalSize = const Size(400, 1400);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => const MaterialApp(home: MenuPage()),
    ));
    await tester.pump();
    return bloc;
  }

  Finder inGrid(Finder f) => find.descendant(of: find.byType(MenuGridCard), matching: f);
  Finder inList(Finder f) => find.descendant(of: find.byType(ThirdCardBody), matching: f);

  testWidgets('every entry a feature registered is a tile of the grid card, above the list card that carries settings', (tester) async {
    var opened = 0;
    profileMenuEntries
      ..register(_entry('brand_new_feature', onTap: (_) => opened++))
      ..register(_entry('another_new_one', order: 11));
    await pumpPage(tester);

    expect(find.byType(MenuPage), findsOneWidget);
    expect(find.byType(MenuGridCard), findsOneWidget);
    expect(inGrid(find.text('brand_new_feature')), findsOneWidget);
    expect(inGrid(find.text('another_new_one')), findsOneWidget);
    expect(inList(find.text('brand_new_feature')), findsNothing, reason: 'a tile is not a list row');
    expect(inList(find.text('Settings')), findsOneWidget);
    expect(tester.getBottomLeft(find.byType(MenuGridCard)).dy, lessThan(tester.getTopLeft(find.byType(ThirdCardBody)).dy));

    await tester.tap(find.text('brand_new_feature'));
    expect(opened, 1);
  });

  testWidgets('no entry: no grid card at all, and settings is still there', (tester) async {
    await pumpPage(tester);

    expect(find.byType(MenuGridCard), findsNothing);
    expect(inList(find.text('Settings')), findsOneWidget);
  });

  testWidgets('an entry that asks for the list is a row of the list card, and with only such entries there is no grid card', (tester) async {
    profileMenuEntries.register(_entry('support_like', shape: ProfileMenuShape.list));
    await pumpPage(tester);

    expect(find.byType(MenuGridCard), findsNothing);
    expect(inList(find.text('support_like')), findsOneWidget);
  });

  testWidgets('an entry this user may not see, or this look does not draw, makes no grid card', (tester) async {
    profileMenuEntries
      ..register(_entry('not_for_him', visible: (_) => false))
      ..register(_entry('gone', order: 11, spots: const {ProfileMenuSkin('classic'): ProfileMenuSpot.hidden}));
    await pumpPage(tester);

    expect(find.byType(MenuGridCard), findsNothing);
    expect(find.text('not_for_him'), findsNothing);
    expect(find.text('gone'), findsNothing);
  });

  testWidgets('the grid card shows up when the answer about the user makes an entry visible', (tester) async {
    var allowed = false;
    profileMenuEntries.register(_entry('for_some', visible: (_) => allowed));
    final bloc = await pumpPage(tester);
    expect(find.byType(MenuGridCard), findsNothing);

    allowed = true;
    bloc.answer('Lina');
    // The first pump hands the answer to the page (which asks for a frame), the second draws it.
    await tester.pump();
    await tester.pump();

    expect(inGrid(find.text('for_some')), findsOneWidget);
  });
}
