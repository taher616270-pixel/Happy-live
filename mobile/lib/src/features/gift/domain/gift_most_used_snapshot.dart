import 'package:general/src/features/gift/domain/entities/gifts_entity.dart';

/// JSON snapshot of a gift for the on-device "Most Used" store. Keys mirror
/// `GiftsModel.fromJson` so an entry round-trips through the model without a
/// second parser. In the base because both the gift sender and the place's
/// lucky-gift banner write it.
extension GiftMostUsedSnapshot on GiftsEntity {
  Map<String, dynamic> toMostUsedJson() => {
        'id': id,
        'name': name,
        'type': type,
        'vip_level': vipLevel,
        'price': price,
        'img': img,
        'show_img': showImg,
        'show_img2': showImg2,
        'expire': expiry,
        'quantity': quantity,
        'image_type': giftType,
      };
}
