import 'package:general/src/components/paged_log/page_param.dart';
import 'package:general/src/features/wallet/wallet_end_points.dart';
import 'package:general/src/features/wallet/balance/balance_store.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/data/model/my_store_model.dart';
import 'package:general/src/features/wallet/data/model/coins_log_model.dart';

abstract class WalletRemoteDataSource {
  Future<BaseResponse<List<CoinsLogModel>>> fetchCoinsLog(PageParam param);

  Future<MyStoreModel> myStore();
}

class WalletRemoteDataSourceImp extends WalletRemoteDataSource {
  final DioFactory _dio;

  WalletRemoteDataSourceImp(this._dio);

  @override
  Future<BaseResponse<List<CoinsLogModel>>> fetchCoinsLog(
    PageParam param,
  ) async {
    final response = await _dio.get(WalletEndPoints.coinsLog(param.page.toString()));
    return BaseResponse.fromJson(
      response.data,
      fromJsonT:
          (json) =>
              (json as List<dynamic>)
                  .map((element) => CoinsLogModel.fromJson(element))
                  .toList(),
    );
  }

  @override
  Future<MyStoreModel> myStore() async {
    final response = await _dio.get(WalletEndPoints.myStore);
    final store = response.data['data']['my_store'];
    // A value the server sent that is not a number must fail the read, not
    // become a confirmed zero.
    for (final key in const ['coins', 'diamonds']) {
      final raw = store[key];
      if (!BalanceAmount.absent(raw) && BalanceAmount.whole(raw) == null) {
        throw StateError('my-store: $key is not a number');
      }
    }
    for (final key in const ['host_usd', 'user_usd', 'wallet_user_balance']) {
      final raw = store[key];
      if (!BalanceAmount.absent(raw) && BalanceAmount.money(raw) == null) {
        throw StateError('my-store: $key is not a number');
      }
    }
    return MyStoreModel.fromJson(store);
  }
}
