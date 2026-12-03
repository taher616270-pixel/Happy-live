import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/domain/entity/agency_payment_method_entity.dart';

class AgencyPaymentMethodModel extends AgencyPaymentMethodEntity {
  const AgencyPaymentMethodModel({required super.id, required super.name, required super.image, super.sort});

  factory AgencyPaymentMethodModel.fromJson(Map<String, dynamic> json) => AgencyPaymentMethodModel(
        id: parseValue<int>(json['id'], 0),
        name: parseValue<String>(json['name'], ''),
        image: parseValue<String>(json['image'], ''),
        sort: parseValue<int>(json['sort'], 0),
      );

  /// The list a card or the methods endpoints carry (absent or malformed = none).
  static List<AgencyPaymentMethodModel> listFrom(dynamic value) =>
      value is List ? value.whereType<Map<String, dynamic>>().map(AgencyPaymentMethodModel.fromJson).toList() : const [];
}
