import 'package:general/src/features/mall/data/model/wabbles_model.dart';
import 'package:general/src/features/mall/domain/repository/bag_repository.dart';
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_use_case.dart';

class GetWabblesUc extends UseCaseWithoutParams<List<WabblesModel>> {
  final BaseBagRepository _repo;

  GetWabblesUc(this._repo);

  @override
  ResultFuture<List<WabblesModel>> call() async {
    final result = await _repo.getWabbles();
    return result;
  }
}
