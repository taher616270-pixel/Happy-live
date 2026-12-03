import 'package:general/src/core/index.dart';

/// Endpoints owned by the gift feature (moved out of the base constants).
abstract final class GiftEndPoints {
  static const String sendGift = "${EndPoints.baseURL}/gifts/send";
  /// The general send: `place` + `place_id` name where the gift goes (the server resolves the place).
  static const String sendAtPlace = "${EndPoints.baseURL}/gifts/v2/send";
  static String getGifts(int type) => "${EndPoints.baseURL}/gifts/v2?type=$type";
  static String history(String userId) => "${EndPoints.baseURL}/my_gifts?user_id=$userId";
  static String supporters(String userId) => "${EndPoints.baseURL}/get-users-support?user_id=$userId";
  static String get giftCategory => "${EndPoints.baseURL}/gift-categories";
}
