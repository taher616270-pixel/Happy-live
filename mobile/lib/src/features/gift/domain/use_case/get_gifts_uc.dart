import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/model/gifts_model.dart';
import 'package:general/src/features/gift/domain/gift_repository.dart';

class FetchGiftsUC
    extends UseCaseWithParams<BaseResponse<List<GiftsModel>>, int> {
  final GiftRepository _repo;

  FetchGiftsUC(this._repo);

  @override
  ResultFuture<BaseResponse<List<GiftsModel>>> call(int params) async {
    final result = await _repo.fetchGifts(params);
    return result;
  }
}
