// The invitation feature (app-switch slug `invite_code`) is installed by one
// module. Closed: no menu row in any body that draws the profile menu, no
// route, no deep link. Open: the row shows up exactly as before, still hidden
// per user by `show_invite_code`.

import 'package:general/src/features/invitation/invitation_routes.dart';
import 'package:general/src/features/layout/presentation/menu/menu_grid_card.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/features/invitation/invitation_strings.dart';
import 'package:general/src/features/invitation/invitation_assets.dart';
import 'package:general/src/features/profile/me_looks/me_assets.dart';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:general/src/features/profile/me_looks/header_art/header_art_page.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/app_modules.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/widgets/image_widget.dart';
import 'package:general/src/core/index.dart'
    show RequestState, MyDataModel, ConstantsManager, navKey;
import 'package:general/src/features/invitation/invitation_deep_link_handler.dart';
import 'package:general/src/features/invitation/invitation_module.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/features/badges/domain/badges_use_cases.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/badges/bloc/get_user_badges_bloc.dart';
import 'package:general/src/features/profile/me_looks/chips/chips_menu_list.dart';
import 'package:get_it/get_it.dart';

class _A implements FetchMyDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _B implements FetchUserDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _D implements UserBadgeUc {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _Bloc extends FetchUserDataBloc {
  _Bloc({required bool showInvite}) : super(_A(), _B()) {
    // ignore: invalid_use_of_visible_for_testing_member
    emit(state.copyWith(
      reqState: RequestState.loaded,
      userEntity: MyDataModel(extras: UserExtras({'show_invite_code': showInvite})),
    ));
  }
}

void _install({required bool showInvite}) {
  GetIt.instance.registerSingleton<FetchUserDataBloc>(
      _Bloc(showInvite: showInvite));
  GetIt.instance.registerFactory<GetUserBadgesBloc>(
      () => GetUserBadgesBloc(userBadgeUc: _D()));
  for (final m in appModules) {
    if (m is InvitationModule) m.registerDependencies(GetIt.instance);
  }
  // the first standard row (the level row is a feature entry; a probe stands in)
  profileMenuEntries.register(ProfileMenuEntry(
    id: 'anchor_standard',
    order: 6,
    titleKey: 'anchor_standard',
    iconBuilder: (_) => const SizedBox.shrink(),
    onTap: (_) {},
  ));
}

Widget _app(Widget home, List<String> opened) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        navigatorKey: navKey,
        home: home,
        onGenerateRoute: (s) {
          opened.add(s.name ?? '');
          return MaterialPageRoute(
              settings: s, builder: (_) => const Text('ROUTE-OPENED'));
        },
      ),
    );

void _ignoreOverflow() {
  final prev = FlutterError.onError;
  FlutterError.onError = (d) {
    if (d.exceptionAsString().contains('overflowed')) return;
    prev?.call(d);
  };
  addTearDown(() => FlutterError.onError = prev);
}

void _closeSwitch() => AppFeatures.applyFromJson({
      inviteCodeFeature: {'enabled': false},
    });

DeepLink _link() {
  final payload = 'invitation_code_${base64Url.encode(utf8.encode(jsonEncode('abc')))}';
  return DeepLink(
    uri: Uri.parse('https://x.test/deeplink?data=$payload'),
    payload: payload,
    isRepeatOfLastProcessedUri: false,
  );
}

void main() {
  tearDown(() async {
    profileMenuEntries.clear();
    AppFeatures.reset();
    await GetIt.instance.reset();
  });

  group('the real module is listed and installs the row', () {
    test('appModules carries InvitationModule', () {
      expect(appModules.whereType<InvitationModule>(), hasLength(1));
    });

    test('registering it adds the profile-menu entry under the slug', () {
      _install(showInvite: true);
      final e = profileMenuEntries.all.singleWhere((e) => e.id == inviteCodeMenuEntryId);
      expect(e.feature, 'invite_code');
      expect(e.titleKey, InvitationStrings.invitation);
    });
  });

  group('switch open and show_invite_code true: shown as before', () {
    testWidgets('the grid card draws the tile and it opens inviteBonus',
        (tester) async {
      _install(showInvite: true);
      final opened = <String>[];
      await tester.pumpWidget(_app(
          const Scaffold(body: SingleChildScrollView(child: MenuGridCard())),
          opened));
      await tester.pump();

      expect(find.text(InvitationStrings.invitation), findsOneWidget);
      await tester.tap(find.text(InvitationStrings.invitation));
      await tester.pumpAndSettle();
      expect(opened, contains(InvitationRoutes.bonus));
    });

    testWidgets('the profile page grid (naqi) draws the row',
        (tester) async {
      _install(showInvite: true);
      _ignoreOverflow();
      tester.view.physicalSize = const Size(1200, 6000);
      tester.view.devicePixelRatio = 3;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(_app(const HeaderArtMePage(), <String>[]));
      await tester.pump();

      expect(find.text(InvitationStrings.invitation), findsOneWidget);
      expect(
        find.byWidgetPredicate(
            (w) => w is ImageWidget && w.image == MeAssets.icMeInvitation),
        findsOneWidget,
      );
    });

    testWidgets('the grid card draws the row before the standard tiles (where the level tile is)',
        (tester) async {
      _install(showInvite: true);
      await tester.pumpWidget(_app(
          const Scaffold(body: SingleChildScrollView(child: MenuGridCard())),
          <String>[]));
      await tester.pump();

      final invite = tester.getTopLeft(find.text(InvitationStrings.invitation)).dx;
      final anchor = tester.getTopLeft(find.text('anchor_standard')).dx;
      expect(invite, lessThan(anchor));
    });

    testWidgets('each skin draws the icon it always drew', (tester) async {
      String imageOf(ProfileMenuSkin skin, BuildContext c) =>
          (inviteCodeMenuEntry.iconIn(skin)(c) as ImageWidget).image;
      late BuildContext ctx;
      await tester.pumpWidget(Builder(builder: (c) {
        ctx = c;
        return const SizedBox();
      }));

      for (final skin in const [ProfileMenuSkin('header_art'), ProfileMenuSkin('classic'), ProfileMenuSkin('grid'), ProfileMenuSkin('chips')]) {
        expect(imageOf(skin, ctx), InvitationAssets.inviteCode);
      }
      expect(InvitationAssets.inviteCode, endsWith('invite_code.webp'));
    });

    testWidgets('the grid card draws the 3D invite_code icon', (tester) async {
      _install(showInvite: true);
      await tester.pumpWidget(_app(
          const Scaffold(body: SingleChildScrollView(child: MenuGridCard())),
          <String>[]));
      await tester.pump();

      expect(
        find.byWidgetPredicate(
            (w) => w is ImageWidget && w.image == InvitationAssets.inviteCode &&
                w.color == null &&
                w.width == w.height),
        findsOneWidget,
      );
    });

    test('the entry names the old place of the row in each skin', () {
      expect(inviteCodeMenuEntry.spotIn(ProfileMenuSkin('header_art')),
          ProfileMenuSpot.first);
      expect(inviteCodeMenuEntry.spotIn(ProfileMenuSkin('classic')),
          const ProfileMenuSpot.before('level'));
      expect(inviteCodeMenuEntry.spotIn(ProfileMenuSkin('grid')),
          const ProfileMenuSpot.after('charge_agency'));
    });

    test('both routes and the deep link are served', () {
      final m = InvitationModule();
      expect(m.generateRoute(const RouteSettings(name: InvitationRoutes.bonus)),
          isNotNull);
      expect(m.generateRoute(const RouteSettings(name: InvitationRoutes.user)),
          isNotNull);
      expect(const InvitationDeepLinkHandler().canHandle(_link()), isTrue);
      expect(InvitationDeepLinkHandler.codeOf(_link()), 'abc');
    });
  });

  group('switch closed: no entry, no route, no link', () {
    testWidgets('the grid card draws no invitation tile', (tester) async {
      _install(showInvite: true);
      _closeSwitch();
      await tester.pumpWidget(_app(
          const Scaffold(body: SingleChildScrollView(child: MenuGridCard())),
          <String>[]));
      await tester.pump();

      expect(find.text(InvitationStrings.invitation), findsNothing);
      expect(profileMenuEntries.visible().where((e) => e.id == inviteCodeMenuEntryId),
          isEmpty);
    });

    testWidgets('the profile page grid (naqi) draws no invitation row',
        (tester) async {
      _install(showInvite: true);
      _closeSwitch();
      _ignoreOverflow();
      tester.view.physicalSize = const Size(1200, 6000);
      tester.view.devicePixelRatio = 3;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(_app(const HeaderArtMePage(), <String>[]));
      await tester.pump();

      expect(find.text(InvitationStrings.invitation), findsNothing);
    });

    test('neither route is served and the link is not claimed', () {
      _closeSwitch();
      final m = InvitationModule();
      expect(m.generateRoute(const RouteSettings(name: InvitationRoutes.bonus)),
          isNull);
      expect(m.generateRoute(const RouteSettings(name: InvitationRoutes.user)),
          isNull);
      expect(const InvitationDeepLinkHandler().canHandle(_link()), isFalse);
    });
  });

  group('switch open but show_invite_code false: hidden for this user', () {
    testWidgets('the grid card draws no invitation tile', (tester) async {
      _install(showInvite: false);
      await tester.pumpWidget(_app(
          const Scaffold(body: SingleChildScrollView(child: MenuGridCard())),
          <String>[]));
      await tester.pump();

      expect(find.text(InvitationStrings.invitation), findsNothing);
    });
  });

  testWidgets('the profile page grid (naqi) hides the row per user',
      (tester) async {
    _install(showInvite: false);
    _ignoreOverflow();
    tester.view.physicalSize = const Size(1200, 6000);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(_app(const HeaderArtMePage(), <String>[]));
    await tester.pump();

    expect(find.text(InvitationStrings.invitation), findsNothing);
  });

  testWidgets('zujaji list leaves the invitation row to its quick tiles',
      (tester) async {
    _install(showInvite: true);
    _ignoreOverflow();
    await tester.pumpWidget(_app(
        const Scaffold(body: SingleChildScrollView(child: ChipsMenuList(data: MyDataModel()))),
        <String>[]));
    await tester.pump();

    expect(find.text(InvitationStrings.invitation), findsNothing);
  });
}
