import 'package:general/src/core/base/account_deleted.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/domain/entities/email_auth_params.dart';
import 'package:general/src/features/auth/data/model/login_result_model.dart';

abstract class EmailAuthRemoteDataSource {
  Future<BaseResponse<LoginResultModel>> login(
      EmailCredentials credentials);

  Future<BaseResponse<String>> register(EmailCredentials credentials);

  Future<BaseResponse<LoginResultModel>> verify(
      EmailVerifyParams params);

  Future<BaseResponse<String>> forgot(String email);

  Future<BaseResponse<String>> reset(EmailResetParams params);

  Future<BaseResponse<LoginResultModel>> restore(EmailCredentials credentials);
}

class EmailAuthRemoteDataSourceImp implements EmailAuthRemoteDataSource {
  final DioFactory dio;

  const EmailAuthRemoteDataSourceImp({required this.dio});

  @override
  Future<BaseResponse<LoginResultModel>> login(
      EmailCredentials credentials) async {
    final response = await dio.post(EndPoints.login, data: {
      'type': 'email_pass',
      'email': normalizeEmail(credentials.email),
      'password': credentials.password,
      'device_token': await dio.ensureDeviceId(),
      'is_multi': credentials.isMulti,
    });
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => LoginResultModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<String>> register(EmailCredentials credentials) async {
    // The server refuses a sign-up with no usable X-Device-Token header, and the
    // interceptor only has the id once it was asked for (login asks via its body).
    // The header is set here from the answer itself: the interceptor sends it only for an id it cached, and a
    // failed lookup is never cached.
    final deviceId = await dio.ensureDeviceId();
    final response = await dio.post(
      EndPoints.emailRegister,
      headers: {'X-Device-Token': deviceId},
      data: {
        'email': normalizeEmail(credentials.email),
        'password': credentials.password,
      },
    );
    return BaseResponse<String>.fromJson(response.data);
  }

  @override
  Future<BaseResponse<LoginResultModel>> verify(
      EmailVerifyParams params) async {
    final response = await dio.post(EndPoints.emailVerify, data: {
      'email': normalizeEmail(params.email),
      'code': params.code.trim(),
      'password': params.password,
      'device_token': await dio.ensureDeviceId(),
    });
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => LoginResultModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<String>> forgot(String email) async {
    final response = await dio.post(EndPoints.emailForgot,
        data: {'email': normalizeEmail(email)});
    return BaseResponse<String>.fromJson(response.data);
  }

  @override
  Future<BaseResponse<String>> reset(EmailResetParams params) async {
    final response = await dio.post(EndPoints.emailReset, data: {
      'email': normalizeEmail(params.email),
      'code': params.code.trim(),
      'password': params.password,
    });
    return BaseResponse<String>.fromJson(response.data);
  }

  @override
  Future<BaseResponse<LoginResultModel>> restore(
      EmailCredentials credentials) async {
    final response = await dio.post(AccountDeletedContract.restoreUrl, data: {
      'email': normalizeEmail(credentials.email),
      'password': credentials.password,
      'device_token': await dio.ensureDeviceId(),
    });
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => LoginResultModel.fromJson(json),
    );
  }
}
