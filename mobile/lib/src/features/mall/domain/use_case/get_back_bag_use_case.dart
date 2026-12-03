import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';
class GetBackBagUseCase
    extends UseCaseWithParams<BaseResponse<List<MyBagModel>>, String> {
  final BaseBagRepository repository;
  const GetBackBagUseCase({required this.repository});
  @override
  ResultFuture<BaseResponse<List<MyBagModel>>> call(params) async {
    return await repository.fetchMyBag(type: params);
  }
}
