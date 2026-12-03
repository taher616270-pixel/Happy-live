import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/room_scene.dart';

/// The place a feature fills to draw one message type as a line of the room's
/// chat. Entry: `id` = the message type; `data['builder']` = `Widget? Function(
/// BuildContext, Map<String, dynamic> data, double fontSize)` (null: skip the
/// line); `data['inGiftsTab']` = true to file it under the gifts tab. The room
/// names no feature that fills it.
const String roomChatLinePlace = 'room.chat_lines';

typedef RoomChatLinePlaceBuilder = Widget? Function(
    BuildContext context, Map<String, dynamic> data, double fontSize);

/// The message types the features filed under the gifts tab through the place.
Set<String> placeGiftChatLineIds({int? appBuild}) => {
      for (final e in Places.entries(roomChatLinePlace, appBuild: appBuild))
        if (e.get<bool>('inGiftsTab') == true) e.id,
    };

/// The line a feature draws for [message] through the place, or null.
Widget? placeChatLineFor(
    BuildContext context, RoomMessage message, double fontSize,
    {int? appBuild}) {
  for (final e in Places.entries(roomChatLinePlace, appBuild: appBuild)) {
    if (e.id != message.type) continue;
    final build = e.get<RoomChatLinePlaceBuilder>('builder');
    if (build != null) return build(context, message.data, fontSize);
  }
  return null;
}

/// Every gift line id the room knows: the older slot and the place.
Set<String> allGiftChatLineIds({int? appBuild}) =>
    {...giftChatLineIds(appBuild: appBuild), ...placeGiftChatLineIds(appBuild: appBuild)};

/// The line any feature draws for [message]: the older slot first, then the place.
Widget? anyChatLineFor(
        BuildContext context, RoomMessage message, double fontSize,
        {int? appBuild}) =>
    roomChatLineFor(context, message, fontSize, appBuild: appBuild) ??
    placeChatLineFor(context, message, fontSize, appBuild: appBuild);
