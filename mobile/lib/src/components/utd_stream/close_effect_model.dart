import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/close_effect_entity.dart';

class CloseEffectModel extends CloseEffectEntity {
  CloseEffectModel({
    super.showGift,
    super.showEntring,
    super.showAnnouncement,
  });

  factory CloseEffectModel.fromJson(Map<String, dynamic> json) {
    return CloseEffectModel(
      showGift: parseValue<bool>(json['show_git'], false),
      showEntring: parseValue<bool>(json['show_entrance'], false),
      showAnnouncement: parseValue<bool>(json['show_announcement'], false),
    );
  }
}
