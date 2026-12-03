import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/model/my_data_model.dart';

/// `user_types`: the roles the server gave the signed-in user. 3 is a shipping agent, 6 a host who is also one.
final _rolesField = UserField<List<int>>('user_types', (raw) => raw is List ? [for (final e in raw) if (e is int) e] : null);

/// `charge_agency`: the payment gateways' own key, sent only to the owner of a charge agency. A server without the agencies feature never
/// sends `user_types`, and this key is what shows the door there.
final _agencyField = UserField<Map<String, dynamic>>.map('charge_agency', (json) => json);

abstract final class ChargeAgencyRoles {
  const ChargeAgencyRoles._();

  /// The signed-in user sells coins as an agent.
  static bool get isShippingAgent {
    final extras = MyDataModel.getInstance().extras;
    final roles = _rolesField.of(extras) ?? const <int>[];
    return roles.contains(3) || roles.contains(6) || _agencyField.of(extras) != null;
  }
}
