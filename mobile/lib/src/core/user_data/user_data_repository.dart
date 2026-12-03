import 'package:general/src/core/index.dart';
import 'package:general/src/core/model/user_model.dart';

/// The signed-in user's own data and any other user's card, from the server.
abstract class UserDataRepository {
  ResultFuture<BaseResponse<MyDataModel>> getMyData();
  ResultFuture<BaseResponse<UserModel>> getUserData(
      {required GetUserDataParameter params});
}

class UserDataRepositoryImp extends UserDataRepository {
  UserDataRepositoryImp({required this.dioFactory});

  final DioFactory dioFactory;

  @override
  ResultFuture<BaseResponse<MyDataModel>> getMyData() {
    return execute<BaseResponse<MyDataModel>>(() async {
      final response = await dioFactory.get(EndPoints.getMyDataUrl);
      return BaseResponse<MyDataModel>.fromJson(response.data,
          fromJsonT: (json) => MyDataModel.fromJson(response.data['data']));
    });
  }

  @override
  ResultFuture<BaseResponse<UserModel>> getUserData(
      {required GetUserDataParameter params}) {
    return execute<BaseResponse<UserModel>>(() async {
      final response = await dioFactory.get(
        EndPoints.getUserData(userId: params.userId, query: params.query),
      );
      return BaseResponse.fromJson(response.data, fromJsonT: (json) {
        return UserModel.fromJson(response.data['data']);
      });
    });
  }
}
