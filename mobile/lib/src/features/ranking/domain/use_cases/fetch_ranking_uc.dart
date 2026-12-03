import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/data/model/ranking_model.dart';
import 'package:general/src/features/ranking/domain/repository/base_ranking_repository.dart';
import 'package:general/src/components/ranking_kit/top_parameter.dart';

class FetchRankingUC
    extends UseCaseWithParams<BaseResponse<RankingModel>, TopParameter> {
  final BaseRankingRepository _repo;
  const FetchRankingUC(this._repo);

  @override
  ResultFuture<BaseResponse<RankingModel>> call(params) async {
    final result = await _repo.fetchRanking(params: params);
    return result;
  }
}
