import 'package:general/src/core/base/app_window.dart';
import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/components/utd_stream/room_hive.dart' show RoomHive;
import 'package:general/src/components/utd_stream/stream_engine_errors.dart' show registerStreamEngineErrors;
import 'package:general/src/features/live/data/live_report_api.dart';
import 'package:general/src/features/live/live_route_place.dart';
import 'package:general/src/features/live/live_slice.dart' show liveCountriesEntry, liveCountriesPlace, liveSlicePlace, liveSliceEntry;
import 'package:general/src/features/live/live_routes.dart';
import 'package:general/src/features/live/live_config.dart';
import 'package:general/src/features/live/live_looks.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/base/feature_lifecycle.dart';
import 'package:general/src/components/utd_stream/broadcast_feed.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/remote_settings_listeners.dart';
import 'package:general/src/features/live/presentation/live_lucky_seats.dart';
import 'package:general/src/features/live/presentation/profile/bloc/extra_data_profile_bloc.dart';
import 'package:general/src/features/live/data/live_engine_repository_impl.dart';
import 'package:general/src/features/live/engine/admins/admin_live_bloc.dart';
import 'package:general/src/features/live/engine/live_engine_repository.dart';
import 'package:general/src/features/live/engine/live_handler/live_handler_bloc.dart';
import 'package:general/src/features/live/engine/live_user_profile.dart';
import 'package:general/src/features/live/engine/stream_config.dart';
import 'package:general/src/features/live/presentation/profile/live_user_profiles_impl.dart';
import 'package:general/src/features/live/engine/use_case/enter_live_uc.dart';
import 'package:general/src/features/live/engine/use_case/fetch_users_data_uc.dart';
import 'package:general/src/features/live/engine/live_message_boards.dart';
import 'package:general/src/features/live/presentation/component/messages/messages_button/live_input_board.dart';
import 'package:general/src/features/live/engine/shared_wire_routes.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/features/live/live_boxes_tool.dart';
import 'package:general/src/features/live/live_gift_places.dart';
import 'package:general/src/features/live/live_identity_attributes.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/components/utd_stream/live_session.dart' show LiveSessions;
import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:general/src/components/utd_stream/start_live_port.dart';
import 'package:general/src/core/base/slots.dart' show HomeTabEntry, homeActions, homeTabs;
import 'package:general/src/core/base/nav_bar_now.dart';
import 'package:general/src/core/base/nav_tab.dart' show navTabs;
import 'package:general/src/features/live/live_nav_tab.dart';
import 'package:general/src/features/live/live_start_home_action.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/data/live_room_api.dart';
import 'package:general/src/features/live/live_session_impl.dart';
import 'package:general/src/features/live/live_wire_handlers.dart';
import 'package:general/src/features/live/presentation/go_live_flow.dart';
import 'package:general/src/features/live/presentation/home/live_home_body.dart';
import 'package:general/src/features/live/presentation/home/live_stream_list.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/features/live/presentation/live_room_screen.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;

/// The attributes of the people in the running broadcast, from the kit's session of the screen (none while there is no session).
final LiveIdentityAttributes liveIdentityAttributes = LiveIdentityAttributes(StreamSessions(LiveRoomData.instance.liveControllerNotifier));

/// The screen's controller notifier seen as a session notifier: a session is built for each controller the screen holds, none while it holds none.
/// [read] is how the people of a controller are read (the kit's registry joined with the media session's own list).
class StreamSessions extends ValueNotifier<LiveIdentitySession?> {
  StreamSessions(this._controllers, {this.read = LiveRoomData.participantsOf}) : super(null) {
    _controllers.addListener(_follow);
    _follow();
  }
  final ValueListenable<live.UTDRoomController?> _controllers;
  final List<live.UTDParticipant> Function(live.UTDRoomController) read;

  void _follow() {
    final c = _controllers.value;
    value = c == null ? null : KitIdentitySession(c, read: read);
  }

  @override
  void dispose() {
    _controllers.removeListener(_follow);
    super.dispose();
  }
}

/// The Live tab of the home strip.
final liveHomeTab = HomeTabEntry(
  id: 'live',
  order: 30,
  feature: 'live',
  // the bar the shell DRAWS has a tab of its own for the broadcast ([liveNavTab], unless the look hides it): the home's strip does not carry it twice
  available: () => liveEnabled.value && !NavBarNow.shows(liveBarTabId),
  titleKey: LiveStrings.live,
  stickyTitleKey: LiveStrings.stream,
  tagKey: LiveStrings.new_,
  body: (context, args) => LiveHomeBody(args: args),
  onSelected: () => di<LiveStreamList>().refresh(),
  onEndReached: () => di<LiveStreamList>().loadMore(),
);

/// A gift that landed in the broadcast, a normal one (`gift.sent`) or a lucky one (`lucky_gift.counted`): the
/// stage's guests are counted per receiver. The gifts announce it on every client, the sender included.
final PlaceEntry liveGiftCountedEntry = PlaceEntry(
  id: 'live_guest_stage',
  feature: 'live',
  data: {
    'handle': (PlaceContext context) => LiveSessions.current.addGuestStageTouches(
          context.get<List<String>>('receiverIds') ?? const <String>[],
          context.get<int>('value') ?? 0,
        ),
  },
);

/// A confirmed lucky-gift send while broadcasting: the live room keeps its own
/// coin balance, counts the stage touches and writes the chat line.
final liveLuckySentListener = PlaceEntry(
  id: 'live_lucky_sent',
  feature: 'live',
  data: {
    'onSent': (Map<String, Object?> o) {
    if (!LiveSessions.current.isActive) return;
    LiveRoomData.instance.myCoins.value = '${o['userCoins'] ?? ''}';
    LiveRoomData.instance.addGuestStageTouches(
        (o['receiversId'] as List).cast<String>(), (o['giftPriceT'] as num).toInt());
    final commentMessage = '${o['commentMessage'] ?? ''}';
    if (commentMessage.isEmpty) return;
    final me = MyDataModel.getInstance();
    LiveRoomData.instance.chatController?.sendMessage(
      commentMessage,
      userData: {
        "img": me.profile?.image ?? "",
        "bu": me.extras.text('bubble') ?? "",
        "buId": me.extras.integer('bubble_id').toString(),
        "sender_level_img": UserTiers.of(me.extras).senderPlate ?? "",
        "receiver_level_img": UserTiers.of(me.extras).receiverPlate ?? "",
        "plate": UserLook.of(me.extras).emblem,
        "name_color": UserLook.of(me.extras).nameColor,
        "giftImage": o['giftImage'],
        "giftName": o['giftName'],
        'type': 'message',
      },
    );
    },
  },
);

/// The live room's own wiring. The places addons fill (the PK battle button of
/// `pk_live`, the camera tools and processor of `live_beauty`) are declared in api.dart.
class LiveModule with FeatureLifecycleDefaults implements FeatureModule, HiveBoxOwner {
  @override
  List<String> get hiveBoxes => [RoomHive.roomsBox, RoomHive.usersBox];

  /// Another account's cached room users (their VIP badge, name colour, frame) must not outlive the sign-out.
  @override
  Future<void> onSessionEnd() => HiveManager().clearBox(RoomHive.usersBox);

  @override
  void registerDependencies(GetIt di) {
    registerStreamEngineErrors();
    // The OS floating window opened or closed: the live kit's active controller (null outside a broadcast) is told.
    AppWindow.floating.addListener(() =>
        live.UTDRoomController.activeController?.pip.setInPip(AppWindow.floating.value));
    shareWithFriends.listen(owner: 'live');
    liveEnabled.listen(owner: 'live');
    if (!di.isRegistered<LiveRoomApi>()) {
      di.registerLazySingleton<LiveRoomApi>(() => LiveRoomApi(di()));
    }
    if (!di.isRegistered<LiveReportApi>()) {
      di.registerLazySingleton<LiveReportApi>(() => LiveReportApi(di()));
    }
    if (!di.isRegistered<LiveEngineRepository>()) {
      di.registerLazySingleton<LiveEngineRepositoryImpl>(
          () => LiveEngineRepositoryImpl(di()));
      di.registerLazySingleton<LiveEngineRepository>(
          () => di<LiveEngineRepositoryImpl>());
      di.registerLazySingleton(() => FetchUsersDataUc(di<LiveEngineRepository>()));
      di.registerLazySingleton(() => EnterLiveUC(di<LiveEngineRepository>()));
      di.registerLazySingleton(() => FetchExtraDataBloc(di<LiveEngineRepository>()));
      di.registerLazySingleton(() => LiveHandlerBloc(enterRoomUC: di()));
      di.registerLazySingleton(() => AdminLiveBloc(
            fetchAdmins: ({required ownerId, required roomId}) =>
                di<LiveEngineRepositoryImpl>()
                    .admins(ownerId: ownerId, roomId: roomId),
          ));
    }
    // the broadcast page's own list (it may list the voice rooms too) and, apart from it, the streams-only list the PK sheet and the exit panel read
    if (!di.isRegistered<LiveStreamList>()) {
      di.registerLazySingleton(() => LiveStreamList(di<LiveRoomApi>(), withVoiceRooms: true));
    }
    if (!di.isRegistered<LiveStreamList>(instanceName: liveFeedListName)) {
      di.registerLazySingleton(() => LiveStreamList(di<LiveRoomApi>()), instanceName: liveFeedListName);
    }
    BroadcastFeed.provide(() => di<LiveStreamList>(instanceName: liveFeedListName));
    RemoteSettings.listen(StreamConfig.applyFromSettings);
    Places.register('lucky.seats', liveLuckySeatsEntry);
    Places.register('live.route', liveRouteEntry);
    Places.register(liveSlicePlace, liveSliceEntry());
    navTabs.register(liveNavTab);
    Places.register(liveCountriesPlace, liveCountriesEntry());
    homeTabs.register(liveHomeTab);
    homeActions.register(liveStartHomeAction);
    identityAttributeProviders.register(liveIdentityAttributes);
    registerLiveBoxesToolIfShown();
    registerLiveLooks();
    Places.register('gift.lucky_sent', liveLuckySentListener);
    registerLiveGiftPlaces();
    Places.register('gift.sent', liveGiftCountedEntry);
    Places.register('lucky_gift.counted', liveGiftCountedEntry);
    liveBuiltInWireHandlers.forEach(liveWireHandlers.register);
    registerSharedLiveWireRoutes();
    LiveMessageBoards.provide(({mention}) => LiveInRoomMessageInputBoard(mention: mention));
    LiveSessions.provide(liveSession);
    LiveUserProfilePort.provide(const LiveUserProfilesImpl());
    StartLivePort.provide(GoLiveFlow.startFromHome);
    StartLivePort.provideChooser(GoLiveFlow.showChooser);
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    if (settings.name != LiveRoutes.liveRoomScreen) return null;
    final liveParam = (settings.arguments as Map).cast<String, Object?>();
    return MaterialPageRoute(
      settings: settings,
      builder: (_) => LiveRoomScreen(
        userModel: liveParam['myData'] as MyDataModel,
        roomId: liveParam['streamId'] as String,
        ownerId: liveParam['ownerId'] as String,
        isHost: liveParam['isHost'] as bool,
        isLocked: liveParam['isLocked'] as bool,
      ),
    );
  }
}
