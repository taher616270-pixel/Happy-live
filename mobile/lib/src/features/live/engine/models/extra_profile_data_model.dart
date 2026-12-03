
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/components/utd_stream/received_item_model.dart';
import 'package:general/src/features/live/engine/models/extra_profile_data_entity.dart';

class ExtraProfileDataModel extends ExtraProfileDataEntity {
  const ExtraProfileDataModel(
      {super.raw,
      super.achievementImages,
      super.gifts,
      super.cp,
      super.isFollow});

  factory ExtraProfileDataModel.fromJson(Map<String, dynamic> json) {
    return ExtraProfileDataModel(
      raw: json,
      isFollow: parseValue<bool>(json['is_followed'], false),
      achievementImages:
          parseValue<List<String>>(json['achievement_images'], <String>[]),
      gifts: json['gifts'] is List
          ? (json['gifts'] as List)
              .whereType<Map<String, dynamic>>()
              .map((x) => ReceivedItemModel.fromJson(x, itemKey: 'gift'))
              .toList()
          : null,
      cp: json['cp'] is Map<String, dynamic> ? json['cp'] as Map<String, dynamic> : null,
    );
  }
}
