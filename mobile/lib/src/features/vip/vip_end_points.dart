import 'package:general/src/core/index.dart';

/// Endpoints owned by the vip feature (moved out of the base constants).
abstract final class VipEndPoints {
  static String vipList = "${EndPoints.baseURL}/vips/list";
  static String get buyVip => "${EndPoints.baseURL}/vips/buyVip";
  static String get sendVip => "${EndPoints.baseURL}/vips/send-to-user";
  static String get vipThemeSettings => "${EndPoints.baseURL}/vips/theme-settings";
  static String get getUserVip => "${EndPoints.baseURL}/vips/user/list";
  static String get vipUse => "${EndPoints.baseURL}/vips/use";
}
