import 'package:general/src/features/games/games_config.dart';
import 'package:flutter/material.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/games/games_access.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/features/games/presentation/menu/games_menu_entry.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/features/games/domain/use_cases/open_game_uc.dart';
import 'package:general/src/features/games/presentation/games_realtime.dart';
import 'package:general/src/features/games/presentation/open_game/open_game_bloc.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/games/presentation/nav/games_nav_tab.dart';
import 'package:general/src/features/games/presentation/home_actions/games_home_action.dart';
import 'package:general/src/core/network/dio_factory.dart';

import 'package:general/src/features/games/data/data_source/base_games_remote_data_source.dart';
import 'package:general/src/features/games/data/repository_imp/repository_imp.dart';
import 'package:general/src/features/games/domain/repository/base_games_repository.dart';
import 'package:general/src/features/games/domain/use_cases/fetch_games_uc.dart';
import 'package:general/src/features/games/domain/use_cases/fetch_users_gamers_uc.dart';
import 'package:general/src/features/games/domain/use_cases/stop_gamers_uc.dart';
import 'package:general/src/features/games/presentation/games/bloc/explore/explore_bloc.dart';
import 'package:general/src/features/games/presentation/games/view/games_page.dart';
import 'package:general/src/features/games/games_routes.dart';
import 'package:general/src/features/games/presentation/picker/games_picker.dart';
import 'package:general/src/core/base/places.dart';

/// The games tab (the catalogue and who is playing), the home entry, the nav tab, the row of the Me menu and the
/// `game_available` signal. Playing a game is the job of `games_utd`.
class GamesModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    gamesSwitch.listen();
    GamesAccess.panelSwitchOn = () => gamesSwitch.value;
    // The games gate reads the live flag of the signed-in user (see GamesAccess).
    GamesAccess.liveFlag ??=
        () => di<FetchUserDataBloc>().state.userEntity?.extras.flag('game_available');
    homeActions.register(gamesHomeAction);
    Places.register(gamesPickerPlace, GamesPicker.entry);
    navTabs.register(gamesNavTab);
    profileMenuEntries.register(gamesMenuEntry);
    realtimeEventHandlers.register(gameStatusHandler);
    di.registerLazySingleton<BaseGamesRemoteDataSource>(
      () => GamesRemoteDataSoursImp(di<DioFactory>()),
    );
    di.registerLazySingleton<BaseGamesRepository>(
      () => GamesRepositoryImp(di()),
    );

    di.registerLazySingleton(() => FetchUsersGamersUC(di()));
    di.registerLazySingleton(() => StopGamersUc(di()));
    di.registerLazySingleton(() => OpenGameUseCase(di()));
    di.registerLazySingleton(() => OpenGameBloc(openGameUseCase: di()));
    di.registerLazySingleton<FetchGamesUC>(() => FetchGamesUC(di()));

    di.registerLazySingleton<ExploreBloc>(
        () => ExploreBloc(di(), di(), di()));
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case GamesRoutes.gamesPage:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const GamesPage(),
        );

      default:
        return null;
    }
  }
}
