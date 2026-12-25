import 'package:general/src/features/room/api.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/special_message/presentation/special_message_controller.dart';

/// The name of a special message in the room's frame (`message`) and in the
/// socket's `msg`.
const String specialMessageWireType = 'specialMessage';

/// A special message reached the app: [payload] is the whole frame
/// (`{"messageContent": {..}}`). Shows it as a flying message, after the one
/// on screen when there is one. A message without a room card opens nothing
/// on a tap.
void showSpecialMessageFrame(Map<String, dynamic> payload) {
  final content = payload[messageContent];
  if (content is! Map) return;
  final senderId = content['uId'];
  final text = content['umsg'];
  if (senderId is! int || text is! String) return;
  final room = content['room'];
  final owner = room is Map ? room['owner'] : null;
  // the sender's name and picture come with it (no lookup per open app); an older server sends none and the banner asks
  final sender = content['sender'];

  void show() {
    final entity = room is Map && owner is Map
        ? <String, Object?>{
            'id': room['id'],
            'name': room['name'],
            'cover': room['cover'],
            'ownerId': owner['id'],
            'uidOwnerRoom': owner['uid'],
            'roomBackground': room['background'],
            'mode': room['mode'].toString(),
            'giftPrice': room['gift_price'].toString(),
            'passwordStatus': content['ps'],
            'roomType': content['room_type'],
          }
        : null;
    SpecialMessageController().roomData = entity;
    SpecialMessageController().show(
      senderId: senderId,
      message: text,
      room: entity,
      senderName: sender is Map ? sender['name']?.toString() : null,
      senderImage: sender is Map ? sender['image']?.toString() : null,
    );
  }

  if (SpecialMessageController().isShowing.value) {
    Future.delayed(const Duration(seconds: 1), show);
  } else {
    show();
  }
}

class _SpecialMessageWireHandler implements RoomWireRouteHandler {
  const _SpecialMessageWireHandler();

  @override
  void handle(CategorizedMessage msg, BuildContext? context) {
    if (RoomData.instance.isExitingRoom) return;
    showSpecialMessageFrame(msg.payload);
  }

  @override
  void updateTickerProvider(TickerProvider tickerProvider) {}
}

/// The message of a room with a password or a room its owner hides:
/// it never leaves that room, so it comes on the room's own frame, to
/// the people inside it, and never on the ticker.
final RoomWireRoute specialMessageWireRoute = RoomWireRoute(
  id: 'special_message',
  feature: 'special_message',
  types: const {specialMessageWireType},
  // a special message is sent through the backend (it checked and charged it): a member's own frame shows nothing
  sources: const {specialMessageWireType: FrameSource.server},
  create: (_) => const _SpecialMessageWireHandler(),
);

/// The message of every other room: every connected user gets it on the
/// app-wide channel (`room.comment.event` on the public ticker),
/// inside a room, a broadcast or any other screen; that room's engine carries
/// no copy of it, so nothing is dropped here.
final RealtimeEventHandler specialMessageRealtimeEvent = RealtimeEventHandler(
  id: 'room.comment.event',
  feature: 'special_message',
  handle: (decoded) {
    if (decoded is! Map) return;
    final data = Map<String, dynamic>.from(decoded);
    if (data.isEmpty) return;
    showSpecialMessageFrame(data);
  },
);
