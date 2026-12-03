import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';
import 'package:general/src/features/mall/bag_params.dart';

class SendFromBagUseCase extends  UseCaseWithParams<BaseResponse<String>, SendBagParam> {
  final BaseBagRepository repository;


  SendFromBagUseCase({required this.repository});

  @override
  ResultFuture<BaseResponse<String>> call(SendBagParam params) {
    return repository.sendItemFromBag(param: params);
  }

}