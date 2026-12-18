// The base menu page: a plain default page with fixed places, and a feature that replaces the page
// (menu.page) must draw the same places, so a row put there shows in both cases.

import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/core/base/menu_places.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/profile_header_action.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart' show RequestState, MyDataModel;
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/layout/layout_module.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';
import 'package:general/src/features/layout/presentation/menu/menu_page.dart';
import 'package:general/src/features/layout/presentation/menu/menu_rows_slot.dart';
import 'package:general/src/features/layout/presentation/menu/notifications_bell.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/features/ui_theme/theme_screens.dart';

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
    emit(state.copyWith(
      reqState: RequestState.loaded,
      userEntity: MyDataModel.fromJson(const {'id': 3, 'name': 'Sara', 'uid': '1234567'}),
    ));
  }
}

PlaceEntry _text(String id, String text) => PlaceEntry(id: id, feature: 'fake', data: {
      'builder': ((BuildContext c, Map<String, Object?> a) => Text(text)) as PlaceWidgetBuilder,
    });

void _fillPlaces() {
  Places.register(menuHeaderPlace, _text('h', 'FAKE_HEADER'));
  profileMenuEntries.register(ProfileMenuEntry(
    id: 'fake_row',
    order: 1,
    feature: 'fake',
    titleKey: 'FAKE_ROW',
    iconBuilder: (_) => const SizedBox(),
    onTap: (_) {},
  ));
  profileHeaderActions.register(ProfileHeaderAction(
    id: 'fake_action',
    order: 1,
    feature: 'fake',
    builder: (_) => const Text('FAKE_ACTION'),
  ));
}

/// A replacing page: it draws the three places in its own layout and nothing of the base page.
PlaceEntry _replacingPage() => PlaceEntry(id: 'fake_page', feature: 'fake', data: {
      'builder': ((BuildContext c, Map<String, Object?> a) => const Scaffold(
            body: Column(children: [
              Text('REPLACING_PAGE'),
              MenuActionsSlot(),
              MenuHeaderSlot(),
              MenuRowsSlot(),
            ]),
          )) as PlaceWidgetBuilder,
    });

void main() {
  tearDown(() async {
    AppFeatures.applyFromJson(null);
    Places.clear();
    profileMenuEntries.clear();
    profileHeaderActions.clear();
    await GetIt.instance.reset();
  });

  Future<void> pump(WidgetTester tester, Widget page, {bool bell = true}) async {
    if (bell) profileHeaderActions.register(notificationsBellAction);
    GetIt.instance.registerSingleton<FetchUserDataBloc>(_Bloc());
    final prev = FlutterError.onError;
    FlutterError.onError = (d) {
      if (d.exceptionAsString().contains('overflowed')) return;
      prev?.call(d);
    };
    addTearDown(() => FlutterError.onError = prev);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(home: page),
    ));
    await tester.pump();
  }

  testWidgets('base only: the default page draws name, bell, settings, and nothing else (no ID, no edit)',
      (tester) async {
    await pump(tester, buildProfileScreen());
    expect(find.byType(MenuPage), findsOneWidget);
    expect(find.text('Sara'), findsOneWidget);
    expect(find.byKey(const ValueKey('me_notifications_bell')), findsOneWidget);
    expect(find.text('Settings'), findsOneWidget);
    expect(find.byKey(const ValueKey('me_id')), findsNothing);
    expect(find.textContaining('1234567'), findsNothing);
    expect(find.byKey(const ValueKey('me_edit_name')), findsNothing);
    expect(find.textContaining('FAKE'), findsNothing);
  });

  testWidgets('the default page draws what a feature put in the three places', (tester) async {
    _fillPlaces();
    await pump(tester, buildProfileScreen());
    expect(find.byType(MenuPage), findsOneWidget);
    expect(find.text('FAKE_HEADER'), findsOneWidget);
    expect(find.text('FAKE_ROW'), findsOneWidget);
    expect(find.text('FAKE_ACTION'), findsOneWidget);
  });

  testWidgets('a feature that fills menu.page replaces the base page, and the places still show', (tester) async {
    _fillPlaces();
    Places.register(menuPagePlace, _replacingPage());
    await pump(tester, buildProfileScreen());
    expect(find.byType(MenuPage), findsNothing);
    expect(find.text('REPLACING_PAGE'), findsOneWidget);
    expect(find.text('Settings'), findsNothing);
    expect(find.text('FAKE_HEADER'), findsOneWidget);
    expect(find.text('FAKE_ROW'), findsOneWidget);
    expect(find.text('FAKE_ACTION'), findsOneWidget);
  });

  testWidgets('when the server closes the feature that replaced the page, the default page is back',
      (tester) async {
    Places.register(menuPagePlace, _replacingPage());
    AppFeatures.applyFromJson({'fake': {'enabled': false}});
    await pump(tester, buildProfileScreen());
    expect(find.text('REPLACING_PAGE'), findsNothing);
    expect(find.byType(MenuPage), findsOneWidget);
    expect(find.text('Sara'), findsOneWidget);
  });

  testWidgets('the notifications bell is a header action: the default page shows it once', (tester) async {
    await pump(tester, buildProfileScreen());
    expect(find.byKey(const ValueKey('me_notifications_bell')), findsOneWidget);
  });

  testWidgets('a page that replaces the menu page and draws the actions shows the bell too', (tester) async {
    Places.register(menuPagePlace, _replacingPage());
    await pump(tester, buildProfileScreen());
    expect(find.byType(MenuPage), findsNothing);
    expect(find.byKey(const ValueKey('me_notifications_bell')), findsOneWidget);
    expect(find.text('Notifications'), findsNothing);
  });

  test('the layout module puts the bell in the header-action registry', () {
    addTearDown(SystemMessagesSources.clear);
    LayoutModule().registerDependencies(GetIt.instance);
    expect(profileHeaderActions.visible().map((a) => a.id), contains('notifications_bell'));
  });

  testWidgets('empty places draw nothing', (tester) async {
    await pump(tester, const Column(children: [MenuHeaderSlot(), MenuRowsSlot(), MenuActionsSlot()]), bell: false);
    expect(find.byType(Text), findsNothing);
  });

  testWidgets('the edit-name button shows when a feature fills user.edit, and asks it for the name sheet',
      (tester) async {
    Map<String, Object?>? asked;
    Places.register(
      userEditPlace,
      PlaceEntry(id: 'e', feature: 'fake', data: {
        'call': (Map<String, Object?> args) async {
          asked = args;
          return const <String, Object?>{'ok': true};
        },
      }),
    );
    await pump(tester, const MenuPage());
    await tester.tap(find.byKey(const ValueKey('me_edit_name')));
    await tester.pump();
    expect(asked?['op'], 'sheet');
    expect(asked?['content'], 'Sara');
    expect(asked?['isUsername'], true);
  });

  test('the base files of the menu page name no profile (place keys, ids, literals)', () {
    final literal = RegExp('[\'"][a-z_.]*profile[a-z_.]*[\'"]');
    String noImports(String t) => t.split(String.fromCharCode(10)).where((l) => !l.startsWith('import ')).join(' ');
    for (final f in [
      'lib/src/core/base/menu_places.dart',
      'lib/src/features/layout/presentation/menu/menu_page.dart',
    ]) {
      expect(literal.hasMatch(noImports(File(f).readAsStringSync())), isFalse, reason: f);
    }
    for (final key in [menuPagePlace, menuHeaderPlace]) {
      expect(key.contains('profile'), isFalse);
      expect(key.startsWith('menu.'), isTrue);
    }
  });
}
