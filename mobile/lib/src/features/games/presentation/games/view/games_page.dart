import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/features/games/games_places.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/features/games/games_strings.dart';
import 'package:general/src/features/games/games_assets.dart';
import 'dart:async';
import 'package:general/src/features/games/ranking_entry.dart';
import 'package:video_player/video_player.dart';
import 'package:general/src/features/games/games.dart';
import 'widgets/games_grid_widget.dart';

part 'components/games_tab_view_body.dart';

class GamesPage extends StatefulWidget {
  const GamesPage({super.key});

  @override
  State<GamesPage> createState() => _GamesPageState();
}

class _GamesPageState extends State<GamesPage> {
  final ExploreBloc bloc = di<ExploreBloc>();

  @override
  void initState() {
    _fetchGames();
    super.initState();
  }

  void _fetchGames({bool isLoading = true}) {
    if (isLoading == false) {
      bloc
        ..add(const FetchGamesEvent(isGamesLoading: false))
        ..add(const FetchGamersEvent());
    } else {
      if (!bloc.state.reqStateCatalogue.isLoaded) {
        bloc.add(const FetchGamesEvent());
      }
      if (!bloc.state.reqStateGamers.isLoaded) {
        bloc.add(const FetchGamersEvent());
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      headerMode: HeaderMode.main,
      appBar: const GamesTopBar(),
      body: BlocBuilder<ExploreBloc, ExploreState>(
        bloc: bloc,
        buildWhen: (prev, curr) => prev != curr,
        builder: (context, state) {
          return _GamesTabViewBody(
            bloc: bloc,
            onRefresh: () async => _fetchGames(isLoading: false),
          );
        },
      ),
    );
  }
}
