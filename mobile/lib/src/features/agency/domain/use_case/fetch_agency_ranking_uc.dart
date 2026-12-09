import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/data/model/agency_ranking_model.dart';
import 'package:general/src/components/ranking_kit/top_parameter.dart';

class FetchAgencyRankingUC
    extends UseCaseWithParams<BaseResponse<List<AgencyRankingModel>>, TopParameter> {
  final AgencyBaseRepository _repo;

  const FetchAgencyRankingUC(this._repo);

  @override
  ResultFuture<BaseResponse<List<AgencyRankingModel>>> call(params) =>
      _repo.fetchAgencyRanking(params: params);
}
