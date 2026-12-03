import 'package:equatable/equatable.dart';
import 'package:general/src/features/gift/domain/entities/gift_badge.dart';

class GiftsEntity extends Equatable {
  final int? id;
  final String? name;
  final String? type;
  final String? img;
  final String? showImg;
  final String? showImg2;
  final String? giftType;
  final int? isMusic;
  final int? price;
  final int? vipLevel;
  final int? expiry;
  final int? quantity;

  /// What features put on this gift (an event's name); empty for most gifts.
  final List<GiftBadge> badges;

  const GiftsEntity({
    this.id,
    this.name,
    this.type,
    this.img,
    this.showImg,
    this.price,
    this.showImg2,
    this.vipLevel,
    this.giftType,
    this.expiry,
    this.quantity,
    this.isMusic,
    this.badges = const [],
  });

  @override
  List<Object?> get props =>
      [
        id,
        name,
        type,
        img, isMusic,
        showImg,
        showImg2,
        price,
        vipLevel,
        giftType,
        quantity,
        expiry,
        badges,
      ];
}


