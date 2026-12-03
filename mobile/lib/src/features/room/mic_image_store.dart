import 'package:general/src/features/room/room_keys.dart';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';

import 'package:general/src/core/utils/asset_origin.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_mode_meta.dart';

enum MicSide { open, close }

/// The picture an empty (open) or locked (close) seat draws, delivered by the
/// config as a stored path: the global pair (`mic_images`) and, per room mode,
/// its own pair (`room_modes[].mic_images`, backend#759).
///
/// The server already resolves each side as mode, else global, else '' and
/// '' means "draw the bundled picture". The app keeps that chain too (mode
/// file, else global file, else bundle) so a mode picture that failed to
/// download still shows the global one rather than nothing.
///
/// Every slot is synced to what the config says NOW: an empty value clears its
/// Hive keys and its file at once (app#204), so going back to the default
/// needs no reinstall; a changed URL downloads again; an unchanged one whose
/// file is still on disk does not. A link that is not on our own asset host is
/// never downloaded.
abstract final class MicImageStore {
  /// Replaced in tests: downloads [url] and returns the local file.
  static Future<File?> Function(String url) fetch =
      (url) => AssetCacheManager().getCachedAsset(url);

  static String _fileKey(MicSide side, String? mode) {
    final base = side == MicSide.open
        ? RoomKeys.micImageOpen
        : RoomKeys.micImageClose;
    return mode == null ? base : '${base}_mode_$mode';
  }

  static String _urlKey(MicSide side, String? mode) {
    final base = side == MicSide.open
        ? RoomKeys.micImageOpenUrl
        : RoomKeys.micImageCloseUrl;
    return mode == null ? base : '${base}_mode_$mode';
  }

  /// The local file to draw for [side] in a room of [mode]; null = the bundled
  /// picture.
  static String? pathFor(MicSide side, {String? mode}) {
    final hive = HiveManager();
    for (final scope in [
      if (mode != null && mode.isNotEmpty) mode,
      null,
    ]) {
      final path = hive.getData<String>(KeysManager.USER_BOX, _fileKey(side, scope));
      if (path != null && path.isNotEmpty && File(path).existsSync()) {
        return path;
      }
    }
    return null;
  }

  /// The seat a ROOM wears (`room.mic_images` of its payload: {open, close}, stored paths): the pictures the room's own seat product brings,
  /// downloaded once by [syncRoom]. Full url -> local file.
  static final Map<String, String> _roomFiles = {};

  /// Counts the downloads of a room's seat pictures: the seats listen to it to draw again when the file arrives.
  static final ValueNotifier<int> roomSeatRevision = ValueNotifier<int>(0);

  static const Map<MicSide, String> _roomKey = {MicSide.open: 'open', MicSide.close: 'close'};

  /// The local file of the seat the current room wears for [side], or null (it wears none, or it is not downloaded yet).
  static String? roomPathFor(MicSide side, {Object? micImages}) {
    final pair = micImages ?? RoomData.instance.roomOrNull?.raw?['mic_images'];
    if (pair is! Map) return null;
    final value = pair[_roomKey[side]];
    if (value is! String || value.trim().isEmpty) return null;
    final path = _roomFiles[EndPoints.getImage(value.trim())];
    return path != null && File(path).existsSync() ? path : null;
  }

  /// What a seat of the current room draws for [side]: the seat the room wears, else the room mode's, else the general one, else null
  /// (the bundled picture).
  static String? seatPathFor(MicSide side) =>
      roomPathFor(side) ?? pathFor(side, mode: RoomData.instance.roomOrNull?.mode);

  /// Downloads the pictures of the seat a room wears (from the room payload), from our own asset host only. Nothing to do when the room
  /// wears none.
  static Future<void> syncRoom(Object? micImages) async {
    if (micImages is! Map) return;
    var changed = false;
    for (final side in MicSide.values) {
      final value = micImages[_roomKey[side]];
      if (value is! String || value.trim().isEmpty) continue;
      final full = EndPoints.getImage(value.trim());
      if (!AssetOrigin.isTrusted(full)) continue;
      final known = _roomFiles[full];
      if (known != null && File(known).existsSync()) continue;
      File? file;
      try {
        file = await fetch(full);
      } catch (e) {
        // A seat picture that cannot be fetched leaves the seat on the general one; nothing waits on this download.
        Methods.printLog('[MicImages] room seat $full not downloaded: $e');
      }
      if (file == null) continue;
      _roomFiles[full] = file.path;
      changed = true;
    }
    if (changed) roomSeatRevision.value++;
  }

  @visibleForTesting
  static void resetRoomSeats() {
    _roomFiles.clear();
    roomSeatRevision.value++;
  }

  /// Brings every slot in line with the config just received. [general] null
  /// (a server that does not send `mic_images`) leaves the global pair alone.
  static Future<void> sync(
    ({String? open, String? close})? general,
    Map<String, RoomModeMeta> modes,
  ) async {
    await Future.wait([
      if (general != null) ...[
        _syncSlot(MicSide.open, null, general.open),
        _syncSlot(MicSide.close, null, general.close),
      ],
      for (final m in modes.values) ...[
        _syncSlot(MicSide.open, m.id, m.micOpen),
        _syncSlot(MicSide.close, m.id, m.micClose),
      ],
    ]);
  }

  static Future<void> _syncSlot(MicSide side, String? mode, String? raw) async {
    final hive = HiveManager();
    final fileKey = _fileKey(side, mode);
    final urlKey = _urlKey(side, mode);
    final value = raw?.trim() ?? '';
    final full = EndPoints.getImage(value);

    if (value.isEmpty || !AssetOrigin.isTrusted(full)) {
      if (value.isNotEmpty) {
        Methods.printLog('[MicImages] $fileKey: untrusted host, not downloaded');
      }
      await _clear(fileKey, urlKey);
      return;
    }

    final storedPath = hive.getData<String>(KeysManager.USER_BOX, fileKey);
    final storedUrl = hive.getData<String>(KeysManager.USER_BOX, urlKey);
    if (storedUrl == full &&
        storedPath != null &&
        File(storedPath).existsSync()) {
      return;
    }

    final file = await fetch(full);
    if (file == null) return;
    await hive.saveData(KeysManager.USER_BOX, fileKey, file.path);
    await hive.saveData(KeysManager.USER_BOX, urlKey, full);
  }

  static Future<void> _clear(String fileKey, String urlKey) async {
    final hive = HiveManager();
    final path = hive.getData<String>(KeysManager.USER_BOX, fileKey);
    await hive.deleteData(KeysManager.USER_BOX, fileKey);
    await hive.deleteData(KeysManager.USER_BOX, urlKey);
    if (path == null || path.isEmpty) return;
    // Two slots can hold the same picture (a mode that picked the global one):
    // the file goes only when nothing else still points at it.
    if (_stillReferenced(path)) return;
    try {
      final file = File(path);
      if (file.existsSync()) await file.delete();
    } catch (e) {
      Methods.printLog('[MicImages] could not delete $path: $e');
    }
  }

  static bool _stillReferenced(String path) {
    if (!Hive.isBoxOpen(KeysManager.USER_BOX)) return false;
    final box = Hive.box(KeysManager.USER_BOX);
    return box.keys.any((k) =>
        k is String &&
        (k.startsWith(RoomKeys.micImageOpen) ||
            k.startsWith(RoomKeys.micImageClose)) &&
        !k.contains('_url') &&
        box.get(k) == path);
  }
}
