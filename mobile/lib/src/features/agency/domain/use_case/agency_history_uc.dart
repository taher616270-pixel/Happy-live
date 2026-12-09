import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/features/agency/agency.dart';

import '../../../../core/index.dart';
import 'package:general/src/features/agency/agency_params.dart';

class AgencyHistoryUC extends UseCaseWithParams<
    BaseResponse<List<AgencyHistoryModel>>, AgencyHistoryParam> {
  final AgencyBaseRepository repository;

  const AgencyHistoryUC({required this.repository});

  @override
  ResultFuture<BaseResponse<List<AgencyHistoryModel>>> call(params) {
    return repository.fetchAgencyHistory(params);
  }
}
