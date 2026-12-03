import 'package:flutter/widgets.dart';
import 'package:general/src/features/room/engine/room_message_processor.dart';
import 'package:general/src/features/room/engine/room_wire_routes.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/rtm_handler/handlers/room_state_message_handler.dart';
import 'package:general/src/features/room/presentation/rtm_handler/handlers/user_message_handler.dart';
import 'package:general/src/features/room/room.dart';

/// A route handler made of what the room's handler classes already do.
class _Route implements RoomWireRouteHandler {
  _Route(this._handle, [this._tick]);

  final void Function(CategorizedMessage message, BuildContext? context) _handle;
  final void Function(TickerProvider tickerProvider)? _tick;

  @override
  void handle(CategorizedMessage message, BuildContext? context) =>
      _handle(message, context);

  @override
  void updateTickerProvider(TickerProvider tickerProvider) =>
      _tick?.call(tickerProvider);
}

/// The PK messages of the audio room's seats (the charisma ones are not).
/// The audio room's realtime messages and who handles each. The same types and
/// the same handlers the processor used to route by itself; now the room hands
/// them to the processor, which no longer knows them.
final List<RoomWireRoute> roomWireRouteTable = [
  RoomWireRoute(
    id: 'room_state',
    feature: 'voice_rooms',
    types: const {
      changeBackground,
      removeChatKey,
      'updateAdmins',
      'LRC',
      'isCommentsClosed',
      'roomPassword',
      'lock_seat',
    },
    create: (wire) {
      final handler =
          RoomStateMessageHandler(isHost: wire.isHost, roomId: wire.roomId);
      return _Route(handler.handle);
    },
  ),
  RoomWireRoute(
    id: 'user',
    feature: 'voice_rooms',
    types: {
      'unableToUPMicrophone',
      'kickUserfromMic',
      kicKout,
    },
    create: (wire) {
      final handler =
          UserMessageHandler(userModelId: wire.userModelId, roomId: wire.roomId);
      return _Route(handler.handle);
    },
  ),
  RoomWireRoute(
    id: 'media',
    feature: 'voice_rooms',
    types: {'controllMusic'},
    create: (_) => _Route((message, context) {}),
  ),
];
