import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_repository.dart';
import 'package:general/src/core/model/user_model.dart';

class FetchUserDataUseCase
    extends UseCaseWithParams<BaseResponse<UserModel>, GetUserDataParameter> {
  final UserDataRepository repository;
  FetchUserDataUseCase({required this.repository});

  @override
  ResultFuture<BaseResponse<UserModel>> call(params) =>
      repository.getUserData(params: params);
}
