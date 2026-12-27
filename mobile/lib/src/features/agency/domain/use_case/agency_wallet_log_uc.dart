import 'package:general/src/components/paged_log/page_param.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/data/model/agency_wallet_log_model.dart';

import '../../../../core/index.dart';

class AgencyWalletLogUC extends UseCaseWithParams<
    BaseResponse<List<AgencyWalletLogModel>>, PageParam> {
  final AgencyBaseRepository repository;

  const AgencyWalletLogUC({required this.repository});

  @override
  ResultFuture<BaseResponse<List<AgencyWalletLogModel>>> call(params) {
    return repository.agencyWalletLog(params);
  }
}
