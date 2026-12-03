import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/interactions/room_interactions_button.dart';
import 'package:general/src/features/room/interactions/room_interactions_chat_lines.dart';

/// The one-tap launcher of the room's interactions (dice, rock-paper-scissors, lucky number) in the bottom bar: for everyone, in both layouts, but not
/// in the A variant of the app.
final InternalSlot<RoomBarButton> roomInteractionsBarButton = InternalSlot<RoomBarButton>(
  id: 'room_interactions',
  order: 30,
  feature: 'voice_rooms',
  builder: RoomBarButton(
    newLook: RoomBarAnchor.actions,
    defaultLook: RoomBarAnchor.afterMic,
    build: (context, viewer) => const RoomInteractionsButton(),
  ),
);

/// The room's interactions are part of the room (not an addon): the launcher in the bottom bar, and the chat lines that draw a result, in the room
/// chat and in the broadcast's. Called by the room's own module.
void registerRoomInteractions() {
  roomInteractionsChatLines.forEach(roomChatLines.register);
  // The broadcast draws the same results: it reads its own place by key, and the room fills it without importing the live feature.
  for (final line in roomInteractionsChatLines) {
    Places.register(
      'live.chat_lines',
      PlaceEntry(
        id: line.id,
        feature: line.feature,
        data: {
          'builder': (BuildContext context, Map<String, dynamic> data, double fontSize) =>
              line.builder(context, RoomMessage(type: line.id, data: data), fontSize),
          'inGiftsTab': false,
        },
      ),
    );
  }
  roomBarButtonSlot.register(roomInteractionsBarButton);
  // The broadcast's bottom bar reads its extra buttons by key too (it never imports the room): the same launcher, drawn in both.
  Places.register(
    'live.control_buttons',
    PlaceEntry(
      id: roomInteractionsBarButton.id,
      feature: 'voice_rooms',
      data: {
        // the viewer's bar: the button itself
        'builder': (BuildContext context) => const RoomInteractionsButton(onCover: true),
        // the stage bar (the host's): no room for one more button, so it is an item of the (...) sheet
        'sheetItem': (BuildContext context, VoidCallback closeSheet, BuildContext rootContext) =>
            RoomInteractionsSheetItem(closeSheet: closeSheet, rootContext: rootContext),
      },
    ),
  );
}
