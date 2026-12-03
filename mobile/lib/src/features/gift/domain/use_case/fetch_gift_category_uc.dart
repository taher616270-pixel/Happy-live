import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/model/gift_category_model.dart';
import 'package:general/src/features/gift/domain/gift_repository.dart';

class FetchGiftCategoryUC
    extends UseCaseWithoutParams<BaseResponse<List<GiftCategoryModel>>> {
  final GiftRepository _repo;

  const FetchGiftCategoryUC(this._repo);

  @override
  ResultFuture<BaseResponse<List<GiftCategoryModel>>> call() async {
    final result = await _repo.fetchGiftCategory();
    return result;
  }
}
