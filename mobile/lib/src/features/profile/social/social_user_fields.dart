import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/user_entity.dart';

/// `visit_time`: when this user visited the signed-in user's profile (the visitors list).
const visitTimeField = UserField<String>('visit_time', UserParsers.text);

extension SocialUserFields on UserEntity {
  String get visitTime => visitTimeField.of(extras) ?? '';
}
