import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';
import 'package:general/src/features/mall/bag_item_parameters.dart';

class UnUseBagItemUseCase extends UseCaseWithParams<BaseResponse<int>,UseUnUseBagItemParam> {

  final BaseBagRepository repository;
  const UnUseBagItemUseCase({required this.repository});


  @override
  ResultFuture<BaseResponse<int>> call(UseUnUseBagItemParam params) {
return  repository.unUsedBagItem(param: params);
  }
}

class UseBagItemUseCase extends UseCaseWithParams<BaseResponse<int>,UseUnUseBagItemParam> {

 final BaseBagRepository repository;

 const UseBagItemUseCase({required this.repository});


  @override
  ResultFuture<BaseResponse<int>> call(UseUnUseBagItemParam params) {
return  repository.usedMyBagItem(param: params);
  }
}
