import 'package:general/src/features/mall/mall_routes.dart';
import 'package:general/src/features/mall/wear_changed.dart';
import 'package:general/src/features/mall/worn_look.dart';
import 'package:general/src/features/mall/bag_config.dart';
import 'package:general/src/features/mall/mall_strings.dart';
import 'package:general/src/features/mall/mall_assets.dart';
import 'dart:async';
import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/core/base/feature_lifecycle.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/push_kinds.dart';
import 'package:general/src/core/app.dart' show NavObserver;
import 'package:general/src/core/bloc/layout_bloc.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:general/src/features/mall/wear_grant_flag.dart';
import 'package:general/src/features/mall/wear_refresh_gate.dart';
import 'package:general/src/features/mall/active_shell_tab.dart';
import 'package:general/src/components/utd_stream/message_skin.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/mall/presentation/component/chat_bubble_box.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/widgets/image_widget.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/features/mall/mall.dart';
import 'package:general/src/features/mall/presentation/bag/bloc/bag_send_bloc/bag_send_bloc.dart';
import 'package:general/src/features/mall/domain/use_case/get_user_intro_use_case.dart';
import 'package:general/src/features/mall/domain/use_case/get_vip_frames_uc.dart';
import 'package:general/src/features/mall/domain/use_case/get_wabbles_uc.dart';
import 'package:general/src/features/mall/look_caches.dart';
import 'package:general/src/features/mall/look_catalogs.dart';
import 'package:general/src/features/mall/presentation/catalogs/get_vip_frames_bloc/get_vip_frames_bloc.dart';
import 'package:general/src/features/mall/presentation/catalogs/get_wabbles_bloc/get_wabbles_bloc.dart';
import 'package:general/src/features/mall/presentation/user_intro/bloc/get_user_intro_bloc.dart';
import 'package:general/src/features/mall/presentation/user_intro/user_intro_section.dart';
import 'package:general/src/features/mall/domain/mall_bag_use_case/send_from_mall_use_case.dart';
import 'package:general/src/features/mall/presentation/mall/bloc/mall_send_bloc/mall_send_bloc.dart';

/// Id of the store row in the profile menu.
const String mallMenuEntryId = 'mall';

/// Id of the bag row in the profile menu.
const String bagMenuEntryId = 'bag';

/// The bag's door in the profile menu. Only the mico look draws it as a tile (the other looks reach the bag from the store), so every other skin hides it.
final ProfileMenuEntry bagMenuEntry = ProfileMenuEntry(
  id: bagMenuEntryId,
  order: 2,
  feature: 'mall',
  titleKey: MallStrings.myBag,
  iconKey: 'mall.menu.bag',
  spots: const {
    ProfileMenuSkin('classic'): ProfileMenuSpot.hidden,
    ProfileMenuSkin('header_art'): ProfileMenuSpot.hidden,
    ProfileMenuSkin('grid'): ProfileMenuSpot.hidden,
    ProfileMenuSkin('chips'): ProfileMenuSpot.hidden,
    ProfileMenuSkin('nuo'): ProfileMenuSpot.hidden,
    ProfileMenuSkin('snapy'): ProfileMenuSpot.hidden,
  },
  iconBuilder: (_) => const Icon(Icons.inventory_2_outlined),
  onTap: (context) => Navigator.pushNamed(context, MallRoutes.bag),
);

/// The store row, drawn under the wallet on the classic profile card.
final ProfileMenuEntry mallMenuEntry = ProfileMenuEntry(
  id: mallMenuEntryId,
  order: 1,
  feature: 'mall',
  hasDot: true,
  titleKey: MallStrings.store,
  iconKey: 'mall.menu.icon',
  spots: const {ProfileMenuSkin('classic'): ProfileMenuSpot.after('wallet')},
  iconBuilder: (_) => ImageWidget(
    image: MallAssets.mallIcon,
    height: 28,
    width: 28,
    boxFit: BoxFit.contain,
  ),
  iconBuilders: {
    for (final skin in [ProfileMenuSkin('header_art'), ProfileMenuSkin('grid')])
      skin: (_) => ImageWidget(
            image: MallAssets.mallIcon,
            height: 40,
            width: 40,
            boxFit: BoxFit.contain,
          ),
  },
  onTap: (context) => Navigator.pushNamed(context, MallRoutes.screen),
);

/// The store, and the bag it sells into: what the user owns, wears and hands over.
class MallModule
    with FeatureLifecycleDefaults
    implements FeatureModule, AppConfigAware, PushKindOwner {
  @override
  void registerDependencies(GetIt di) {
    bagSpace.slug; // creates and registers the cache space
    listenStoreTypes();
    di.registerLazySingleton<BaseBagRemoteDataSource>(
      () => BagRemoteDataSourceImp(di<DioFactory>()),
    );
    di.registerLazySingleton<BaseBagRepository>(
      () => BagRepositoryImp(di<BaseBagRemoteDataSource>()),
    );

    di.registerLazySingleton(() => GetBackBagUseCase(repository: di()));
    di.registerLazySingleton(() => UnUseBagItemUseCase(repository: di()));
    di.registerLazySingleton(() => UseBagItemUseCase(repository: di()));
    di.registerLazySingleton(() => SendFromBagUseCase(repository: di()));

    di.registerLazySingleton(() => UseUnUseBloc(
          unUseBagItemUseCase: di(),
          useBagItemUseCase: di(),
        ));
    // dispose: MyBagBloc listens to the static WearChanged, so a bloc left behind
    // by di.reset() (account switch / logout) would keep reloading, and keep the
    // previous user's bag, for ever.
    di.registerLazySingleton(() => MyBagBloc(getBackPackUseCase: di()),
        dispose: (bloc) => bloc.close());
    di.registerLazySingleton(() => BagSendBloc(sendUseCase: di()));
    di.registerLazySingleton(() => GetUserIntroUseCase(baseRepositoryProfile: di()));
    di.registerFactory(() => GetUserIntroBloc(getUserIntroUseCase: di()));
    userProfileSections.register(userIntroProfileSection);

    // The catalogs the app downloads once and other screens look up by id.
    di.registerLazySingleton(() => GetVipFramesUc(di()));
    di.registerLazySingleton(() => GetWabblesUc(di()));
    di.registerLazySingleton(() => GetVipFramesBloc(di()));
    di.registerLazySingleton(() => GetWabblesBloc(di()));
    LookCatalogs.register();
    Places.register(wornFrameOverlayPlace, wornFrameEntry);
    Places.register(wornNameLookPlace, wornNameLookEntry);
    Places.register(bagWearChangedPlace, bagWearChangedEntry);
    Places.register(
      messageSkinPlace,
      PlaceEntry(id: 'art', feature: 'mall', data: {
        'wrap': (BuildContext context, String art, Widget child) =>
            ChatBubbleBox(url: art, child: child),
      }),
    );
    LookCatalogs.registerAppCheckParams();

    di.registerLazySingleton<BaseMallMyBagRemoteDataSource>(
      () => MallMyBagRemoteDataSourceImp(di<DioFactory>()),
    );
    di.registerLazySingleton<BaseMallMyBagRepository>(
      () => MallMyBagRepositoryImp(di<BaseMallMyBagRemoteDataSource>()),
    );

    // Use cases
    di.registerLazySingleton(
        () => GetMallDataUseCase(mallBagBaseRepository: di()));
    di.registerLazySingleton(
        () => BuyFromMallUseCase(mallBagBaseRepository: di()));
    di.registerLazySingleton(
        () => SendFromMallUseCase(mallBagBaseRepository: di()));

    // Blocs
    di.registerLazySingleton(() => MallBuyBloc(buyUseCase: di()));
    di.registerLazySingleton(() => MallSendBloc(sendUseCase: di()));
    di.registerLazySingleton(() => MallBloc(getMallDataUseCase: di()));
    profileMenuEntries.register(mallMenuEntry);
    profileMenuEntries.register(bagMenuEntry);
  }

  /// An admin grant arrives as a push of kind `grant`: the gate re-reads what the user wears (app#158); in the background isolate the
  /// kind leaves a flag the main isolate reads on resume (app#160).
  @override
  List<PushKind> get pushKinds => [
        PushKind(
          'grant',
          onReceived: (_) => WearRefreshGate.requestFromPush(),
          onBackground: (_) => WearGrantFlag.write(),
        ),
      ];

  static bool _wearLifecycleWired = false;
  static StreamSubscription<LayoutState>? _wearTabs;

  /// Coming back from the background onto Mine or the bag re-reads what the user wears (an admin grant lands on the server only). Resolved
  /// at call time, so it follows di.reset() on an account switch.
  void _wireWear() {
    WearRefreshGate.refreshUser = () => GetIt.instance<FetchUserDataBloc>()
        .add(const FetchMyDataEvent(isLoading: false));
    WearRefreshGate.wearSurfaceVisible = () =>
        NavObserver.currentRoute.value == MallRoutes.bag ||
        (NavObserver.currentRoute.value == Routes.layout &&
            ActiveShellTab.profileVisible);
    if (!_wearLifecycleWired) {
      _wearLifecycleWired = true;
      NavObserver.currentRoute.addListener(WearRefreshGate.onSurfaceMaybeEntered);
      AppLifecycleSignal.state.addListener(() {
        final state = AppLifecycleSignal.state.value;
        WearRefreshGate.onLifecycle(state);
        if (state == AppLifecycleState.resumed) unawaited(WearGrantFlag.consume());
      });
    }
    // The bloc is registered again after every container rebuild.
    _wearTabs?.cancel();
    _wearTabs = GetIt.instance<LayoutBloc>()
        .stream
        .listen((_) => WearRefreshGate.onSurfaceMaybeEntered());
  }

  @override
  Future<void> onAppStart() async {
    _wireWear();
    await LookCaches.open();
  }

  /// A pending grant hint belongs to the previous account.
  @override
  Future<void> onSessionStarted(String accountId) async {
    WearRefreshGate.resetSession();
    await WearGrantFlag.clear();
  }

  @override
  Future<void> onAppConfig(AppConfigSnapshot snapshot) async {
    final mall = GetIt.instance<MallBloc>();
    // Entrance intros = mall ware type 6.
    if (snapshot.refreshes('intro')) mall.add(const GetCarMallEvent());
    // Mall frames = ware type 4 (distinct from profile frames).
    if (snapshot.refreshes('mall_frames')) mall.add(const GetFramesMallEvent());
    if (snapshot.refreshes('wabble')) {
      GetIt.instance<GetWabblesBloc>().add(GetWabblesEvent());
    }
    if (snapshot.refreshes('profile_frames')) {
      GetIt.instance<GetVipFramesBloc>().add(GetVipFramesEvent());
    }
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case MallRoutes.screen:
        final index = (settings.arguments ?? 0) as int;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => MallPage(index: index),
        );
      case MallRoutes.bag:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const BagPage(),
        );
      default:
        return null;
    }
  }
}
