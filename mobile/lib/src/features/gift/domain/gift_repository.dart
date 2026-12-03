import 'package:general/src/features/gift/gift_send_parameter.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/model/gift_category_model.dart';
import 'package:general/src/features/gift/data/model/gifts_model.dart';
import 'package:general/src/features/gift/data/model/send_gift_model.dart';

/// What the gift feature asks the server: the catalog, the bag, and the paid
/// sends. Before the gift feature owned it these lived in the place's
/// repository. The lucky send is the lucky gifts add-on's own call.
abstract class GiftRepository {
  ResultFuture<BaseResponse<SendGiftModel>> sendGifts(GiftParameter giftParameter);

  ResultFuture<BaseResponse<List<GiftsModel>>> fetchGifts(int type);

  ResultFuture<BaseResponse<List<GiftCategoryModel>>> fetchGiftCategory();
}
