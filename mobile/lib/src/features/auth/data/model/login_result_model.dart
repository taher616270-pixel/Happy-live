import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/domain/entities/login_result_entity.dart';

class LoginResultModel extends LoginResultEntity {
  const LoginResultModel({
    required super.id,
    required super.isFirst,
    required super.authToken,
  });

  factory LoginResultModel.fromJson(Map<String, dynamic> json) {
    return LoginResultModel(
      id: parseValue<int>(json['id'], 0),
      isFirst: parseValue<bool>(json['is_first'], false),
      authToken: parseValue<String>(json['auth_token'], ''),
    );
  }
}
