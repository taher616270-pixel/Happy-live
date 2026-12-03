import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/live_routes.dart';
import 'package:general/src/features/live/presentation/live_opening.dart';

/// The route names of the stream screens, for the screens that go back to them or push them.
final PlaceEntry liveRouteEntry = PlaceEntry(
  id: 'route',
  feature: 'live',
  data: {'stream': LiveRoutes.liveRoomScreen, 'page': LiveRoutes.livesPage, 'early_start': LiveOpening.start},
);
