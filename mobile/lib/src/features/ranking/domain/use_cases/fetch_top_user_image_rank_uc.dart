import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/data/model/top_rank_images_model.dart';
import 'package:general/src/features/ranking/domain/repository/base_ranking_repository.dart';

class FetchTopUserImageRankUc
    extends UseCaseWithoutParams<BaseResponse<TopRankImagesModel>> {
  final BaseRankingRepository _repo;

  const FetchTopUserImageRankUc(this._repo);

  @override
  ResultFuture<BaseResponse<TopRankImagesModel>> call() async {
    return await _repo.getTopUserImageRank();
  }
}
