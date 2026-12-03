import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/domain/entities/email_auth_params.dart';
import 'package:general/src/features/auth/domain/repository/email_auth_repository.dart';
import 'package:general/src/features/auth/data/model/login_result_model.dart';

class EmailLoginUC extends UseCaseWithParams<
    BaseResponse<LoginResultModel>, EmailCredentials> {
  final EmailAuthRepository _repo;

  const EmailLoginUC(this._repo);

  @override
  ResultFuture<BaseResponse<LoginResultModel>> call(params) =>
      _repo.login(params);
}

class EmailRegisterUC
    extends UseCaseWithParams<BaseResponse<String>, EmailCredentials> {
  final EmailAuthRepository _repo;

  const EmailRegisterUC(this._repo);

  @override
  ResultFuture<BaseResponse<String>> call(params) => _repo.register(params);
}

class EmailVerifyUC extends UseCaseWithParams<
    BaseResponse<LoginResultModel>, EmailVerifyParams> {
  final EmailAuthRepository _repo;

  const EmailVerifyUC(this._repo);

  @override
  ResultFuture<BaseResponse<LoginResultModel>> call(params) =>
      _repo.verify(params);
}

class EmailForgotUC extends UseCaseWithParams<BaseResponse<String>, String> {
  final EmailAuthRepository _repo;

  const EmailForgotUC(this._repo);

  @override
  ResultFuture<BaseResponse<String>> call(params) => _repo.forgot(params);
}

class EmailResetUC
    extends UseCaseWithParams<BaseResponse<String>, EmailResetParams> {
  final EmailAuthRepository _repo;

  const EmailResetUC(this._repo);

  @override
  ResultFuture<BaseResponse<String>> call(params) => _repo.reset(params);
}

class EmailRestoreUC extends UseCaseWithParams<
    BaseResponse<LoginResultModel>, EmailCredentials> {
  final EmailAuthRepository _repo;

  const EmailRestoreUC(this._repo);

  @override
  ResultFuture<BaseResponse<LoginResultModel>> call(params) =>
      _repo.restore(params);
}
