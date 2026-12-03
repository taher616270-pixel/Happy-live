import '../model/delete_account_reason_model.dart';
import '../../../../core/index.dart';

abstract class BaseRemoteDataSource {
  Future<String> deleteAccount({int? reasonId, String? note});
  Future<BaseResponse<List<DeleteAccountReasonModel>>> deleteAccountReasons();

  Future<BaseResponse<String>> logOut({String? token});
}

class RemoteDataSource extends BaseRemoteDataSource {
  final DioFactory? dioFactory;

  RemoteDataSource({
    this.dioFactory,
  });

  @override
  Future<BaseResponse<String>> logOut({String? token}) async {
    const MyDataModel().clearInstance();
    // With a [token] the session may already be gone from the phone: the call goes out under the one it had.
    final response = token == null
        ? await dioFactory?.post(EndPoints.logOut)
        : await dioFactory?.postWithToken(EndPoints.logOut, token: token);

    return BaseResponse.fromJson(response?.data);
  }

  @override
  Future<String> deleteAccount({int? reasonId, String? note}) async {
    // POST (the server no longer answers GET): this destroys the account, and the reason and the
    // person's own words travel with it.
    final trimmed = note?.trim() ?? '';
    final response = await dioFactory?.post(
      EndPoints.deleteAccount,
      data: {
        if (reasonId != null) 'reason_id': reasonId,
        if (trimmed.isNotEmpty) 'note': trimmed,
      },
    );

    return response!.data['message'];
  }

  @override
  Future<BaseResponse<List<DeleteAccountReasonModel>>> deleteAccountReasons() async {
    final response = await dioFactory?.get(
      EndPoints.deleteAccountReasons,
    );
    return BaseResponse.fromJson(
      response!.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => DeleteAccountReasonModel.fromJson(element))
          .toList(),
    );
  }
}
