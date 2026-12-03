import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_repository.dart';

class FetchMyDataUseCase extends UseCaseWithoutParams<BaseResponse<MyDataModel>> {
  final UserDataRepository repository;
  const FetchMyDataUseCase({required this.repository});

  @override
  ResultFuture<BaseResponse<MyDataModel>> call() => repository.getMyData();
}
