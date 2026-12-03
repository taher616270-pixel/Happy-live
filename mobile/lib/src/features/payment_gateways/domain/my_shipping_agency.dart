import 'package:equatable/equatable.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/utils/methods.dart';

/// The shipping agency a user runs (the server's `shipping_agency` object on the user).
class MyShippingAgencyEntity extends Equatable {
  final int? id;
  final String? name;
  final String? img;

  const MyShippingAgencyEntity({
    this.id,
    this.name,
    this.img,
  });

  @override
  List<Object?> get props => [name, img, id];
}

class MyShippingAgencyModel extends MyShippingAgencyEntity {
  const MyShippingAgencyModel({super.id, super.name, super.img});

  factory MyShippingAgencyModel.fromJson(Map<String, dynamic> json) {
    return MyShippingAgencyModel(
      id: parseValue<int>(json['id'], 0),
      name: parseValue<String>(json['name'], ''),
      img: parseValue<String>(json['image'], ''),
    );
  }
}

/// `shipping_agency`: an empty object is no agency.
final shippingAgencyField = UserField<MyShippingAgencyEntity>(
  'shipping_agency',
  (raw) => raw is Map<String, dynamic> && raw.isNotEmpty ? MyShippingAgencyModel.fromJson(raw) : null,
);

extension ShippingAgencyMyDataFields on MyDataEntity {
  MyShippingAgencyEntity? get myShippingAgencyEntity => shippingAgencyField.of(extras);
}

extension ShippingAgencyUserFields on UserEntity {
  MyShippingAgencyEntity? get myShippingAgency => shippingAgencyField.of(extras);
}
