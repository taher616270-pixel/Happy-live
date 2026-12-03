import 'package:general/src/features/mall/send_mall_param.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';

abstract class BaseMallMyBagRepository {
  ResultFuture<BaseResponse<List<MallModel>>> fetchMall({required int type});
  ResultFuture<BaseResponse<String>> buyItemFromMall({
    required String id,
    required String idempotencyKey,
  });
  ResultFuture<BaseResponse<String>> sendItemFromMall({required SendMallParam param});

}
