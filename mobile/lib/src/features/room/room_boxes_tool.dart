import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/buttons/basic_tool/basic_tool_dialog.dart';
import 'package:general/src/features/room/room_scene.dart';
import 'package:general/src/features/room/room_strings.dart';

/// The audio room shows the boxes of the room: a tile in its tools sheet opens the box page of the lucky box with the room's id (the route
/// argument `venue_id`), so the page lists the boxes thrown into this room and throws new ones into it. The tile is drawn only while the lucky
/// box's own switch is open. The room does not import the lucky box: the route and the icon are named here as plain text.
abstract final class RoomBoxesRoutes {
  static const String hall = "/lucky-box/hall";
  static const String venueArgument = 'venue_id';
  static const String icon = 'lib/src/features/lucky_box/assets/icons/ic_lucky_bag_small.webp';
}

void openRoomBoxes(BuildContext context, String roomId) {
  Navigator.pop(context);
  Navigator.pushNamed(context, RoomBoxesRoutes.hall, arguments: {RoomBoxesRoutes.venueArgument: roomId});
}

final RoomTool roomBoxesTool = RoomTool(
  id: 'room_boxes',
  order: 45,
  feature: 'lucky_box',
  placement: RoomToolPlacement.sheet,
  builder: (context, room) => GestureDetector(
    key: const ValueKey('room_boxes_tile'),
    onTap: () => openRoomBoxes(context, room.roomId),
    child: BasicToolItem(title: RoomStrings.luckyBox.tr(), image: RoomBoxesRoutes.icon),
  ),
);

/// The room module's one call.
void registerRoomBoxesTool() => roomTools.register(roomBoxesTool);
