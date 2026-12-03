import 'package:general/src/components/partial_ban/partial_ban.dart';
import 'package:general/src/features/room/presentation/room_controller.dart' show RoomData;
import 'package:general/src/features/room/presentation/banners/banner_room_tap.dart';
import 'package:general/src/features/room/room_runtime.dart';
import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/features/room/data/model/room_model.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/presentation/room_card/card_live_widget.dart';
import 'package:general/src/features/room/home_looks/mico/mico_audio_page.dart';
import 'package:general/src/features/room/room_scene.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_routes.dart';
import 'package:general/src/features/room/presentation/banners/room_destination_dialog.dart';
import 'package:general/src/features/room/room_state_manager.dart';

/// What the rest of the app can ask of "the room the user is in", by key. Nothing outside the room imports the room's state
/// manager; it asks these places with plain values.
///
/// `room.stage` (read): `inRoom`, `inVideoRoom`, `inAudioRoom`, `minimized` (`bool Function()`), `currentRoomId`
/// (`int? Function()`), `isCurrent` (`bool Function(String roomId)`), `onPiPEntered`, `onPiPExited` (`void Function()`).
///
/// `room.enter` (call): `{context: BuildContext, room: RoomEntity, isLive: bool, isGame: bool?, game: GameDataEntity?,
/// passwordVerified: bool}` -> `{success: bool, error: String?}`.
/// `room.exit` (call): `{context: BuildContext, callback: VoidCallback?}` -> `{}`.
/// `room.reopen` (call): `{context: BuildContext}` -> `{}`.
const String roomFeatureSlug = 'voice_rooms';

RoomStateManager get _manager => RoomStateManager();

/// The room an enter call names: a room object, a map of its fields, or a row as the server sent it (`roomJson`).
RoomEntity _roomOf(Map<String, Object?> args) {
  final json = args['roomJson'];
  if (json is Map) return RoomModel.fromJson(Map<String, dynamic>.from(json));
  final room = args['room'];
  return room is RoomEntity ? room : RoomEntity.fromPlaceMap(room as Map<String, Object?>);
}

/// `room.listing` (view): `{row: Map (a room as the server sent it), index: int?, isFamily: bool, isSearch: bool}` -> the row's card.
final PlaceEntry roomListingEntry = PlaceEntry(
  id: 'listing',
  feature: roomFeatureSlug,
  data: {
    'builder': (BuildContext context, Map<String, Object?> args) => CardLiveWidget(
          roomEntity: RoomModel.fromJson(Map<String, dynamic>.from(args['row'] as Map)),
          index: args['index'] as int?,
          isFamily: args['isFamily'] == true,
          isRoomSearch: args['isSearch'] == true,
        ),
  },
);

/// `room.audio_page` (view): the page of the voice rooms as a list, the page a theme's Audio tab shows (the mico look's); no args. A theme reaches it only through this place, so the rooms can be taken away without the theme naming them.
const String roomAudioPagePlace = 'room.audio_page';

final PlaceEntry roomAudioPageEntry = PlaceEntry(
  id: 'audio_page',
  feature: roomFeatureSlug,
  data: {
    'builder': (BuildContext context, Map<String, Object?> args) => const MicoAudioPage(),
  },
);

final PlaceEntry roomStageEntry = PlaceEntry(
  id: 'stage',
  feature: roomFeatureSlug,
  data: {
    'inRoom': () => _manager.isInRoom,
    'inVideoRoom': () => _manager.isInVideoRoom,
    'inAudioRoom': () => _manager.isInAudioRoom,
    'minimized': () => _manager.currentState == RoomStateType.videoMinimized,
    'exiting': () => RoomData.instance.isExitingRoom,
    'currentRoomOwnerId': () => RoomData.instance.room.ownerId.toString(),
    'currentRoomId': () => _manager.currentRoomId,
    'isCurrent': (String roomId) => _manager.isCurrentRoom(roomId),
    'onPiPEntered': () => _manager.onPiPEntered(),
    'onPiPExited': () => _manager.onPiPExited(),
    'confirmDestination': (BuildContext context, String? name, bool isLive, VoidCallback onConfirm) =>
        showRoomDestinationDialog(context: context, destinationName: name, isLive: isLive, onConfirm: onConfirm),
    'onStageRoute': () => RoomRoutes.isStageRoute(NavObserver.currentRoute.value),
    'popToRoom': (BuildContext context) => context.popUntilRoute(RoomRoutes.roomScreen),
    'openCreate': (BuildContext context) => context.pushNamedRoute(RoomRoutes.createRoomPage),
  },
);

final PlaceEntry roomEnterEntry = PlaceEntry(
  id: 'enter',
  feature: roomFeatureSlug,
  data: {
    'call': (Map<String, Object?> args) async {
      final room = _roomOf(args);
      final result = await _manager.navigateToRoom(
        RoomEntryRequest(
          context: args['context'] as BuildContext,
          roomData: room,
          isLive: args['isLive'] == true || room.roomType == 'live',
          isGame: args['isGame'] as bool?,
          entryPayload: args['game'] as dynamic,
          isPasswordVerified: args['passwordVerified'] == true,
        ),
      );
      return <String, Object?>{'success': result.success, 'error': result.errorMessage};
    },
  },
);

final PlaceEntry roomExitEntry = PlaceEntry(
  id: 'exit',
  feature: roomFeatureSlug,
  data: {
    'call': (Map<String, Object?> args) async {
      await _manager.exitRoomBounded(args['context'] as BuildContext, callback: args['callback'] as VoidCallback?);
      return <String, Object?>{};
    },
  },
);

final PlaceEntry roomReopenEntry = PlaceEntry(
  id: 'reopen',
  feature: roomFeatureSlug,
  data: {
    'call': (Map<String, Object?> args) async {
      _manager.reopenCurrentRoom(args['context'] as BuildContext);
      return <String, Object?>{};
    },
  },
);

final PlaceEntry roomChannelEntry = PlaceEntry(
  id: 'channel',
  feature: roomFeatureSlug,
  data: {
    'available': () => RoomChannels.available,
    'sendChat': (String message, Map<String, dynamic>? userData) =>
        RoomChannels.current.sendChat(message, userData: userData),
    'showSystemLine': (String text) => RoomChannels.current.showSystemLine(text),
    'sendRoomData': (Map<String, dynamic> data) => RoomChannels.current.sendRoomData(data),
  },
);

/// `room.dispatch` (call): `{type: String, data: Map}` hands a room message to the feature that handles its type (the
/// `room.scene.message` place) -> `{handled: bool}`.
final PlaceEntry roomDispatchEntry = PlaceEntry(
  id: 'dispatch',
  feature: roomFeatureSlug,
  data: {
    'call': (Map<String, Object?> args) async => <String, Object?>{
          'handled': dispatchRoomMessage(
            RoomMessage(type: args['type'] as String, data: (args['data'] as Map?)?.cast<String, dynamic>() ?? const {}),
            null,
          ),
        },
  },
);

/// `search.results` (view): `{extras: Map (what the search answered besides the users)}` -> the rooms found, when the rooms tab is shown.
final PlaceEntry roomSearchResultsEntry = PlaceEntry(
  id: 'rooms',
  feature: roomFeatureSlug,
  data: {
    'builder': (BuildContext context, Map<String, Object?> args) {
      final found = (args['extras'] as Map?)?['rooms'];
      if (!homeTabShown('rooms') || found is! List) return const SizedBox.shrink();
      final rooms = found.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
      return Column(children: [
        for (var i = 0; i < rooms.length; i++)
          Padding(
            padding: const EdgeInsets.only(top: AppSpace.sm),
            child: MultiTapCard(
              onTap: () => Places.call('room.enter', {'context': context, 'isLive': false, 'roomJson': rooms[i]}),
              child: CardLiveWidget(roomEntity: RoomModel.fromJson(rooms[i]), index: i, isRoomSearch: true),
            ),
          ),
      ]);
    },
  },
);

/// `room.open_banner`: `{banner: Map}` takes the viewer into the room a banner came from.
final PlaceEntry roomOpenBannerEntry = PlaceEntry(
  id: 'open_banner',
  feature: roomFeatureSlug,
  data: {
    'call': (Map<String, Object?> args) async {
      await openRoomFromBanner(Map<String, dynamic>.from(args['banner'] as Map));
      return <String, Object?>{};
    },
  },
);

/// `room.leave_seat`: takes the signed-in user off the mic seat in the UI, if on one.
final PlaceEntry roomLeaveSeatEntry = PlaceEntry(
  id: 'leave_seat',
  feature: roomFeatureSlug,
  data: {
    'call': (Map<String, Object?> args) async {
      await RoomRuntime.instance?.leaveMySeat();
      return <String, Object?>{};
    },
  },
);

void registerRoomStagePlaces() {
  ActiveSessions.register(ActiveSession(
    id: 'room',
    isActive: () => _manager.isInRoom,
    currentId: () => _manager.currentRoomId?.toString(),
    leave: (context, then) => Places.call('room.exit', {'context': context, if (then != null) 'callback': then}),
  ));
  PartialBan.onRestricted('mic', () => RoomRuntime.instance?.leaveMySeat() ?? Future<void>.value());
  Places.register('room.open_banner', roomOpenBannerEntry);
  Places.register('room.leave_seat', roomLeaveSeatEntry);
  Places.register('search.results', roomSearchResultsEntry);
  Places.register('room.listing', roomListingEntry);
  Places.register(roomAudioPagePlace, roomAudioPageEntry);
  Places.register('room.dispatch', roomDispatchEntry);
  Places.register('room.channel', roomChannelEntry);
  Places.register('room.stage', roomStageEntry);
  Places.register('room.enter', roomEnterEntry);
  Places.register('room.exit', roomExitEntry);
  Places.register('room.reopen', roomReopenEntry);
}
