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
      showGift: _switch(json['show_git']),
      showEntring: _switch(json['show_entrance']),
      showAnnouncement: _switch(json['show_announcement']),
    );
  }

  /// A switch the answer does not carry stays null (ViewerEffects reads null as on): the answer holds only the switches of the features
  /// installed on the server, and a missing one read as off hid the gift banner of a viewer who never switched it.
  static bool? _switch(dynamic raw) => raw == null ? null : parseValue<bool>(raw, false);
}
