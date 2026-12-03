import 'package:general/src/core/index.dart';

/// Endpoints owned by the banners feature (moved out of the base constants).
abstract final class BannersEndPoints {
  static String getCarousel(String place) =>
      "${EndPoints.baseURL}/home_carousels?display_at=${Uri.encodeQueryComponent(place)}";
  static const String getBanner = "${EndPoints.baseURL}/banners";
}
