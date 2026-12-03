import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_use_case.dart';
import 'package:general/src/features/account_switch/data/model/my_accounts_model.dart';
import 'package:general/src/features/auth/data/model/login_result_model.dart';

import '../../../../core/base/base_response.dart';
import '../base_repo/account_switch_base_repository.dart';

class GetMyAccountsUC extends UseCaseWithoutParams<BaseResponse<MyAccountsModel>> {
  final AccountSwitchBaseRepository baseRepository;

  const GetMyAccountsUC({required this.baseRepository});

  @override
  ResultFuture<BaseResponse<MyAccountsModel>> call() {
    return baseRepository.getMyAccounts();
  }
}

class AddAccountUC
    extends UseCaseWithParams<BaseResponse<MyAccountsModel>, String> {
  final AccountSwitchBaseRepository baseRepository;

  const AddAccountUC({required this.baseRepository});

  @override
  ResultFuture<BaseResponse<MyAccountsModel>> call(params) {
    return baseRepository.addAccount(params);
  }
}

class SwitchAccountParam {
  final String key;
  final String token;

  const SwitchAccountParam({required this.key, required this.token});
}

class SwitchAccountUC extends UseCaseWithParams<
    BaseResponse<LoginResultModel>, SwitchAccountParam> {
  final AccountSwitchBaseRepository baseRepository;

  const SwitchAccountUC({required this.baseRepository});

  @override
  ResultFuture<BaseResponse<LoginResultModel>> call(params) {
    return baseRepository.switchAccount(key: params.key, token: params.token);
  }
}
