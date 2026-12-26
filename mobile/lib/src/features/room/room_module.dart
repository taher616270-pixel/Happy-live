import 'package:general/src/features/room/interactions/room_interactions_register.dart';
import 'package:general/src/features/room/room_games_button.dart';
import 'package:general/src/features/room/room_open_games_from_web.dart';
import 'package:general/src/components/web_view/web_view_bridge.dart';
import 'package:general/src/core/base/app_window.dart';
import 'package:general/src/features/room/engine/room_identity_attributes.dart';
import 'package:general/src/features/room/room_rank.dart';
import 'package:general/src/features/room/room_open_push_route.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/features/room/home_looks/header_looks.dart';
import 'package:general/src/features/room/home_looks/home_looks.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/me/rooms_me_look.dart';
import 'package:general/src/features/room/room_card_looks.dart';
import 'package:general/src/features/room/room_controls_looks.dart';
import 'package:general/src/features/room/home_looks/shared/theme_image_layer.dart' show registerRoomHeaderImageLooks;
import 'package:general/src/features/room/room_stage_looks.dart';
import 'package:general/src/features/room/room_layout_looks.dart';
import 'package:general/src/features/room/room_visitors_looks.dart';
import 'package:general/src/features/room/presentation/home/room_home_nav_tab.dart';
import 'package:general/src/features/room/pip_service.dart';
import 'package:general/src/components/list_layout/list_layout.dart';
import 'package:general/src/components/utd_stream/room_hive.dart';
import 'package:general/src/features/room/presentation/room_shell_layer.dart';
import 'package:general/src/core/base/app_shell.dart';
import 'package:general/src/features/room/room_routes.dart';
import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/features/room/games_stamp.dart';
import 'package:general/src/features/room/room_prefix_link_handler.dart';
import 'package:general/src/features/room/room_panel.dart';
import 'package:general/src/features/room/presentation/home_rooms/rooms_home_tabs.dart';
import 'package:general/src/components/utd_stream/stream_engine_errors.dart';
import 'package:general/src/features/room/room_stage_places.dart';
import 'package:general/src/features/room/presentation/gifts/room_gift_places.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/core/base/feature_lifecycle.dart';
import 'package:general/src/features/room/room_config.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/room_scene.dart';
import 'package:general/src/features/room/engine/room_user_profile.dart';
import 'package:general/src/features/room/presentation/room_user_profile_impl.dart';
import 'package:general/src/features/room/presentation/room_channel_impl.dart';
import 'package:general/src/features/room/presentation/room_app_root.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/features/room/presentation/room_look_previews.dart';
import 'package:general/src/features/room/presentation/room_realtime_events.dart';

import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/features/room/room_runtime.dart';
import 'package:general/src/core/base/remote_settings_listeners.dart';
import 'package:general/src/features/room/engine/stream_config.dart';
import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/room_seat_map.dart';
import 'package:general/src/components/utd_stream/user_avatars.dart';
import 'package:general/src/features/room/presentation/room_ports_impl.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/room/room_slots.dart';
import 'package:general/src/features/room/presentation/share/open_shared_room.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/user_cache_invalidation.dart';

import 'package:general/src/features/room/domain/use_case/create_room_use_case.dart';
import 'package:general/src/features/room/domain/use_case/get_all_room_types_uc.dart';
import 'package:general/src/features/room/room_deep_link_handler.dart';
import 'package:general/src/features/room/presentation/home_actions/start_live_home_action.dart';
import 'package:general/src/features/room/presentation/home_actions/my_rooms_home_hook.dart';
import 'package:general/src/features/room/engine/my_rooms_port.dart';
import 'package:general/src/features/room/presentation/owned_room_entry.dart';
import 'package:general/src/features/room/data/repository_imp/my_rooms_repository.dart';
import 'package:general/src/features/room/domain/use_case/fetch_my_room_data_uc.dart';
import 'package:general/src/features/room/presentation/my_rooms/bloc/fetch_my_room_data_bloc.dart';
import 'package:general/src/features/room/presentation/my_rooms/my_room_card.dart';
import 'package:general/src/features/room/data/repository_imp/room_repository_imp.dart';
import 'package:general/src/features/room/domain/use_case/block_comments_uc.dart';
import 'package:general/src/features/room/domain/use_case/check_admin_owner_uc.dart';
import 'package:general/src/features/room/domain/use_case/create_paid_room_us.dart';
import 'package:general/src/features/room/domain/use_case/delete_song.dart';
import 'package:general/src/features/room/domain/use_case/extra_profile_data_uc.dart';
import 'package:general/src/features/room/domain/use_case/fetch_games_images.dart';
import 'package:general/src/features/room/engine/use_case/fetch_users_data_uc.dart';
import 'package:general/src/features/room/domain/use_case/get_music_uc.dart';
import 'package:general/src/features/room/domain/use_case/get_my_music_uc.dart';
import 'package:general/src/features/room/engine/use_case/lock_comments_uc.dart';
import 'package:general/src/features/room/domain/use_case/upload_song_use_case.dart';
import 'package:general/src/features/room/presentation/component/games/paid_games/games_images_bloc.dart';
import 'package:general/src/features/room/presentation/component/profile/bloc/extra_data_profile_bloc.dart';
import 'package:general/src/features/room/presentation/create_room/view/create_room_page.dart';
import 'package:general/src/features/room/presentation/manager/check_admin_owner_manager/check_admin_owner_bloc.dart';
import 'package:general/src/features/room/presentation/manager/clear_mode_manager/clear_mode_bloc.dart';
import 'package:general/src/features/room/presentation/manager/host_timer_manager/host_timer_bloc.dart';
import 'package:general/src/features/room/presentation/manager/manager_get_config_key/get_config_keys_bloc.dart';
import 'package:general/src/features/room/presentation/manager/room_mode/room_mode_cubit.dart';
import 'package:general/src/features/room/presentation/room_comments/block_comments_bloc/block_comments_bloc.dart';
import 'package:general/src/features/room/presentation/room_handler/room_handler_screen.dart';
import 'package:general/src/features/room/presentation/room_runtime_impl.dart';
import 'package:general/src/features/room/presentation/share/bloc/share_room_bloc.dart';
import 'package:general/src/features/room/presentation/share/share_room_internal_screen.dart';
import 'package:general/src/features/room/engine/shared_wire_routes.dart';
import 'package:general/src/features/room/engine/room_wire_routes.dart';
import 'package:general/src/features/room/presentation/rtm_handler/room_wire_routes_impl.dart';
import 'package:general/src/features/room/engine/room_panels.dart';
import 'package:general/src/features/room/engine/room_message_boards.dart';
import 'package:general/src/features/room/presentation/component/messages/messages_button/audio_input_board.dart';
import 'package:general/src/features/room/engine/room_exit_ui.dart';
import 'package:general/src/features/room/presentation/component/room_header/exit_room/exit_side_panel_overlay.dart';
import 'package:general/src/features/room/room_user_row.dart';
import 'package:general/src/features/room/presentation/room_composer_ports_impl.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/room_boxes_tool.dart';

/// Audio rooms and the live (video) room built on top of them: gifts, lucky
/// box, PK, charisma, super bomb, music, YouTube, themes and room admin.
///
/// The live (video) room lives in `live/` inside this feature and registers
/// here rather than as a module of its own: it is a second presentation of the
/// same room, not an independent feature — it and the audio room import each
/// other (64 imports one way, 9 the other).
///
/// Also installs [RoomRuntime], the contract through which core's
/// `RoomStateManager` and root layout reach the room without importing it.
class RoomModule
    with FeatureLifecycleDefaults
    implements FeatureModule, DeepLinkProvider, HiveBoxOwner {
  @override
  List<DeepLinkHandler> get deepLinkHandlers => const [RoomPrefixLinkHandler(), RoomDeepLinkHandler()];

  @override
  List<String> get hiveBoxes => [RoomHive.roomsBox, RoomHive.usersBox];

  /// Another account's cached room users (their VIP badge, name colour, frame) must not outlive the sign-out.
  @override
  Future<void> onSessionEnd() => HiveManager().clearBox(RoomHive.usersBox);

  @override
  void registerDependencies(GetIt di) {
    registerRoomInteractions();
    registerRoomGamesButton();
    registerRoomBoxesTool();
    WebViewBridge.command(openGamesWebPrefix, openGamesFromWeb, closesPage: true);
    registerStreamEngineErrors();
    gamesStamp.announce('games_image_time', 'room');
    PipService.listen();
    AppWindow.floating.addListener(() =>
        AppWindow.floating.value ? RoomStateManager().onPiPEntered() : RoomStateManager().onPiPExited());
    RoomConfig.listen();
    ListLayout.listen();
    RoomPanel.listen();
    shareWithFriends.listen(owner: 'room');
    Places.register('room.audio', roomAudioEntry);
    // First, so core's room state manager and root layout can reach the room
    // even if a registration below were to fail.
    RemoteSettings.listen(StreamConfig.applyFromSettings);
    // The last server-given Agora project id, so the first room of a
    // returning session opens on the Agora layer instead of racing the
    // settings fetch onto the UTD engine.
    AgoraConfig.restoreCached();
    RoomRuntime.instance = const RoomRuntimeImpl();
    di.registerLazySingleton<RoomStateManager>(() => RoomStateManager());
    registerRoomStagePlaces();
    registerRoomGiftPlaces();
    roomSessionListeners.register(roomRankSession);
    // the identity rows in a room are drawn from the attributes its session already holds
    RoomIdentityAttributes.register(RoomData.instance.utdControllerNotifier);
    notificationRoutes.register(roomOpenPushRoute);
    registerRoomsHome(di);
    RoomSeatMaps.provide(const RoomSeatMapImpl());
    // The lucky gift aims its animation at a seat of whichever place is open.
    const seats = RoomSeatMapImpl();
    Places.register(
      'lucky.seats',
      PlaceEntry(
        id: 'room',
        feature: 'voice_rooms',
        data: {
          'active': () => RoomData.instance.utdController != null,
          'avatarKey': seats.avatarKey,
          'occupiedSeats': seats.occupiedSeats,
          'gridFor': seats.gridFor,
          'hostAvatarKey': () => seats.hostAvatarKey,
          'visitorsBarKey': () => seats.visitorsBarKey,
        },
      ),
    );
    shareRoomCoins();
    Places.register('gift.sent', roomGiftSentEntry);
    UserAvatarSources.provide(const RoomUserAvatars());
    AppShellLayer.builder = (child) => RoomShellLayer(child: child);
    homeActions.register(startLiveHomeAction);
    homeShownHooks.register(myRoomsHomeHook);
    homeRoomsHeaderCards.register(myRoomCardSlot);
    MyRoomsPort.provide(() => di<FetchMyRoomDataBloc>().state.rooms);
    MyRoomsPort.provideEntry(enterOwnedRoom);
    homeTabs.register(roomsHomeTab);
    navTabs.register(roomHomeNavTab);
    registerRoomsHomeLooks();
    registerRoomsMeLooks();
    registerRoomCardLooks();
    registerRoomsHeaderLooks();
    Places.register(roomsPageTabsPlace, roomsPageTabsEntry());
    registerRoomControlsLooks();
    registerRoomStageLooks();
    registerRoomHeaderImageLooks();
    registerRoomVisitorsLooks();
    registerRoomLayoutLooks();
    Places.register('chat.shared_item', roomSharedItemOpener);
    registerRoomLookPreviews();
    roomRealtimeEvents.forEach(realtimeEventHandlers.register);
    RoomChannels.provide(const RoomChannelImpl());
    RoomUserProfilePort.provide(const RoomUserProfilesImpl());
    appRootWrappers.register(roomMiniPopScope);
    Places.register('gift.lucky_sent', roomLuckySentListener);
    UserCacheInvalidation.listen(UsersCache().removeUser);
    registerSharedRoomWireRoutes();
    roomWireRouteTable.forEach(roomWireRoutes.register);
    RoomExitUi.provide(ExitSidePanelOverlay.show);
    RoomMessageBoards.provideAudio(({mention}) => AudioInRoomMessageInputBoard(mention: mention));
    RoomPanels.provideVisitors((context, scene) => VisitorsRoomScreen(
          roomData: scene.extras[roomPanelRoomExtra] as EnterRoomModel,
          visitorIds: (scene.extras[roomPanelVisitorIdsExtra] as List).cast<String>(),
        ));
    RoomPanels.provideRank((context, scene) => RankRoomPage(
          roomEntity: scene.extras[roomPanelRoomExtra] as EnterRoomModel,
        ));
    RoomUserRows.provide(roomUserRow);

    // Data source + repository (were in initCore's "ALL data sources / ALL
    // repositories" blocks; both are used only by this feature).
    di.registerLazySingleton<BaseRoomRemoteDataSource>(
      () => RoomRemoteDataSourceImp(di()),
    );
    di.registerLazySingleton<RoomBaseRepository>(() => RoomRepositoryImp(di()));

    // Use cases
    di.registerLazySingleton(() => MyRoomsRepository(di<DioFactory>()));
    di.registerLazySingleton(() => FetchMyRoomDataUc(di()));
    di.registerLazySingleton(
        () => FetchMyRoomDataBloc(fetchMyRoomDataUc: di()));
    di.registerLazySingleton(() => CreateRoomUC(di()));
    di.registerLazySingleton(() => GetAllRoomTypesUC(di()));
    di.registerLazySingleton(() => ExtraProfileDataUc(di()));
    di.registerLazySingleton(() => CheckAdminOwnerUc(di()));
    di.registerLazySingleton(() => FetchUsersDataUc(di<RoomBaseRepository>()));

    di.registerLazySingleton(() => RemovePassRoomUC(di<RoomBaseRepository>()));
    di.registerLazySingleton(() => ClearModeUC(di()));
    di.registerLazySingleton(() => EnterRoomUC(di<RoomBaseRepository>()));

    di.registerLazySingleton(() => LockCommentsUC(di<RoomBaseRepository>()));
    di.registerLazySingleton(() => UnLockCommentsUC(di<RoomBaseRepository>()));
    di.registerLazySingleton(() => GetTopRoomUC(di()));
    di.registerLazySingleton(() => UpdateRoomUC(di()));
    di.registerLazySingleton(() => BlockCommentsUC(di()));
    di.registerLazySingleton(() => GetConfigKeyUC(di()));
    di.registerLazySingleton(() => CreatePaidRoomUs(di()));
    di.registerLazySingleton(() => FetchGamesImagesUc(di()));
    di.registerLazySingleton(
        () => GetPreSignedUrlSongUseCase(roomBaseRepo: di()));
    di.registerLazySingleton(
        () => UploadFileSongToStorageUseCase(roomBaseRepo: di()));
    di.registerLazySingleton(
        () => NotifyBackendSongUseCase(roomBaseRepo: di()));
    di.registerLazySingleton(() => GetMusicUc(di()));
    di.registerLazySingleton(() => GetMyMusicUc(di()));
    di.registerLazySingleton(() => DeleteSongUC(di()));

    // Blocs
    di.registerLazySingleton(() => FetchExtraDataBloc(di()));
    di.registerLazySingleton(() => CheckAdminOwnerBloc(di()));
    di.registerLazySingleton(() => HostTimerBloc());
    di.registerLazySingleton<CreateRoomBloc>(
        () => CreateRoomBloc(di(), di(), di()));
    di.registerLazySingleton(() => RoomOverlayCubit());
    di.registerLazySingleton(() => RoomHandlerBloc(enterRoomUC: di()));
    di.registerFactory(() => GetConfigKeysBloc(getConfigKeyUc: di()));
    di.registerLazySingleton(() => RankingRoomBloc(di()));
    di.registerLazySingleton(() => OnRoomBloc(
          removePassRoomUC: di(),
          lockCommentsUC: di(),
          unLockCommentsUC: di(),
        ));
    di.registerLazySingleton(() => BlockCommentsBloc(di()));
    di.registerLazySingleton(() => ClearModeBloc(clearModeUC: di()));
    di.registerLazySingleton(() => UpdateRoomBloc(di()));
    di.registerLazySingleton(() => AdminRoomBloc(
          fetchAdmins: ({required ownerId, required roomId}) =>
              RoomRemoteDataSourceImp(di())
                  .adminsRoom(ownerId: ownerId, roomId: roomId),
        ));

    di.registerLazySingleton(() => GamesImagesBloc(di()));
    di.registerLazySingleton(() => ShareRoomBloc());
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      // ── Room ──
      case RoomRoutes.roomScreen:
        final roomPramiter = settings.arguments as RoomParameter;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => MultiBlocProvider(
            providers: [
              BlocProvider(create: (_) => di<GetConfigKeysBloc>()),
              BlocProvider(create: (_) => di<UpdateRoomBloc>()),
            ],
            child: RoomScreen(
              userModel: roomPramiter.myDataModel,
              isHost: roomPramiter.isHost,
              isLocked: roomPramiter.isLocked,
              roomId: roomPramiter.roomId,
              ownerId: roomPramiter.ownerId,
              isGame: roomPramiter.isGame,
              isExit: roomPramiter.isExit,
              fromDynamicLink: roomPramiter.fromDynamicLink,
              entryPayload: roomPramiter.entryPayload,
              imageColorEntity: roomPramiter.imageColorEntity,
              specialIdImage: roomPramiter.specialIdImage,
            ),
          ),
        );

      case RoomRoutes.roomHandlerScreen:
        final roomId = settings.arguments as String;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => RoomHandlerScreen(roomId: roomId),
        );

      case RoomRoutes.createRoomPage:
        // Optional bool arg selects live-creation mode; existing no-arg callers
        // (audio create) fall through to false.
        final isLiveCreate = settings.arguments as bool? ?? false;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => CreateRoomPage(isLive: isLiveCreate),
        );

      // Routes.startLive removed: go-live now opens GoLiveFlow's chooser dialog
      // — no standalone "start a show" page.
      case RoomRoutes.settingScreenRoom:
        final roomData = settings.arguments as EnterRoomModel;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => SettingScreen(roomData: roomData),
        );

      case RoomRoutes.shareRoomScreenInternal:
        final roomEntity = settings.arguments as EnterRoomModel;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => ShareRoomInternalScreen(roomEntity: roomEntity),
        );

      // ── Room Live (video) removed — routes intentionally unregistered.
      //    Any stray live navigation falls through to the default route. ──

      default:
        return null;
    }
  }
}

/// A confirmed lucky-gift send: the audio room keeps the sender's new coin
/// balance. The live room has its own listener for its own balance.
final PlaceEntry roomLuckySentListener = PlaceEntry(
  id: 'room_lucky_sent',
  feature: 'voice_rooms',
  data: {
    'onSent': (Map<String, Object?> o) {
      if (di<RoomStateManager>().isInVideoRoom) return;
      RoomData.instance.myCoins.value = '${o['userCoins'] ?? ''}';
    },
  },
);
