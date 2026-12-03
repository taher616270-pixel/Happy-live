import 'package:general/src/core/constants/end_points.dart';

abstract final class AccountBindingEndPoints {
  static String get bind => "${EndPoints.baseURL}/account/bind";
  static String get links => "${EndPoints.baseURL}/account/links";
}
