import 'package:general/src/core/index.dart';
import 'package:general/src/features/banners/data/model/banner_model.dart';
import 'package:general/src/features/banners/domain/base_repo/banners_base_repository.dart';

class GetBannerUseCase extends UseCaseWithoutParams<BaseResponse<BannerModel>> {
  final BannersBaseRepository _repo;

  GetBannerUseCase(this._repo);

  @override
  ResultFuture<BaseResponse<BannerModel>> call() => _repo.getBanner();
}
