import 'package:general/src/features/room/room_keys.dart';
import 'package:general/src/features/room/room_mode_meta.dart';
import 'dart:async';
import 'dart:convert';

import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/features/room/room_mode_meta.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/features/room/mic_image_store.dart';

/// What the panel says about the voice rooms in the app-check answer: which modes are open (`active_mode`), each mode's name and
/// picture (`room_modes`), the seat pictures (`mic_images`) and the default room background (`default_room_background`). The room
/// registers for each key and keeps the last answer on the phone so a launch that cannot reach the server still shows the same
/// modes; the base never reads them.
abstract final class RoomPanel {
  const RoomPanel._();

  /// The modes the panel opened. An empty list is "no limit", not "all closed": a server from before the key never sends it.
  static List<int> activeModes = [];

  /// Name and picture of every mode as the owner edited them, keyed by the mode number. Empty = the server never sent it, and the
  /// cards keep the drawn seats and the translated name.
  static Map<String, RoomModeMeta> modeMeta = const {};

  /// The background of a room that has none of its own.
  static String defaultBackground = '';

  /// The seat pictures sync that the last answer started (a test waits for it).
  static Future<void> lastMicSync = Future.value();

  /// Is the mode open? An empty list lets every mode in; a number that is not one is closed.
  static bool isModeEnabled(String modeId) {
    if (activeModes.isEmpty) return true;
    final id = int.tryParse(modeId);
    return id != null && activeModes.contains(id);
  }

  static void listen() {
    PayloadKeys.listen('active_mode', _applyModes, restore: _restoreModes, owner: 'room.modes');
    PayloadKeys.listen('room_modes', _applyModeMeta, restore: _restoreModeMeta, owner: 'room.mode_meta');
    PayloadKeys.listen('default_room_background', (raw) => defaultBackground = parseValue<String>(raw, ''), owner: 'room.background');
    PayloadKeys.listen('mic_images', _applyMic, owner: 'room.mic');
  }

  static void _applyModes(dynamic raw) {
    activeModes = parseValue<List<int>>(raw, []);
    HiveManager().saveData(KeysManager.USER_BOX, RoomKeys.activeModes, jsonEncode(activeModes));
  }

  static void _restoreModes() {
    final cached = HiveManager().getData<String>(KeysManager.USER_BOX, RoomKeys.activeModes);
    if (cached == null || cached.isEmpty) return;
    try {
      final decoded = jsonDecode(cached);
      if (decoded is List) {
        activeModes = [
          for (final e in decoded)
            if (int.tryParse('$e') case final id?) id,
        ];
      }
    } catch (_) {
      // a corrupt cache is not a reason to fail a launch; the next answer replaces it
    }
  }

  static void _applyModeMeta(dynamic raw) {
    modeMeta = RoomModeMeta.mapFromJson(raw);
    HiveManager().saveData(KeysManager.USER_BOX, "room_modes", RoomModeMeta.encodeMap(modeMeta));
  }

  static void _restoreModeMeta() {
    modeMeta = RoomModeMeta.decodeMap(HiveManager().getData<String>(KeysManager.USER_BOX, "room_modes"));
  }

  /// The global pair of seat pictures and each mode's own; a missing key leaves the global pair alone.
  static void _applyMic(dynamic raw) {
    final pair = raw is Map<String, dynamic>
        ? (open: raw['open'] as String?, close: raw['close'] as String?)
        : null;
    lastMicSync = MicImageStore.sync(pair, modeMeta);
  }
}
