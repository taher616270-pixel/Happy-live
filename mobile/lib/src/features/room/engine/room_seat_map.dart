import 'package:flutter/widgets.dart';

/// Where the people sit in the room the viewer is in, so a feature can aim an
/// animation at a seat without naming the room. The room feature provides it.
abstract interface class RoomSeatMap {
  /// The avatar of [userId] on its seat, or null when they are not seated.
  GlobalKey? avatarKey(String userId);

  /// The seats somebody sits on right now.
  List<({int index, String occupant})> occupiedSeats();

  /// The seat grid for a screen [screenWidth] wide, or null when the room has
  /// no seats on screen.
  ({List<List<int>> rows, double seatSize})? gridFor(double screenWidth);

  /// The host's avatar on screen, or null when it is not drawn.
  GlobalKey? get hostAvatarKey;

  /// The visitors bar on screen, or null when it is not drawn.
  GlobalKey? get visitorsBarKey;
}

class _NoSeats implements RoomSeatMap {
  const _NoSeats();

  @override
  GlobalKey? avatarKey(String userId) => null;

  @override
  List<({int index, String occupant})> occupiedSeats() => const [];

  @override
  ({List<List<int>> rows, double seatSize})? gridFor(double screenWidth) =>
      null;

  @override
  GlobalKey? get hostAvatarKey => null;

  @override
  GlobalKey? get visitorsBarKey => null;
}

abstract final class RoomSeatMaps {
  const RoomSeatMaps._();

  static const RoomSeatMap none = _NoSeats();

  static RoomSeatMap _current = none;

  static bool get available => !identical(_current, none);

  static RoomSeatMap get current => _current;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(RoomSeatMap map) => _current = map;

  static void clear() => _current = none;
}
