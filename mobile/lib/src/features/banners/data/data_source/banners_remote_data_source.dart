import 'package:general/src/features/banners/banners_end_points.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/banners/data/model/banner_model.dart';
import 'package:general/src/features/banners/data/model/carousel_model.dart';
import 'package:general/src/features/banners/banners_params.dart';

abstract class BannersRemoteDataSource {
  Future<BaseResponse<List<CarouselModel>>> getCarousel(StripParams param);
  Future<BaseResponse<BannerModel>> getBanner();
}

class BannersRemoteDataSourceImp implements BannersRemoteDataSource {
  final DioFactory _dio;

  BannersRemoteDataSourceImp(this._dio);

  @override
  Future<BaseResponse<List<CarouselModel>>> getCarousel(
      StripParams param) async {
    String? notificationId;

    try {
      notificationId = await FirebaseMessaging.instance.getToken();
    } catch (error) {
      Methods.printLog("❌ Error getting FCM token: $error");
    }
    if (notificationId == null) {
      Methods.printLog(
          "⚠️ FCM token is null — sending 'no-fcm-token' in header");
    } else {
      Methods.printLog("✅ FCM token = $notificationId");
    }

    final response = await _dio.get(
      BannersEndPoints.getCarousel(param.place),
      headers: {'X-Notification-Id': notificationId ?? ''},
    );

    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => CarouselModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<BannerModel>> getBanner() async {
    final response = await _dio.get(
      BannersEndPoints.getBanner,
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => BannerModel.fromJson(json),
    );
  }
}
