import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/entities/user_entity.dart';

/// `family_price`: what creating a family costs, as the server last sent it.
const familyPriceField = UserField<String>('family_price', UserParsers.text);

/// `family_id`: the family the user belongs to (0 or absent: none).
const familyIdField = UserField<int>('family_id', UserParsers.integer);

/// `family_data`: the family the user belongs to, as the server sent it.
final familyDataField = UserField<Map<String, dynamic>>.map('family_data', (json) => json);

extension FamilyMyDataFields on MyDataEntity {
  /// Empty when the server never sent it (it may also be '0' or stale: callers
  /// treat only a positive value as a price).
  String get familyPrice => familyPriceField.of(extras) ?? '';

  int? get familyId => familyIdField.of(extras);

  /// Only a positive id is a family: the server sends 0 or null (or nothing) for none.
  bool get hasFamily => (familyId ?? 0) > 0;
}

extension FamilyUserFields on UserEntity {
  int? get familyId => familyIdField.of(extras);

  Map<String, dynamic>? get familyData => familyDataField.of(extras);
}
