import 'package:general/src/features/gift/gift_send_parameter.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/model/send_gift_model.dart';
import 'package:general/src/features/gift/domain/gift_repository.dart';

class SendGiftUC extends UseCaseWithParams<BaseResponse<SendGiftModel>, GiftParameter> {
  final GiftRepository _repo;

  SendGiftUC(this._repo);

  @override
  ResultFuture<BaseResponse<SendGiftModel>> call(GiftParameter params) async {
    final result = await _repo.sendGifts(params);
    return result;
  }
}
