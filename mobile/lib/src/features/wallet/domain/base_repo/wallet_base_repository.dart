import 'package:general/src/components/paged_log/page_param.dart';
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/features/wallet/data/model/my_store_model.dart';
import 'package:general/src/features/wallet/data/model/coins_log_model.dart';

abstract class WalletBaseRepository {
  ResultFuture<BaseResponse<List<CoinsLogModel>>> coinsLog(
    PageParam param,
  );

  /// The viewer's balances (`GET my-store`).
  ResultFuture<MyStoreModel> myStore();
}
