import 'package:general/src/components/paged_log/page_param.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/data/model/coins_log_model.dart';
import 'package:general/src/features/wallet/domain/base_repo/wallet_base_repository.dart';

class CoinsLogUC
    extends
        UseCaseWithParams<BaseResponse<List<CoinsLogModel>>, PageParam> {
  final WalletBaseRepository repository;

  const CoinsLogUC({required this.repository});

  @override
  ResultFuture<BaseResponse<List<CoinsLogModel>>> call(params) {
    return repository.coinsLog(params);
  }
}
