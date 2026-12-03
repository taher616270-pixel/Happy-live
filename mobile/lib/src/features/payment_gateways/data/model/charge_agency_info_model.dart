import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/charge_agency.dart';

import 'package:general/src/features/payment_gateways/data/model/agency_payment_method_model.dart';

class ChargeAgencyInfoModel extends ChargeAgencyInfoEntity {
  const ChargeAgencyInfoModel({
    super.id,
    super.name,
    super.notice,
    super.status,
    super.usd,
    super.coins,
    super.phone,
    super.url,
    super.img,
    super.contents,
    super.owner,
    super.isFrozen,
    super.frozenMessage,
    super.paymentMethods,
  });

  factory ChargeAgencyInfoModel.fromJson(Map<String, dynamic> json) {
    return ChargeAgencyInfoModel(
        id: parseValue<int>(json['id'], 0),
        name: parseValue<String>(json['name'], ''),
        notice: parseValue<String>(json['notice'], ''),
        status: parseValue<int>(json['status'], 0),
        usd: parseValue<double>(json['salaryTransfer'], 0.0),
        coins: parseValue<int>(json['coins'], 0),
        phone: parseValue<String>(json['phone'], ''),
        url: parseValue<String>(json['url'], ''),
        img: parseValue<String>(json['img'], ''),
        contents: parseValue<String>(json['contents'], ''),
        paymentMethods: AgencyPaymentMethodModel.listFrom(json['payment_methods']),
        owner: json['owner'] is Map<String, dynamic> ? OwnerModel.fromJson(json['owner']) : null,
        isFrozen: json['is_frozen'] == true || json['is_frozen'] == 1,
        frozenMessage: json['frozen_message'] is String ? json['frozen_message'] as String : null);
  }
}

class OwnerModel extends OwnerEntity {
  const OwnerModel({
    super.id,
    super.name,
    super.image,
    super.uid,
    super.hasColorName,
  });

  factory OwnerModel.fromJson(Map<String, dynamic> json) {
    return OwnerModel(
      id: parseValue<int>(json['id'], 0),
      name: parseValue<String>(json['name'], ''),
      image: parseValue<String>(json['profile'] is Map<String, dynamic> ? json['profile']['image'] : null, ''),
      uid: parseValue<String>(json['uid'], ''),
      hasColorName: parseValue<bool>(json['has_color_name'], false),
    );
  }
}
