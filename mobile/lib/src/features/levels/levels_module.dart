import 'package:general/src/features/levels/levels_routes.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/features/levels/api.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/levels/levels_strings.dart';
import 'package:general/src/features/levels/levels_assets.dart';
import 'package:flutter/material.dart';
import 'package:general/src/features/levels/levels_reading.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/levels/view/widgets/level_badge.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/widgets/image_widget.dart';
import 'package:general/src/core/widgets/identity/identity_directory.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';
import 'package:general/src/features/levels/bloc/levels_bloc/levels_bloc.dart';
import 'package:general/src/features/levels/bloc/levels_bloc/levels_event.dart';
import 'package:general/src/features/levels/bloc/my_level/get_my_level_bloc.dart';
import 'package:general/src/features/levels/bloc/my_level/get_my_level_event.dart';
import 'package:general/src/features/levels/data/levels_repository.dart';
import 'package:general/src/features/levels/domain/get_my_level_data_uc.dart';
import 'package:general/src/features/levels/domain/levels_badges_uc.dart';
import 'package:general/src/features/levels/domain/user_levels_uc.dart';
import 'package:general/src/features/levels/view/level_page.dart';
import 'package:general/src/features/levels/view/widgets/level_progress_section.dart';
import 'package:get_it/get_it.dart';

/// Id of the levels row in the profile menu.
const String levelsMenuEntryId = 'levels';

/// First among the standard rows: the level row has always come before every
/// row another feature adds.
final ProfileMenuEntry levelsMenuEntry = ProfileMenuEntry(
  id: levelsMenuEntryId,
  order: 5,
  feature: 'levels',
  iconKey: 'levels.menu.icon',
  titleKey: LevelsStrings.grade,
  titleKeys: const {ProfileMenuSkin('classic'): LevelsStrings.myLevel},
  spots: const {ProfileMenuSkin('classic'): ProfileMenuSpot.standard},
  iconBuilder: (_) => ImageWidget(
    height: 40,
    width: 40,
    image: LevelsAssets.levels,
  ),
  iconBuilders: {
    ProfileMenuSkin('classic'): (_) =>
        ImageWidget(height: 28, width: 28, image: LevelsAssets.levels),
  },
  onTap: (context) => Navigator.pushNamed(context, LevelsRoutes.level),
);

/// The levels feature (slug `levels`): the levels page, the
/// blocs and use cases behind them, its row in the profile menu, and the
/// `levels.refresh` action and the `levels.bar` place the gift sheet reads the sender's level bar through.
class LevelsModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    registerLevelsReading();
    di.registerLazySingleton<LevelsRepository>(
        () => LevelsRepositoryImp(dioFactory: di()));
    di.registerLazySingleton(
        () => GetMyLevelDataUseCase(repository: di()));
    di.registerLazySingleton<LevelsBadgesUc>(
        () => LevelsBadgesUc(repository: di()));
    di.registerLazySingleton<UserLevelsUc>(
        () => UserLevelsUc(repository: di()));
    di.registerLazySingleton(() => LevelBloc(
          levelsBadgesUc: di(),
          userLevelUc: di(),
        ));
    di.registerLazySingleton(() => GetMyLevelBloc(getMyLevelDataUseCase: di()));
    profileMenuEntries.register(levelsMenuEntry);
    // The charge ladder's tab: its add-on (levels_charge) is not
    // installed, so nobody registered it and the screen showed two tabs.
    // The ladder view and its data (badges.charge, charge_level) are
    // already the levels feature's own; this only puts the tab back.
    levelTabSlot.register(InternalSlot<LevelTab>(
      id: 'charge',
      order: 30,
      feature: 'levels',
      requires: const ['levels'],
      builder: LevelTab(
        titleKey: LevelsStrings.charge,
        build: (context, badges) => LevelLadderView(
          type: 'charge',
          titleKey: LevelsStrings.chargeCardTitle,
          descriptionKey: LevelsStrings.chargeDescription,
          body: LevelsStrings.chargeDescriptionBody.tr(),
          rows: levelRangeRows(badges.charge),
        ),
      ),
    ));
    Places.register('levels.badge', levelsBadgeEntry);
    identityMarks.register(levelMarksEntry);
    identityDataSources.register(levelsIdentityDataSource);
    // What the gift sheet asks by key: `levels.refresh` (`what`: `mine` | `page`) and the `levels.bar` place.
    Places.register(
        'levels.refresh',
        PlaceEntry(id: 'levels', feature: 'levels', data: {
          'call': (Map<String, Object?> args) async {
            switch (args['what']) {
              case 'mine':
                di<GetMyLevelBloc>().add(const GetMyLevelData());
              case 'page':
                di<LevelBloc>().add(GetUserLevels());
            }
            return <String, Object?>{};
          },
        }));
    Places.register(
        'levels.bar',
        PlaceEntry(id: 'levels', feature: 'levels', data: {
          'builder': (BuildContext context, Map<String, Object?> bar) =>
              LevelProgressSection(
                levelTextColor: bar['levelTextColor'] as Color,
                progressBarColor: bar['progressBarColor'] as Color,
                progressBackgroundColor: bar['progressBackgroundColor'] as Color,
                descriptionTextColor: bar['descriptionTextColor'] as Color,
                progressBarHeight: (bar['progressBarHeight'] as num?)?.toDouble() ?? 2,
                showDivider: bar['showDivider'] == true,
                dividerColor: bar['dividerColor'] as Color,
              ),
        }));
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case LevelsRoutes.level:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const LevelPage(),
        );
    }
    return null;
  }
}
