import 'package:general/src/features/gift/domain/entities/gift_badge.dart';
import 'package:general/src/features/gift/domain/entities/gifts_entity.dart';

import 'package:general/src/core/utils/methods.dart';

class GiftsModel extends GiftsEntity {
  const GiftsModel({
    required super.id,
    required super.name,
    required super.type,
    required super.img,
    required super.showImg,
    required super.price,
    required super.showImg2,
    required super.vipLevel,
    required super.giftType,
    required super.expiry,
    required super.quantity,
    required super.isMusic,
    super.badges,
  });

  /// This gift as the box lists it now: the on-device «most used» copy was saved when the gift was sent, so the level it asks for and the
  /// badges features put on it are read again from the catalogue entry of the same id (the copy's own values stay when the catalogue has none).
  GiftsModel withCatalogEntry(GiftsEntity? current) => current == null
      ? this
      : GiftsModel(
          id: id,
          name: name,
          type: type,
          img: img,
          showImg: showImg,
          price: price,
          showImg2: showImg2,
          vipLevel: current.vipLevel,
          giftType: giftType,
          expiry: expiry,
          quantity: quantity,
          isMusic: isMusic,
          badges: current.badges,
        );

  factory GiftsModel.fromJson(Map<String, dynamic> json) {
    return GiftsModel(
      id: parseValue<int>(json['id'], 0),
      name: parseValue<String>(json['name'], 'no_name'),
      type: parseValue<String>(json['type'], ''),
      vipLevel: parseValue<int>(json['vip_level'], 0),
      price: parseValue<int>(json['price'], 0),
      img: parseValue<String>(json['img'], ''),
      showImg: parseValue<String>(json['show_img'], ''),
      showImg2: parseValue<String>(json['show_img2'], ''),
      expiry: parseValue<int>(json['expire'], 0),
      quantity: parseValue<int>(json['quantity'], 0),
      giftType: parseValue<String>(json['image_type'], ''),
      isMusic: parseValue<int>(json['music_gift'], 0),
      badges: GiftBadge.listFrom(json['badges']),
    );
  }
}
