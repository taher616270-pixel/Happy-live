import 'package:general/src/components/paged_log/page_param.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/data/model/wallet_log_model.dart';

import '../../../../core/index.dart';

class WalletLogUC
    extends UseCaseWithParams<BaseResponse<List<WalletLogModel>>, PageParam> {
  final AgencyBaseRepository repository;

  const WalletLogUC({required this.repository});

  @override
  ResultFuture<BaseResponse<List<WalletLogModel>>> call(params) {
    return repository.walletLog(params);
  }
}
