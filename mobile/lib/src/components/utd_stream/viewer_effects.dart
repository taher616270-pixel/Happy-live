import 'package:general/src/components/utd_stream/room_user_fields.dart' show RoomOwnedMyDataFields;
import 'package:general/src/core/index.dart';

/// What the viewer switched off for the rooms and broadcasts he watches: the gift effects and the expensive-gift banner.
/// On unless the viewer's own settings say `false`.
class ViewerEffects {
  const ViewerEffects._();

  static bool showGift() => MyDataModel.getInstance().roomEffects?.showGift != false;

  static bool showAnnouncement() => MyDataModel.getInstance().roomEffects?.showAnnouncement != false;
}
