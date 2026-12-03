import 'package:general/src/components/utd_stream/live_session.dart' show LiveSessions;
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:general/src/features/live/engine/live_targets.dart';

/// Where the lucky-gift animation can fly to while a broadcast is open: the
/// host's header avatar, the visitors bar and the avatars the header drew.
/// The broadcast has no numbered seats. Registered once in the `lucky.seats`
/// place; the lucky gift reads it by key and asks `active` first.
final PlaceEntry liveLuckySeatsEntry = PlaceEntry(
  id: 'live',
  feature: 'live',
  data: <String, Object?>{
    'active': () => LiveSessions.current.isActive,
    'avatarKey': (String userId) =>
        LiveEngineSession.instance.seatAvatarKeys[userId],
    'occupiedSeats': () => const <({int index, String occupant})>[],
    'gridFor': _noGrid,
    'hostAvatarKey': () => LiveTargets.hostAvatarKey,
    'visitorsBarKey': () => LiveTargets.visitorsBarKey,
  },
);

({List<List<int>> rows, double seatSize})? _noGrid(double screenWidth) => null;
