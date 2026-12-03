import 'package:general/src/components/id_look/id_look_model.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/data/model/agency_payment_method_model.dart';
import 'package:general/src/features/payment_gateways/charge_agency.dart';

class ShippingAgentsFullDataModel extends ShippingAgentsFullDataEntity {
  const ShippingAgentsFullDataModel({
    super.id,
    super.ownerId,
    super.ownerImage,
    super.ownerName,
    super.name,
    super.phone,
    super.image,
    super.uid,
    super.paymentMethods,
    super.frame,
    super.frameId,
    super.level,
    super.vip,
    super.chargeCount,
    super.idImage,
    super.specialId,
    super.imageColorEntity,
    super.status,
  });

  factory ShippingAgentsFullDataModel.fromJson(Map<String, dynamic> json) {
    return ShippingAgentsFullDataModel(
      id:  parseValue<int>(json['agency_id'],0),
      ownerId: parseValue<int>(json['id'],0),
      name: parseValue<String>(json['name'],'') ,
      phone: parseValue<String>(json['phone'],'') ,
      image: parseValue<String>(json['image'],'') ,
      uid: parseValue<String>(json['uid'] ,''),
      paymentMethods: AgencyPaymentMethodModel.listFrom(json['payment_methods']),
      frame:parseValue<String>(json['frame'],'') ,
      frameId: parseValue<int>(json['frame_id'],0)  ,
      level:parseValue<int>(json['level'] ,0) ,
      vip: parseValue<int>(json['vip'],0) ,
      chargeCount: parseValue<int>(json['charge_count'],0) ,
      idImage: parseValue<String>(json['id_image'],'') ,
      specialId: parseValue<String>(json['special_ware_id'],''),
      ownerImage: parseValue<String>(json['owner_image'],''),
      ownerName: parseValue<String>(json['owner_name'],''),
      status: parseValue<int>(json['status'],0),
      imageColorEntity: ImageColorModel.fromPayload(json),
    );
  }

  /// The agent as another feature hands it over through the ShippingAgentCards port (plain keys, `id` = the agency,
  /// `owner_id` = its owner). A missing key reads as absent.
  factory ShippingAgentsFullDataModel.fromMap(Map<String, dynamic> map) {
    return ShippingAgentsFullDataModel(
      id: parseValue<int>(map['id'], 0),
      ownerId: parseValue<int>(map['owner_id'], 0),
      ownerImage: parseValue<String>(map['owner_image'], ''),
      ownerName: parseValue<String>(map['owner_name'], ''),
      name: parseValue<String>(map['name'], ''),
      phone: parseValue<String>(map['phone'], ''),
      image: parseValue<String>(map['image'], ''),
      uid: parseValue<String>(map['uid'], ''),
      paymentMethods: AgencyPaymentMethodModel.listFrom(map['payment_methods']),
      frame: parseValue<String>(map['frame'], ''),
      frameId: parseValue<int>(map['frame_id'], 0),
      level: parseValue<int>(map['level'], 0),
      vip: parseValue<int>(map['vip'], 0),
      chargeCount: parseValue<int>(map['charge_count'], 0),
      idImage: '',
      specialId: '',
    );
  }

}
