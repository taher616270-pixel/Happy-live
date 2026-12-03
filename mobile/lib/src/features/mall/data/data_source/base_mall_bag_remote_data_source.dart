import 'package:general/src/components/idempotency_key/idempotency_key.dart';

import 'package:general/src/features/mall/send_mall_param.dart';
import 'package:general/src/features/mall/mall_end_points.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';

abstract class BaseMallMyBagRemoteDataSource {
  Future<BaseResponse<List<MallModel>>> fetchMall({required int type});
  Future<BaseResponse<String>> buyItemFromMall({
    required String id,
    required String idempotencyKey,
  });
  Future<BaseResponse<String>> sendItemFrommMall({required SendMallParam param}) ;

}

class MallMyBagRemoteDataSourceImp extends BaseMallMyBagRemoteDataSource {
  final DioFactory _dio;

  MallMyBagRemoteDataSourceImp(this._dio);

  @override
  Future<BaseResponse<List<MallModel>>> fetchMall({required type}) async {
    final response = await _dio.get(MallEndPoints.fetchMall(type));
    return BaseResponse<List<MallModel>>.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => MallModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<String>> buyItemFromMall({
    required id,
    required String idempotencyKey,
  }) async {
    // a#91 (Maryam's 2nd review): the key is generated once per tap at the Event layer (BuyItemEvent) — this data source only forwards it.
    // The buy button disables while a request is in flight (mall_tab_bar_view.dart), so a double-tap cannot fire a second request.
    final response = await _postPurchase(
      MallEndPoints.buyMall,
      {'ware_id': id},
      idempotencyKey,
    );
    return BaseResponse<String>.fromJson(response.data);
  }

  /// A purchase POST.
  Future<Response<dynamic>> _postPurchase(
    String path,
    Map<String, dynamic> query,
    String idempotencyKey,
  ) {
    return _dio.post(
      path,
      queryParameters: query,
      headers: {IdempotencyKey.header: idempotencyKey},
    );
  }

  @override
  Future<BaseResponse<String>> sendItemFrommMall({required SendMallParam param}) async{
    // a#91 (Sleem/Maryam): EnsureIdempotentCharge is already attached to
    // mall/send server-side; the app just never sent a key on it. The key
    // is minted once per tap by SendMallParam itself — forwarded as-is.
    final response = await _dio.post(
        MallEndPoints.sendMall,
        data: {"to_id": param.userId, "ware_id": param.itemId},
        headers: {IdempotencyKey.header: param.idempotencyKey},
        );
    return BaseResponse<String>.fromJson(response.data);

  }
}
