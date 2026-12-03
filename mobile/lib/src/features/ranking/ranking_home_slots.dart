import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/presentation/bloc/top_users/fetch_top_ranking_bloc.dart';
import 'package:general/src/features/ranking/presentation/home_cards/srr_carousel_widget.dart';

/// The top-users strip (wealth / charm / game stars) in the home "All" tab.
final HomeAction rankingStarsHomeAction = HomeAction(
  id: 'ranking_stars',
  order: 10,
  feature: 'ranking',
  placement: HomeActionPlacement.body,
  // a strip of the top users: it draws no picture of its own for the panel to swap
  iconKey: null,
  builder: (context) => const SRRCarouselWidget(),
);

void _loadTopUsers() {
  final bloc = di<FetchTopUserImageBloc>();
  if (!bloc.state.requestState.isLoaded) {
    bloc.add(const FetchTopUserImageEvent());
  }
}

/// Preloads the home ranking cards and stars once the home is on screen (a
/// moment after the first frame, like the other low-priority home data).
final HomeShownHook rankingHomeShownHook = HomeShownHook(
  id: 'ranking_top_users',
  order: 20,
  feature: 'ranking',
  run:
      (context) =>
          Future.delayed(const Duration(milliseconds: 500), _loadTopUsers),
);

/// Pull-to-refresh on the home re-fetches the top users.
final HomeRefreshHook rankingHomeRefreshHook = HomeRefreshHook(
  id: 'ranking_top_users',
  order: 20,
  feature: 'ranking',
  run: () => di<FetchTopUserImageBloc>().add(const FetchTopUserImageEvent()),
);
