import 'package:general/src/core/index.dart';
import 'package:general/src/features/banners/data/model/banner_model.dart';
import 'package:general/src/features/banners/data/model/carousel_model.dart';
import 'package:general/src/features/banners/banners_params.dart';

abstract class BannersBaseRepository {
  ResultFuture<BaseResponse<List<CarouselModel>>> getCarousel(
    StripParams param,
  );
  ResultFuture<BaseResponse<BannerModel>> getBanner();
}
