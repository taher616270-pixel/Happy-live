import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/core/index.dart';

class ImageColorModel extends ImageColorEntity {
  const ImageColorModel({
    super.id,
    super.name,
    super.image,
    super.color,
    super.animation,
    super.createdAt,
    super.updatedAt,
  });

  factory ImageColorModel.fromJson(Map<String, dynamic> json) {
    return ImageColorModel(
      id: parseValue<int>(json['id'], 0),
      name: parseValue<String>(json['name'], ''),
      image: parseValue<String>(json['image'], ''),
      color: parseValue<String>(json['color'], ''),
      animation: parseValue<String>(json['animation'], ''),
      createdAt: parseValue<String>(json['created_at'], ''),
      updatedAt: parseValue<String>(json['updated_at'], ''),
    );
  }

  /// `id_style {color, animation}` on its own (contract special-id-v1 §3.3).
  /// Null when the payload has no style or no color: that is "not special".
  static ImageColorModel? fromStyle(Object? json) {
    if (json is! Map) return null;
    final color = parseValue<String>(json['color'], '').trim();
    if (color.isEmpty) return null;
    return ImageColorModel(
        color: color, animation: parseValue<String>(json['animation'], ''));
  }

  /// The user's ID look from a payload (special-id contract v1.1 §3.3):
  /// `id_style {color, animation}` when the server sends it, else the legacy
  /// `image_color {color}` (a color, no animation). The legacy picture is never
  /// drawn, so it is dropped here. Null when the payload carries neither.
  static ImageColorModel? fromPayload(
    Map<String, dynamic> json, {
    String styleKey = 'id_style',
    String legacyKey = 'image_color',
  }) {
    final style = json[styleKey];
    final legacy = json[legacyKey];
    final legacyModel =
        legacy is Map<String, dynamic> ? ImageColorModel.fromJson(legacy) : null;
    if (style is Map) {
      final color = parseValue<String>(style['color'], '');
      if (color.isNotEmpty) {
        return ImageColorModel(
          id: legacyModel?.id,
          name: legacyModel?.name,
          image: '',
          color: color,
          animation: parseValue<String>(style['animation'], ''),
        );
      }
      return null;
    }
    return legacyModel;
  }
}
