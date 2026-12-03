import 'package:general/src/features/room/room_mode_meta.dart';
import 'package:general/src/features/room/room_panel.dart';
import 'package:general/src/core/index.dart';

/// Constants owned by the room feature (moved out of the base constants).
abstract final class RoomConstants {
  /// وش الوضع كما حرّره المالك، أو null لو مالوش صف — و null هنا معناها
  /// «اعرض الشكل الافتراضي»، مش «اخفي».
  static RoomModeMeta? roomModeMetaFor(String modeId) => RoomPanel.modeMeta[modeId];
}
