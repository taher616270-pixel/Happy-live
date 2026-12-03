import 'package:general/src/core/index.dart';
import 'package:general/src/features/banners/data/data_source/banners_remote_data_source.dart';
import 'package:general/src/features/banners/data/model/banner_model.dart';
import 'package:general/src/features/banners/data/model/carousel_model.dart';
import 'package:general/src/features/banners/domain/base_repo/banners_base_repository.dart';
import 'package:general/src/features/banners/banners_params.dart';

class BannersRepositoryImp extends BannersBaseRepository {
  final BannersRemoteDataSource _remote;

  BannersRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<List<CarouselModel>>> getCarousel(
      StripParams param) async {
    return await execute(() => _remote.getCarousel(param));
  }

  @override
  ResultFuture<BaseResponse<BannerModel>> getBanner() async {
    return await execute<BaseResponse<BannerModel>>(() => _remote.getBanner());
  }
}
