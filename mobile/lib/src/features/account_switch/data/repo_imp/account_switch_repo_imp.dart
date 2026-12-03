import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/features/account_switch/data/data_source/account_switch_remote_data_source.dart';
import 'package:general/src/features/account_switch/data/model/my_accounts_model.dart';
import 'package:general/src/features/account_switch/domain/base_repo/account_switch_base_repository.dart';
import 'package:general/src/features/auth/data/model/login_result_model.dart';

class AccountSwitchRepositoryImp extends AccountSwitchBaseRepository {
  final AccountSwitchRemoteDataSource remoteDataSource;

  AccountSwitchRepositoryImp({required this.remoteDataSource});

  @override
  ResultFuture<BaseResponse<MyAccountsModel>> getMyAccounts() {
    return execute<BaseResponse<MyAccountsModel>>(
        () => remoteDataSource.getMyAccounts());
  }

  @override
  ResultFuture<BaseResponse<MyAccountsModel>> addAccount(
      String tokenNewAccount) {
    return execute<BaseResponse<MyAccountsModel>>(
        () => remoteDataSource.addAccount(tokenNewAccount));
  }

  @override
  ResultFuture<BaseResponse<LoginResultModel>> switchAccount({
    required String key,
    required String token,
  }) {
    return execute<BaseResponse<LoginResultModel>>(
        () => remoteDataSource.switchAccount(key: key, token: token));
  }
}
