import 'package:general/src/components/id_look/id_look_model.dart';
import 'package:general/src/features/mall/mall.dart';


import '../../../../core/utils/methods.dart';

class MallModel extends MallEntity {
  const MallModel({
     super.id,
     super.name,
     super.title,
     super.price,
     super.color,
     super.expire,
     super.image,
     super.svg,
     required super.imageType,
     super.categoryId,
     super.idStyle,
     super.owned,
     super.availableAt,
     super.vipLevel,
  });

  factory MallModel.fromJson(Map<String, dynamic> json) {
    return MallModel(
      id: parseValue<String>(json['id'], ''),
      name: parseValue<String>(json['name'], ''),
      title: parseValue<String>(json['title'], ''),
      price: json['price'] == null ? null : parseValue<int>(json['price'], 0),
      color: parseValue<String>(json['color'], ''),
      expire: parseValue<int>(json['expire'], 0),
      image: parseValue<String>(json['image'], ''),
      svg: parseValue<String>(json['svg'], ''),
      imageType: parseValue<String>(json['image_type'], ''),
      categoryId: json['category_id'] == null
          ? null
          : parseValue<int>(json['category_id'], 0),
      idStyle: ImageColorModel.fromStyle(json['id_style']),
      owned: parseValue<bool>(json['owned'], false),
      vipLevel: parseValue<int>(json['vip_level'], 0),
      // 0 / missing / unreadable = the server knows no end.
      availableAt: parseValue<int>(json['available_at'], 0) > 0
          ? parseValue<int>(json['available_at'], 0)
          : null,
    );
  }
}
