
import 'package:general/src/core/index.dart';
import '../../auth.dart';
import '../../data/model/colors_model.dart';

class FetchColorsUc extends UseCaseWithoutParams<BaseResponse<ColorsModel>> {
  final BaseAuthenticationRepository _repo;

  const FetchColorsUc(this._repo);

  @override
  ResultFuture<BaseResponse<ColorsModel>> call({bool forceRefresh = false}) async {
    return await _repo.fetchColors(forceRefresh: forceRefresh);
  }
}