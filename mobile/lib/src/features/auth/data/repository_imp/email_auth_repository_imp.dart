import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/data/data_source/email_auth_remote_data_source.dart';
import 'package:general/src/features/auth/domain/entities/email_auth_params.dart';
import 'package:general/src/features/auth/domain/repository/email_auth_repository.dart';
import 'package:general/src/features/auth/data/model/login_result_model.dart';

class EmailAuthRepositoryImp implements EmailAuthRepository {
  final EmailAuthRemoteDataSource _remote;

  const EmailAuthRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<LoginResultModel>> login(
          EmailCredentials credentials) =>
      execute(() => _remote.login(credentials));

  @override
  ResultFuture<BaseResponse<String>> register(EmailCredentials credentials) =>
      execute(() => _remote.register(credentials));

  @override
  ResultFuture<BaseResponse<LoginResultModel>> verify(
          EmailVerifyParams params) =>
      execute(() => _remote.verify(params));

  @override
  ResultFuture<BaseResponse<String>> forgot(String email) =>
      execute(() => _remote.forgot(email));

  @override
  ResultFuture<BaseResponse<String>> reset(EmailResetParams params) =>
      execute(() => _remote.reset(params));

  @override
  ResultFuture<BaseResponse<LoginResultModel>> restore(EmailCredentials credentials) =>
      execute(() => _remote.restore(credentials));
}
