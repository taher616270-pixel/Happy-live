import 'package:general/src/core/base/slots.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart';

/// The audio room kit's pop scope around the whole app (it lets the kit's
/// floating mini room take the back gesture first). It was wrapped around the
/// app's Overlay by `core/app.dart`; the room provides it now, so a build
/// without the room draws the app as it is.
final AppRootWrapper roomMiniPopScope = AppRootWrapper(
  id: 'room_mini_pop_scope',
  order: 10,
  feature: 'voice_rooms',
  wrap: (child) => UTDMiniPopScope(child: child),
);
