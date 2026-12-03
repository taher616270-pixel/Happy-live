import 'package:general/src/core/index.dart';

/// Endpoints owned by the room_emoji feature (moved out of the base constants).
abstract final class RoomEmojiEndPoints {
  static String getEmojie(String id) =>
      "${EndPoints.baseURL}/v2/emojis/?emoji_category_id=$id";
  static String get emojisCategory => "${EndPoints.baseURL}/v2/emojis/categories";
}
