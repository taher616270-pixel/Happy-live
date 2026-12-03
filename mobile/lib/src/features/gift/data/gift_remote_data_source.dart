import 'package:general/src/components/idempotency_key/idempotency_key.dart';
import 'package:general/src/features/gift/gift_send_parameter.dart';
import 'package:general/src/features/gift/gift_end_points.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/model/gift_category_model.dart';
import 'package:general/src/features/gift/data/model/gifts_model.dart';
import 'package:general/src/features/gift/data/model/send_gift_model.dart';

abstract class GiftRemoteDataSource {
  Future<BaseResponse<SendGiftModel>> sendGifts(GiftParameter params);

  Future<BaseResponse<List<GiftsModel>>> fetchGifts(int type);

  Future<BaseResponse<List<GiftCategoryModel>>> fetchGiftCategory();
}

/// The gift calls, moved word for word from the first data source: the same
/// endpoints, bodies, idempotency headers and cache durations.
class GiftRemoteDataSourceImp implements GiftRemoteDataSource {
  final DioFactory _dio;

  GiftRemoteDataSourceImp(this._dio);

  @override
  Future<BaseResponse<SendGiftModel>> sendGifts(GiftParameter params) async {
    String toUid = params.toUid;
    List<String> uniqueList = toUid.split(',').toSet().toList();
    String uniqueToUid = uniqueList.join(',');
    final atPlace = params.place;
    final body = {
      if (atPlace != null) 'place': atPlace,
      'place_id': params.placeId,
      'id': params.id,
      'toUid': uniqueToUid,
      'num': params.num,
      if (atPlace == null) 'to_zego': params.broadcast,
      'type': params.giftType,
      if (atPlace == null && params.destination != null) 'target': params.destination,
    };
    // a#91 (Sleem/Maryam's 2nd review): gifts/send already carries
    // EnsureIdempotentCharge server-side; the app just never sent a key.
    // GiftParameter mints a fresh key per send (never derived from
    // place/gift/recipient/count) — gifts are sent repeatedly ON PURPOSE, so
    // deduping by "same shape" would silently drop a deliberate combo.
    final response = await _dio.post(
      atPlace == null ? GiftEndPoints.sendGift : GiftEndPoints.sendAtPlace,
      data: body,
      headers: {IdempotencyKey.header: params.nonce!},
    );

    final result = SendGiftModel.fromJson(response.data);

    return BaseResponse.fromJson(response.data, fromJsonT: (json) => result);
  }

  @override
  Future<BaseResponse<List<GiftsModel>>> fetchGifts(int type) async {
    // Cache ONLY the static gift catalog (positive category type). Types -1 and
    // 11 are the per-user bag/backpack: owned gifts with MUTABLE quantity that
    // changes on send/receive, so they must never be cached (pass no
    // cacheDuration -> falls to the global noCache default).
    final response = await _dio.get(
      GiftEndPoints.getGifts(type),
      cacheDuration:
          (type > 0 && type != 11) ? const Duration(minutes: 30) : null,
    );

    final giftsModelList = BaseResponse<List<GiftsModel>>.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>).map((element) {
        return GiftsModel.fromJson(element);
      }).toList(),
    );

    return Future.value(giftsModelList);
  }

  @override
  Future<BaseResponse<List<GiftCategoryModel>>> fetchGiftCategory() async {
    final response = await _dio.get(GiftEndPoints.giftCategory);
    return BaseResponse<List<GiftCategoryModel>>.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => GiftCategoryModel.fromJson(element))
          .toList(),
    );
  }
}
