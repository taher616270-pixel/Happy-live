import 'package:general/src/core/base/places.dart';

abstract final class RoomRoutes {
  const RoomRoutes._();

  static const String roomScreen = "/room_screen";
  static const String shareRoomScreenInternal = "/shareRoomScreenInternal";
  static const String roomHandlerScreen = "/room_handler_screen";
  static const String createRoomPage = "/create_room_page";
  static const String settingScreenRoom = "/settingScreen";

  /// The route of the stream screen, told by the live feature (null when it is not installed).
  static String? get streamScreen => Places.read<String>('live.route', 'stream');

  /// The lives page route (where a stream opened from it goes back to), told by the live feature.
  static String? get streamsPage => Places.read<String>('live.route', 'page');

  /// The tap on a broadcast card: the live feature asks for the stream token now and keeps the card's data for its screen (no-op without it).
  static void startEarlyStream(Map<String, Object?> card) =>
      Places.read<void Function(Map<String, Object?>)>('live.route', 'early_start')?.call(card);

  /// The route a screen of the room or of the stream is pushed on.
  static String stageRoute(bool isLive) => (isLive ? streamScreen : null) ?? roomScreen;

  static bool isStageRoute(String? name) =>
      name != null && (name == roomScreen || name == streamScreen);
}
