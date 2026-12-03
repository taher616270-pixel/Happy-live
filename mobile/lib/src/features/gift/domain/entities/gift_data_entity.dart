class GiftDataEntity {
  final String giftImg;
  final String placeGiftsPrice;
  final bool? isFamousGift;
  final String type;

  const GiftDataEntity({
    required this.giftImg,
    required this.placeGiftsPrice,
    required this.type,
    this.isFamousGift,
  });

  // copyWith method for the entity
  GiftDataEntity copyWith({
    String? giftImg,
    String? placeGiftsPrice,
    bool? isFamousGift,
    String? type,
  }) {
    return GiftDataEntity(
      giftImg: giftImg ?? this.giftImg,
      placeGiftsPrice: placeGiftsPrice ?? this.placeGiftsPrice,
      type: type ?? this.type,
      isFamousGift: isFamousGift ?? this.isFamousGift,
    );
  }
}