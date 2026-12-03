import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart' show UTDSeatLostReason;

/// What the room says when the connection came back and the seat the user held is gone (the kit calls `onSeatLost` once, and only then: not when the
/// user left the seat, was removed or was banned). The words follow the reason, so the user knows whether to take a seat again or that somebody has it.
abstract final class RoomSeatLostNotice {
  const RoomSeatLostNotice._();

  static String textFor(UTDSeatLostReason reason) => switch (reason) {
        UTDSeatLostReason.released => RoomStrings.seatLostReleased,
        UTDSeatLostReason.taken => RoomStrings.seatLostTaken,
      };

  static void show(BuildContext context, UTDSeatLostReason reason) => AppToast.warning(context, textFor(reason).tr());
}
