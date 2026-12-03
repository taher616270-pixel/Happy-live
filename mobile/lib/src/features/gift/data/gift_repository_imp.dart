import 'package:general/src/features/gift/gift_send_parameter.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/gift_remote_data_source.dart';
import 'package:general/src/features/gift/data/model/gift_category_model.dart';
import 'package:general/src/features/gift/data/model/gifts_model.dart';
import 'package:general/src/features/gift/data/model/send_gift_model.dart';
import 'package:general/src/features/gift/domain/gift_repository.dart';

class GiftRepositoryImp implements GiftRepository {
  final GiftRemoteDataSource _remote;

  GiftRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<SendGiftModel>> sendGifts(GiftParameter giftParameter) {
    return execute<BaseResponse<SendGiftModel>>(() => _remote.sendGifts(giftParameter));
  }

  @override
  ResultFuture<BaseResponse<List<GiftsModel>>> fetchGifts(int type) {
    return execute<BaseResponse<List<GiftsModel>>>(
        () => _remote.fetchGifts(type));
  }

  @override
  ResultFuture<BaseResponse<List<GiftCategoryModel>>> fetchGiftCategory() {
    return execute<BaseResponse<List<GiftCategoryModel>>>(
        () => _remote.fetchGiftCategory());
  }
}
