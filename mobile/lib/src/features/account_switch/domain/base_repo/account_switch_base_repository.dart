import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/features/account_switch/data/model/my_accounts_model.dart';
import 'package:general/src/features/auth/data/model/login_result_model.dart';

abstract class AccountSwitchBaseRepository {
  ResultFuture<BaseResponse<MyAccountsModel>> getMyAccounts();
  ResultFuture<BaseResponse<MyAccountsModel>> addAccount(
      String tokenNewAccount);
  ResultFuture<BaseResponse<LoginResultModel>> switchAccount({
    required String key,
    required String token,
  });
}
