import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/domain/entities/email_auth_params.dart';
import 'package:general/src/features/auth/data/model/login_result_model.dart';

abstract class EmailAuthRepository {
  ResultFuture<BaseResponse<LoginResultModel>> login(
      EmailCredentials credentials);

  ResultFuture<BaseResponse<String>> register(EmailCredentials credentials);

  ResultFuture<BaseResponse<LoginResultModel>> verify(
      EmailVerifyParams params);

  ResultFuture<BaseResponse<String>> forgot(String email);

  ResultFuture<BaseResponse<String>> reset(EmailResetParams params);

  /// Brings back an account the person deleted (see AccountDeletedContract); the sign-in is asked again after it.
  ResultFuture<BaseResponse<LoginResultModel>> restore(EmailCredentials credentials);
}
