import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/model/my_data_model.dart';

/// `user_types`: the roles the server gave the signed-in user (1 host, 2 hosts agent, 6 host and shipping agent).
final userTypesField = UserField<List<int>>('user_types', (raw) => raw is List ? [for (final e in raw) if (e is int) e] : null);

abstract final class AgencyRoles {
  const AgencyRoles._();

  /// The signed-in user holds role [type].
  static bool has(int type) => userTypesField.of(MyDataModel.getInstance().extras)?.contains(type) ?? false;
}
