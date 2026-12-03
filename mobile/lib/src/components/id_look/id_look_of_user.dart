import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/components/id_look/id_look_model.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/entities/user_entity.dart';

/// The ID look a user's kept fields carry (`id_style`, or the legacy `image_color`); null when they carry neither.
ImageColorEntity? idLookOf(UserExtras extras) =>
    ImageColorModel.fromPayload(Map<String, dynamic>.from(extras.values));

/// The ID picture the server sent for a user (`id_image`); '' when none.
String idImageOf(UserExtras extras) => extras.text('id_image');

extension IdLookOfUser on UserEntity {
  ImageColorEntity? get imageColorEntity => idLookOf(extras);

  String? get idImage => idImageOf(extras);
}

extension IdLookOfMyData on MyDataEntity {
  ImageColorEntity? get imageColorEntity => idLookOf(extras);
}

/// The kept fields that make a user carry [look] and [image] (`id_style`, `id_image`), for a screen that builds a user from the pieces it holds.
Map<String, Object?> idLookFields(ImageColorEntity? look, String? image) => {
      if ((look?.color ?? '').isNotEmpty) 'id_style': {'color': look!.color, 'animation': look.animation ?? ''},
      if ((image ?? '').isNotEmpty) 'id_image': image,
    };
