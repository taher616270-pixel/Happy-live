import 'package:general/src/features/ranking/ranking_routes.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/ranking/data/data_source/ranking_remote_data_source.dart';
import 'package:general/src/features/ranking/data/repository_imp/ranking_repository_imp.dart';
import 'package:general/src/features/ranking/domain/repository/base_ranking_repository.dart';
import 'package:general/src/features/ranking/domain/use_cases/fetch_ranking_uc.dart';
import 'package:general/src/features/ranking/presentation/bloc/other_ranking/ranking_bloc.dart';
import 'package:general/src/features/ranking/presentation/home_cards/ranking_home_cards.dart';
import 'package:general/src/features/ranking/ranking_looks.dart';
import 'package:general/src/features/ranking/domain/use_cases/fetch_top_user_image_rank_uc.dart';
import 'package:general/src/features/ranking/presentation/bloc/top_users/fetch_top_ranking_bloc.dart';
import 'package:general/src/features/ranking/ranking_home_slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/ranking_strings.dart';
import 'package:general/src/features/ranking/ranking_top_place.dart';

/// The ranking trophy on the home header. A top-level instance (not built
/// inside [RankingModule.registerDependencies]) so re-registering after a
/// container rebuild hands the registry the very same object.
final HomeAction rankingHomeAction = HomeAction(
  id: 'ranking',
  order: 20,
  feature: 'ranking',
  hiddenIn: {homeTabSkin},
  iconKey: 'ranking.header.ranking',
  builder: (context) {
    final style = HomeActionStyle.of(context);
    // The trophy is a one-colour picture the admin can swap from the panel: the upload is painted in the header's ink, the header's own glyph (or the
    // trophy of the font) stays under it until it has loaded.
    return AppIconButton(
      onPressed:
          () =>
              Navigator.pushNamed(context, RankingRoutes.screen, arguments: 1),
      semanticLabel: RankingStrings.ranking.tr(),
      child: AppFeatureIcon(
        iconKey: 'ranking.header.ranking',
        tint: true,
        color: style.color,
        size: style.size,
        fallback:
            (_) =>
                style.glyphs['ranking']?.call(style.color, style.size) ??
                Icon(Icons.emoji_events, color: style.color, size: style.size),
      ),
    );
  },
);

/// The wealth and charm cards on the home tab body.
final HomeAction rankingCardsHomeAction = HomeAction(
  id: 'ranking_cards',
  order: 10,
  feature: 'ranking',
  placement: HomeActionPlacement.tabBody,
  // a block of cards: it draws no picture of its own for the panel to swap
  iconKey: null,
  builder: (context) => const RankingHomeCards(),
);

/// The ranking feature (owner: wael): the ranking screens, their bloc and data
/// layer, the `/rank_screen` route and the home-header button.
class RankingModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    di.registerLazySingleton<BaseRankingRemoteDataSource>(
      () => RankingRemoteDataSourceImp(di<DioFactory>()),
    );
    di.registerLazySingleton<BaseRankingRepository>(
      () => RankingRepositoryImp(di()),
    );
    di.registerLazySingleton<FetchRankingUC>(() => FetchRankingUC(di()));
    di.registerLazySingleton(() => RankingBloc(di()));
    di.registerLazySingleton<FetchTopUserImageRankUc>(
      () => FetchTopUserImageRankUc(di()),
    );
    di.registerLazySingleton(() => FetchTopUserImageBloc(di()));

    registerRankingLooks();
    homeActions.register(rankingHomeAction);
    Places.register(
      'ranking.open',
      PlaceEntry(
        id: 'screen',
        feature: 'ranking',
        data: {
          'call': (Map<String, Object?> args) async {
            final context = args['context'] as BuildContext?;
            if (context != null) {
              Navigator.pushNamed(
                context,
                RankingRoutes.screen,
                arguments: args['tab'] ?? 1,
              );
            }
            return <String, Object?>{'ok': context != null};
          },
        },
      ),
    );
    Places.register(
      'ranking.top',
      PlaceEntry(id: 'top', feature: 'ranking', data: {'top': rankingTopReader(() => di<FetchTopUserImageRankUc>())}),
    );
    homeActions.register(rankingCardsHomeAction);
    homeActions.register(rankingStarsHomeAction);
    homeShownHooks.register(rankingHomeShownHook);
    homeRefreshHooks.register(rankingHomeRefreshHook);
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case RankingRoutes.screen:
        final parameter = settings.arguments as int;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => RankBoardLookBuilder(initialIndex: parameter),
        );
      default:
        return null;
    }
  }
}
