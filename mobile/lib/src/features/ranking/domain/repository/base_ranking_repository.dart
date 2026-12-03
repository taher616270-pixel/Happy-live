import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/data/model/ranking_model.dart';
import 'package:general/src/features/ranking/data/model/top_rank_images_model.dart';
import 'package:general/src/components/ranking_kit/top_parameter.dart';

abstract class BaseRankingRepository {
  ResultFuture<BaseResponse<RankingModel>> fetchRanking({
    required TopParameter params,
  });

  ResultFuture<BaseResponse<TopRankImagesModel>> getTopUserImageRank();
}
