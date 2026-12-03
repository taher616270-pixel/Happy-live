import 'package:general/src/core/index.dart';

/// Endpoints owned by the mall feature (moved out of the base constants).
abstract final class MallEndPoints {
  // Mall && My Bag
  static String fetchMall(int type) => "${EndPoints.baseURL}/mall/wares?type=$type";
  static const buyMall = "${EndPoints.baseURL}/mall/buy";
  static const sendMall = "${EndPoints.baseURL}/mall/send";
  static String fetchMyBag(String type) =>
      "${EndPoints.baseURL}/user_info/my_pack?type=$type";
  static const bagSections = "${EndPoints.baseURL}/user_info/bag_sections";
  static String get usedMyBagItem => "${EndPoints.baseURL}/user_info/use_pack_item";
  static String get unUsedMyBagItem => "${EndPoints.baseURL}/user_info/takeOff";
  static String getUserIntro(String id) => "${EndPoints.baseURL}/image-intro/$id";
  static const String getWabbles = "${EndPoints.baseURL}/mall/wabbleAll";
  static const String profileFrameWares = "${EndPoints.baseURL}/profile-frame-wares";
  static const sendBagItem = "${EndPoints.baseURL}/send_pack";
}
