import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/games_utd/banner/games_banner_slot.dart';
import 'package:general/src/features/games_utd/games_utd_realtime.dart';
import 'package:general/src/features/games_utd/launcher/games_launcher.dart';

/// UTD Games (slug `games_utd`): the part that PLAYS a game. It provides the launcher the games page asks
/// for and the big-win banner.
class GamesUtdModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    Places.register(gamesLaunchPlace, GamesLauncher.entry);
    realtimeEventHandlers.register(gameWinEventHandler);
    stripRenderers.register(gamesWinBannerSlot);
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}
