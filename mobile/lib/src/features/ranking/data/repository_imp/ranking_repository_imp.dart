import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/data/data_source/ranking_remote_data_source.dart';
import 'package:general/src/features/ranking/data/model/ranking_model.dart';
import 'package:general/src/features/ranking/data/model/top_rank_images_model.dart';
import 'package:general/src/features/ranking/domain/repository/base_ranking_repository.dart';
import 'package:general/src/components/ranking_kit/top_parameter.dart';

class RankingRepositoryImp implements BaseRankingRepository {
  final BaseRankingRemoteDataSource _remote;

  RankingRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<RankingModel>> fetchRanking({
    required TopParameter params,
  }) {
    return execute<BaseResponse<RankingModel>>(
      () => _remote.fetchRanking(params: params),
    );
  }

  @override
  ResultFuture<BaseResponse<TopRankImagesModel>> getTopUserImageRank() {
    return execute<BaseResponse<TopRankImagesModel>>(
      () => _remote.getTopUserImageRank(),
    );
  }
}
