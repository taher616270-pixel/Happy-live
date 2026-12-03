import 'package:flutter/widgets.dart';
import 'package:general/src/components/utd_stream/live_session.dart' show LiveSessions;
import 'package:general/src/features/live/presentation/live_room_data.dart';

/// Where things sit on the open broadcast's screen, so a feature can aim an
/// animation at them (the host's header avatar and the visitors bar are what
/// gifts fly to). Null whenever no broadcast is open or the target is not drawn.
abstract final class LiveTargets {
  const LiveTargets._();

  static bool get _open => LiveSessions.current.isActive;

  static GlobalKey? get hostAvatarKey =>
      _open ? LiveRoomData.instance.hostAvatarKey : null;

  static GlobalKey? get visitorsBarKey =>
      _open ? LiveRoomData.instance.visitorsBarKey : null;
}
