import 'package:general/src/features/mall/send_mall_param.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';

class MallMyBagRepositoryImp extends BaseMallMyBagRepository {
  final BaseMallMyBagRemoteDataSource _remote;
  MallMyBagRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<String>> buyItemFromMall({
    required id,
    required String idempotencyKey,
  }) {
    return execute<BaseResponse<String>>(() =>
        _remote.buyItemFromMall(id: id, idempotencyKey: idempotencyKey));
  }

  @override
  ResultFuture<BaseResponse<List<MallModel>>> fetchMall({required type}) {
    return execute<BaseResponse<List<MallModel>>>(
        () => _remote.fetchMall(type: type));
  }

  @override
  ResultFuture<BaseResponse<String>> sendItemFromMall({required SendMallParam param}) {
    return execute<BaseResponse<String>>(()=>_remote.sendItemFrommMall(param :param));
  }
}
