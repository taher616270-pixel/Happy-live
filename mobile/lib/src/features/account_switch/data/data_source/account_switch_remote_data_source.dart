import 'package:general/src/features/account_switch/account_switch_end_points.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/account_switch/data/model/my_accounts_model.dart';
import 'package:general/src/features/auth/data/model/login_result_model.dart';

abstract class AccountSwitchRemoteDataSource {
  Future<BaseResponse<MyAccountsModel>> getMyAccounts();
  Future<BaseResponse<MyAccountsModel>> addAccount(String tokenNewAccount);
  Future<BaseResponse<LoginResultModel>> switchAccount({
    required String key,
    required String token,
  });
}

class AccountSwitchRemoteDataSourceImp extends AccountSwitchRemoteDataSource {
  final DioFactory? dioFactory;

  AccountSwitchRemoteDataSourceImp({this.dioFactory});

  @override
  Future<BaseResponse<MyAccountsModel>> getMyAccounts() async {
    final response = await dioFactory?.get(AccountSwitchEndPoints.myAccounts);
    return BaseResponse<MyAccountsModel>.fromJson(response?.data,
        fromJsonT: (json) => MyAccountsModel.fromJson(json));
  }

  @override
  Future<BaseResponse<MyAccountsModel>> addAccount(
      String tokenNewAccount) async {
    final response = await dioFactory?.post(
      AccountSwitchEndPoints.addAccount,
      data: {'token_new_account': tokenNewAccount},
    );
    return BaseResponse<MyAccountsModel>.fromJson(response?.data,
        fromJsonT: (json) => MyAccountsModel.fromJson(json));
  }

  @override
  Future<BaseResponse<LoginResultModel>> switchAccount({
    required String key,
    required String token,
  }) async {
    final response = await dioFactory?.post(
      AccountSwitchEndPoints.switchAccount,
      data: {'key': key, 'token': token},
    );
    return BaseResponse<LoginResultModel>.fromJson(response?.data,
        fromJsonT: (json) => LoginResultModel.fromJson(json));
  }
}
