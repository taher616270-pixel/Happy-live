import 'package:equatable/equatable.dart';

/// The colours the server sends with a VIP level (`bg_color`, `gold_color`, `gold_light_color`, '#RRGGBB' or '').
class VipLevelColors extends Equatable {
  final String background;
  final String gold;
  final String goldLight;

  const VipLevelColors({this.background = '', this.gold = '', this.goldLight = ''});

  factory VipLevelColors.fromJson(Map<String, dynamic> json) {
    String text(Object? value) => value is String ? value : '';
    return VipLevelColors(
      background: text(json['bg_color']),
      gold: text(json['gold_color']),
      goldLight: text(json['gold_light_color']),
    );
  }

  @override
  List<Object?> get props => [background, gold, goldLight];
}

class VipCenterEntity extends Equatable {
  final int? id;
  final int? level;
  final String? name;
  final String? img1;
  final String? color;
  final String? colorName;
  final int? price;
  final int? expire;
  final int? targetId;
  final bool? isUsed;
  final bool? isBuy;
  final bool? isUploadGif;
  final List<PrivilegsEntity>? privilgesData;
  final VipLevelColors colors;

  VipCenterEntity copyWith({
    bool? isUsed,
  }) {
    return VipCenterEntity(
      isUsed: isUsed ?? this.isUsed,
      id: id,
      level: level,
      name: name,
      img1: img1,
      price: price,
      expire: expire,
      targetId: targetId,
      isBuy: isBuy,
      isUploadGif: isUploadGif,
      color: color,
      colorName: colorName,
      colors: colors,
    );
  }

  const VipCenterEntity({
    this.id,
    this.level,
    this.isUsed,
    this.isBuy,
    this.isUploadGif,
    this.name,
    this.img1,
    this.price,
    this.expire,
    this.privilgesData,
    this.targetId,
    this.color,
    this.colorName,
    this.colors = const VipLevelColors(),
  });

  @override
  List<Object?> get props => [
        id,
        level,
        name,
        isBuy,
        isUploadGif,
        isUsed,
        img1,
        price,
        expire,
        targetId,
        privilgesData,
        color,
        colorName,
        colors,
      ];
}

class PrivilegsEntity extends Equatable {
  final int id;
  final String name;
  final String title;
  final String img1;
  final String img2;
  final bool active;
  final PrivilegEntity? privileg;

  const PrivilegsEntity({
    required this.id,
    required this.name,
    required this.title,
    required this.img1,
    required this.img2,
    required this.active,
    this.privileg,
  });

  @override
  List<Object?> get props => [id, name, title, img1, img2, active, privileg];
}

class PrivilegEntity extends Equatable {
  final int? id;
  final String? name;
  final String? title;
  final String? image;
  final String? imageType;
  final String? svg;

  const PrivilegEntity(
      {this.id, this.name, this.title, this.image, this.imageType, this.svg});

  @override
  List<Object?> get props => [id, name, title, image, imageType, svg];
}
