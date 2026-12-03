import 'package:equatable/equatable.dart';
import 'package:general/src/features/payment_gateways/domain/entity/agency_payment_method_entity.dart';
import 'package:general/src/features/auth/auth.dart';


class ChargeAgencyInfoEntity extends Equatable {
  final int? id;
  final String? name;
  final String? notice;
  final int? status;
  final double? usd;
  final int? coins;
  final String? phone;
  final String? url;
  final String? img;
  final String? contents;
  /// The agent own payment methods (a free name and a picture): the owner edits them, a user who buys from him reads them.
  final List<AgencyPaymentMethodEntity> paymentMethods;
  final OwnerEntity? owner;

  /// Only the owner's own block carries these (get-info): a frozen agency can neither transfer nor buy balance.
  final bool isFrozen;
  final String? frozenMessage;

  const ChargeAgencyInfoEntity({
    this.id,
    this.name,
    this.notice,
    this.status,
    this.usd,
    this.coins,
    this.phone,
    this.url,
    this.img,
    this.contents,
    this.paymentMethods = const [],
    this.owner,
    this.isFrozen = false,
    this.frozenMessage,
  });

  @override
  List<Object?> get props => [
    id,
    name,
    notice,
    status,
    usd,
    coins,
    phone,
    url,
    img,
    contents,
    paymentMethods,
    owner,
    isFrozen,
    frozenMessage,
  ];

  ChargeAgencyInfoEntity copyWith({
    int? id,
    String? name,
    String? notice,
    int? status,
    double? usd,
    int? coins,
    String? phone,
    String? url,
    String? img,
    String? contents,
    List<AgencyPaymentMethodEntity>? paymentMethods,
    bool? isFrozen,
    String? frozenMessage,
  }) {
    return ChargeAgencyInfoEntity(
      id: id ?? this.id,
      name: name ?? this.name,
      notice: notice ?? this.notice,
      status: status ?? this.status,
      usd: usd ?? this.usd,
      coins: coins ?? this.coins,
      phone: phone ?? this.phone,
      url: url ?? this.url,
      img: img ?? this.img,
      contents: contents ?? this.contents,
      paymentMethods: paymentMethods ?? this.paymentMethods,
      owner: owner,
      isFrozen: isFrozen ?? this.isFrozen,
      frozenMessage: frozenMessage ?? this.frozenMessage,
    );
  }
}


class OwnerEntity extends Equatable {
  final int? id;
  final String? name;
  final String? uid;
  final String? image;
  final bool? hasColorName;

  const OwnerEntity({
    this.id,
    this.name,
    this.uid,
    this.image,
    this.hasColorName,
  });

  @override
  List<Object?> get props => [id, name, image, uid,hasColorName];


}

