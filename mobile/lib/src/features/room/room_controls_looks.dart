import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/look.dart';

/// The room's control buttons (the bar, the tools, the chat, mic and speaker buttons, the profile card). The rooms own the point and every
/// way of drawing it; `Modules/VoiceRooms/feature.json` declares the same text with the ways it can look (slot `theme_looks`), and the
/// themes feature only picks one of them by name. `classic` is the default and is never registered.
const String roomsControlsPoint = 'voice_rooms.controls';

/// The id the server declares for [roomsControlsPoint] besides `classic`: the buttons are pictures, and the profile card is the new one.
const String roomsControlsPictureIcons = 'picture_icons';

/// What the picture-icons look draws with: nothing to carry, the buttons read whether it is chosen.
@immutable
class RoomControlsLook {
  const RoomControlsLook();
}

/// Puts the rooms' own looks of the controls into the base's look registry. Idempotent: a logout re-registers the modules.
void registerRoomControlsLooks() {
  lookRegistry.register(const LookRegistration<RoomControlsLook>(point: roomsControlsPoint, look: roomsControlsPictureIcons, value: RoomControlsLook()));
}

/// Whether the picture-icons look is chosen now. Read where the widget builds, never in an initState or a static.
bool get roomPictureIcons => Look.of<RoomControlsLook>(roomsControlsPoint) != null;

/// Draws [builder] with whether the picture-icons look is chosen, and again when the active theme changes.
class RoomControlsLooked extends StatelessWidget {
  const RoomControlsLooked({super.key, required this.builder});

  final Widget Function(BuildContext context, bool pictureIcons) builder;

  @override
  Widget build(BuildContext context) => LookBuilder<RoomControlsLook>(
        point: roomsControlsPoint,
        builder: (context, look) => builder(context, look != null),
      );
}
