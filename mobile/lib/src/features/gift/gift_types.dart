// The gift feature's own kinds, kept next to the gift code.

enum ShowGiftType { svga, mp4, alpha, vap, image }

enum TypeCandy { non, luckyCandy, normalCandy }

class TypeGift {
  final String value;

  const TypeGift._(this.value);

  static const normal = TypeGift._('normal');
  static const lucky = TypeGift._('lucky_gift');
  static const spical = TypeGift._('spical_gift');
  static const famous = TypeGift._('famous');
  static const country = TypeGift._('country');
  static const event = TypeGift._('event');
  static const bag = TypeGift._('bag');

  static TypeGift fromString(String type) {
    switch (type) {
      case 'normal':
        return normal;
      case 'lucky_gift':
        return lucky;
      case 'spical_gift':
        return spical;
      case 'famous':
        return famous;
      case 'country':
        return country;
      case 'event':
        return event;
      case 'bag':
        return bag;
      default:
        return TypeGift._(type);
    }
  }

  @override
  String toString() => value;

  @override
  bool operator ==(Object other) => other is TypeGift && other.value == value;

  @override
  int get hashCode => value.hashCode;
}
