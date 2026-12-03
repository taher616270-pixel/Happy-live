import 'package:general/src/components/paged_log/page_param.dart';
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/features/wallet/data/data_source/wallet_remote_data_source.dart';
import 'package:general/src/features/wallet/data/model/my_store_model.dart';
import 'package:general/src/features/wallet/data/model/coins_log_model.dart';
import 'package:general/src/features/wallet/domain/base_repo/wallet_base_repository.dart';

class WalletRepositoryImp extends WalletBaseRepository {
  final WalletRemoteDataSource remoteDataSource;

  WalletRepositoryImp({required this.remoteDataSource});

  @override
  ResultFuture<BaseResponse<List<CoinsLogModel>>> coinsLog(
    PageParam param,
  ) {
    return execute<BaseResponse<List<CoinsLogModel>>>(
      () => remoteDataSource.fetchCoinsLog(param),
    );
  }

  @override
  ResultFuture<MyStoreModel> myStore() {
    return execute<MyStoreModel>(() => remoteDataSource.myStore());
  }
}
