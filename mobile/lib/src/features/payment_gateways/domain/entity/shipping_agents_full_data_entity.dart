import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:equatable/equatable.dart';
import 'package:general/src/features/payment_gateways/domain/entity/agency_payment_method_entity.dart';
import 'package:general/src/features/auth/auth.dart';

class ShippingAgentsFullDataEntity extends Equatable {
  final int? id;
  final int? ownerId;
  final String? name;
  final String? ownerName;
  final String? ownerImage;
  final String? phone;
  final String? image;
  final String? uid;
  final List<AgencyPaymentMethodEntity> paymentMethods;
  final String? frame;
  final int? frameId;
  final int? level;
  final int? vip;
  final int? chargeCount;
  final String? idImage;
  final String? specialId;
  final int? status;
  final ImageColorEntity? imageColorEntity;

  const ShippingAgentsFullDataEntity({
    this.id,
    this.ownerId,
    this.ownerName,
    this.ownerImage,
    this.name,
    this.phone,
    this.image,
    this.uid,
    this.paymentMethods = const [],
    this.frame,
    this.frameId,
    this.level,
    this.vip,
    this.chargeCount,
    this.idImage,
    this.specialId,
    this.status,
    this.imageColorEntity,
  });

  @override
  List<Object?> get props => [
        id,
        ownerId,
        name,
        phone,
        image,
        uid,
        paymentMethods,
        frame,
        frameId,
        level,
        vip,
        chargeCount,
        idImage,
        specialId,
        status,
        imageColorEntity
      ];

  ShippingAgentsFullDataEntity copyWith({
    int? id,
    String? name,
    String? phone,
    String? image,
    String? uid,
    List<AgencyPaymentMethodEntity>? paymentMethods,
    String? frame,
    int? frameId,
    int? level,
    int? vip,
    int? chargeCount,
    String? idImage,
    int? status,
    String? specialId,
  }) {
    return ShippingAgentsFullDataEntity(
      id: id ?? this.id,
      name: name ?? this.name,
      phone: phone ?? this.phone,
      image: image ?? this.image,
      uid: uid ?? this.uid,
      paymentMethods: paymentMethods ?? this.paymentMethods,
      frame: frame ?? this.frame,
      frameId: frameId ?? this.frameId,
      level: level ?? this.level,
      vip: vip ?? this.vip,
      chargeCount: chargeCount ?? this.chargeCount,
      idImage: idImage ?? this.idImage,
      status: status ?? this.status,
      specialId: specialId ?? this.specialId,
    );
  }
}
