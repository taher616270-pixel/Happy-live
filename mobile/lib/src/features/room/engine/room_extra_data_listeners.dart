import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// A feature that fills its own state from the room's extra-data payload the
/// room fetches on entering (the lucky box's open boxes). The room hands it the
/// payload's `data` map and never names who reads it.
class RoomExtraDataListener implements SlotEntry {
  const RoomExtraDataListener({
    required this.id,
    required this.onData,
    this.feature,
    this.order = 0,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// [roomId] is the room the payload was asked for (what the request carried), null when the caller did not say: a listener that needs the room
  /// takes it from here, not from the session, whose room can lack its id.
  final void Function(Map<String, dynamic> data, [String? roomId]) onData;
}

final SlotRegistry<RoomExtraDataListener> roomExtraDataListeners =
    SlotRegistry<RoomExtraDataListener>('room.extra_data');

/// Hands the extra-data [payload] to every listener. A failing listener never
/// stops the room from entering or the others from running.
void notifyRoomExtraData(Object? payload, {String? roomId}) {
  final data = payload is Map ? Map<String, dynamic>.from(payload) : <String, dynamic>{};
  for (final l in roomExtraDataListeners.visible()) {
    try {
      l.onData(data, roomId);
    } catch (error, stack) {
      debugPrint('RoomExtraData: ${l.id} failed: $error');
      debugPrintStack(stackTrace: stack, maxFrames: 5);
    }
  }
}

/// Asks for the extra-data of room [roomId] (`notifyRoomExtraData` then hands the
/// answer to the listeners). The feature that owns the call registers it; the
/// shared room entry only asks, so it names no bloc or data source.
abstract final class RoomExtraDataRequests {
  const RoomExtraDataRequests._();

  static void Function(String roomId)? _request;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(void Function(String roomId) request) =>
      _request = request;

  static void clear() => _request = null;

  static void request(String roomId) => _request?.call(roomId);
}
