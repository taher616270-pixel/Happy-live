import 'package:general/src/features/room/presentation/owned_room_entry.dart';
import 'package:general/src/features/room/engine/my_rooms_port.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/components/payload_flag/payload_flag.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/constants/constants_manager.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';
import 'package:general/src/core/utils/methods.dart';

/// What the voice rooms read from the app-check answer: `audio_room_enabled`
/// (`enable`, and `metadata.default_screen`, the tab the app opens on). The base
/// does not know the key; the room registers for it and keeps the last answer on
/// the phone so a launch that cannot reach the server still builds the tabs.
abstract final class RoomConfig {
  const RoomConfig._();

  static const String payloadKey = 'audio_room_enabled';
  static const String _enabledBoxKey = 'audio_room_enabled';
  static const String _screenBoxKey = 'default_screen';

  /// Whether the server has the audio rooms switched on. Absent = off.
  static bool audioRoomsEnabled = false;

  static void listen() =>
      PayloadKeys.listen(payloadKey, apply, restore: restore);

  /// The answer's `audio_room_enabled` value (null when the server has no rooms).
  static void apply(dynamic value) {
    final answer = value is Map ? value : const <String, dynamic>{};
    final metadata =
        answer['metadata'] is Map ? answer['metadata'] as Map : const {};
    audioRoomsEnabled = parseValue<bool>(answer['enable'], false);
    final screen = parseValue<String>(metadata['default_screen'], '');
    ConstantsManager.defaultScreen = screen;
    HiveManager().saveData(
        KeysManager.USER_BOX, _enabledBoxKey, audioRoomsEnabled);
    HiveManager().saveData(KeysManager.USER_BOX, _screenBoxKey, screen);
  }

  /// Cold start, before (or instead of) the answer: the last one received.
  static void restore() {
    audioRoomsEnabled = HiveManager()
            .getData<bool>(KeysManager.USER_BOX, _enabledBoxKey) ??
        false;
    ConstantsManager.defaultScreen = HiveManager()
            .getData<String>(KeysManager.USER_BOX, _screenBoxKey) ??
        '';
  }
}

/// What the room puts in the `room.audio` place: whether the audio rooms are on
/// (the lives' start sheet offers a voice room only then).
final PlaceEntry roomAudioEntry = PlaceEntry(
  id: 'room',
  feature: 'voice_rooms',
  data: {
    'on': () => RoomConfig.audioRoomsEnabled,
    // The start sheet of the lives: does the user own an audio room, and open it (or the create form when none).
    'hasOwned': () => MyRoomsPort.rooms?.audio != null,
    'enterOwned': (BuildContext context) => enterOwnedRoom(context, MyRoomsPort.rooms?.audio),
  },
);

/// The panel's switch for sharing a room to friends in the app (app-check `is_share_with_friends`); off until the server says so.
final PayloadFlag shareWithFriends = PayloadFlag('is_share_with_friends', 'is_share_with_friends');
