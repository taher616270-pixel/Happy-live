import 'package:general/src/features/room/engine/models/background_entity.dart';

import 'package:general/src/core/utils/methods.dart';

class BackgroundModel extends BackGroundEntity {

  const BackgroundModel({required super.id, required super.img, super.expiresAt});

  factory BackgroundModel.fromJson(Map<String, dynamic> json) {
    // `backgrounds/me` sends `expair` as unix seconds; 0 or absent = no expiry.
    final expair = parseValue<int>(json['expair'], 0);
    return BackgroundModel(
      id: parseValue<int>(json['id'], 0),
      img: parseValue<String>(json['img'], ''),
      expiresAt: expair > 0 ? DateTime.fromMillisecondsSinceEpoch(expair * 1000) : null,
    );
  }
}
