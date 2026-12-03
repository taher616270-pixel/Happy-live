import 'package:general/src/features/mall/mall_end_points.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/network/time_zone_header.dart';
import 'package:general/src/features/mall/data/model/user_intro_model.dart';
import 'package:general/src/features/mall/data/model/vip_frames_model.dart';
import 'package:general/src/features/mall/data/model/wabbles_model.dart';
import 'package:general/src/features/mall/mall.dart';
import 'package:general/src/features/mall/bag_params.dart';
import 'package:general/src/features/mall/bag_item_parameters.dart';

abstract class BaseBagRemoteDataSource {
  Future<BaseResponse<List<MyBagModel>>> fetchMyBag({required String type});
  Future<BaseResponse<int>> usedMyBagItem({required UseUnUseBagItemParam param});
  Future<BaseResponse<int>> unUsedBagItem({required UseUnUseBagItemParam param});
  Future<BaseResponse<String>> sendItemFromBag({required SendBagParam param});
  Future<BaseResponse<List<UserIntroModel>>> getUserIntro({required String userId});
  Future<BaseResponse<List<VipFramesModel>>> getVipFrames();
  Future<List<WabblesModel>> getWabbles();
}

class BagRemoteDataSourceImp extends BaseBagRemoteDataSource {
  final DioFactory _dio;

  /// Putting an item on / taking it off failed on the server for a reason the
  /// UI only shows as a toast (a Un use that "did nothing", app#141):
  /// record the status, the request and the start of the body as a non-fatal so
  /// the next failure explains itself. Rethrows: behaviour is unchanged.
  Future<T> _recordWearFailure<T>(
    String operation,
    UseUnUseBagItemParam param,
    Future<T> Function() call,
  ) async {
    try {
      return await call();
    } on DioException catch (e, stack) {
      final body = '${e.response?.data}';
      Methods.recordNonFatal(
        e,
        stack,
        reason: 'bag $operation failed: status=${e.response?.statusCode} '
            'type=${param.type} item=${param.itemId} '
            'body=${body.length > 300 ? body.substring(0, 300) : body}',
      );
      rethrow;
    }
  }

  BagRemoteDataSourceImp(this._dio);

  @override
  Future<BaseResponse<List<MyBagModel>>> fetchMyBag({required type}) async {
    final response = await _dio.get(
      MallEndPoints.fetchMyBag(type),
      headers: {'tz': timeZoneHeaderValue()},
    );
    return BaseResponse<List<MyBagModel>>.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => MyBagModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<int>> usedMyBagItem({required UseUnUseBagItemParam param}) async {
    final response = await _recordWearFailure(
      'use',
      param,
      () => _dio.post(
        MallEndPoints.usedMyBagItem,
        queryParameters: {'item_id': param.itemId, 'type': param.type},
      ),
    );
    return BaseResponse<int>.fromJson(response.data);
  }

  @override
  Future<BaseResponse<int>> unUsedBagItem({required UseUnUseBagItemParam param}) async {
    final response = await _recordWearFailure(
      'takeOff',
      param,
      () => _dio.post(
        MallEndPoints.unUsedMyBagItem,
        queryParameters: {
          'item_id': param.itemId.toString(),
          'type': param.type
        },
      ),
    );
    return BaseResponse<int>.fromJson(response.data);
  }

  @override
  Future<BaseResponse<String>> sendItemFromBag({required SendBagParam param}) async {
    final response = await _dio.post(
      MallEndPoints.sendBagItem,
      data: {"to_user_id": param.userId, "pack_id": param.itemId, "target_id": param.targetId},
    );
    return BaseResponse<String>.fromJson(response.data);
  }

  @override
  Future<BaseResponse<List<UserIntroModel>>> getUserIntro(
      {required String userId}) async {
    final response = await _dio.get(MallEndPoints.getUserIntro(userId));
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => UserIntroModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<List<VipFramesModel>>> getVipFrames() async {
    final response = await _dio.get(MallEndPoints.profileFrameWares);

    return BaseResponse<List<VipFramesModel>>.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => VipFramesModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<List<WabblesModel>> getWabbles() async {
    final response = await _dio.get(MallEndPoints.getWabbles);

    return (response.data['data'] as List<dynamic>)
        .map((element) => WabblesModel.fromJson(element))
        .toList();
  }
}
