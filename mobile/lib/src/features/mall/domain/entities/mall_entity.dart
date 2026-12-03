import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/core/index.dart';

class MallEntity extends Equatable {
  final String? id;
  final String? name;
  final String? title;
  /// Null when the server sends no price: the store has no wallet, so the item is shown and cannot be bought.
  final int? price;
  final String? color;
  final int? expire;
  final String? image;
  final String? svg;
  final String? imageType;

  /// A registered kind's extras (StoreKinds): its category tab and its look.
  final int? categoryId;
  final ImageColorEntity? idStyle;

  /// A kind whose values are unique (#738): someone else holds this one. It is shown
  /// greyed out and cannot be bought. [availableAt] is when the holder's time
  /// ends (unix seconds); null = no known end.
  final bool owned;
  final int? availableAt;

  /// The VIP level a purchase needs (the server's `vip_level`); 0 = open to everyone.
  final int vipLevel;

  /// Held by another user right now. A held value whose end has already passed
  /// is treated as free again (the server has not swept it yet; it decides on
  /// purchase).
  bool isHeldAt(DateTime now) =>
      owned &&
      !(availableAt != null &&
          availableAt! * 1000 <= now.millisecondsSinceEpoch);

  bool get isHeld => isHeldAt(DateTime.now());

  bool get hasPrice => price != null;

  const MallEntity({
    this.id,
    this.name,
    this.title,
    this.price,
    this.color,
    this.expire,
    this.image,
    this.svg,
    this.imageType,
    this.categoryId,
    this.idStyle,
    this.owned = false,
    this.availableAt,
    this.vipLevel = 0,
  });

  @override
  List<Object?> get props => [
    id,
    name,
    title,
    price,
    color,
    expire,
    image,
    svg,
    imageType,
    categoryId,
    idStyle,
    owned,
    availableAt,
    vipLevel,
  ];
}
