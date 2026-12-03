import 'package:general/src/core/index.dart';
import 'package:general/src/features/banners/data/model/carousel_model.dart';
import 'package:general/src/features/banners/domain/base_repo/banners_base_repository.dart';
import 'package:general/src/features/banners/banners_params.dart';

class GetCarouselUc extends UseCaseWithParams<BaseResponse<List<CarouselModel>>,
    StripParams> {
  final BannersBaseRepository _repo;

  GetCarouselUc(this._repo);

  @override
  ResultFuture<BaseResponse<List<CarouselModel>>> call(StripParams param) {
    return _repo.getCarousel(param);
  }
}
