import 'dart:async';

import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/games/domain/game_entity.dart';
import 'package:general/src/features/games/games.dart';
import 'package:general/src/features/games/games_access.dart';
import 'package:general/src/features/games/games_strings.dart';
import 'package:general/src/features/games/presentation/games/view/widgets/game_card_item.dart';
import 'package:general/src/features/games/presentation/games/view/widgets/games_grid_widget.dart';

/// The place any screen calls to let the user pick a game: a bottom sheet with the catalogue. A tap closes the sheet
/// and opens the game through `games.launch`, in the mini sheet over the screen that asked, or on a page when the
/// panel set the game to full screen.
///
/// The caller passes `context` (a BuildContext) and gets `{'opened': bool}`: false when the user may not play or
/// nothing answers `games.launch`. `available` (a `bool Function()`) is the live answer to "may this user play now";
/// read it on every build, because it can change during a session.
const String gamesPickerPlace = 'games.picker';

abstract final class GamesPicker {
  const GamesPicker._();

  static final PlaceEntry entry = PlaceEntry(
    id: 'games',
    feature: 'games',
    data: {
      'available': () => _ready,
      'call': (Map<String, Object?> args) async {
        final context = args['context'];
        if (context is! BuildContext || !_ready) return <String, Object?>{'opened': false};
        unawaited(show(context));
        return <String, Object?>{'opened': true};
      },
    },
  );

  /// The user may play and something answers `games.launch`, so a tap on a card can open a game.
  static bool get _ready => GamesAccess.canPlay && Places.entries('games.launch').isNotEmpty;

  static Future<void> show(BuildContext context, {ExploreBloc? bloc}) =>
      showAppBottomSheet<void>(
        context,
        title: GamesStrings.games.tr(),
        child: GamesPickerSheet(bloc: bloc ?? di<ExploreBloc>(), launchContext: context),
      );
}

class GamesPickerSheet extends StatefulWidget {
  const GamesPickerSheet({super.key, required this.bloc, required this.launchContext});

  final ExploreBloc bloc;

  /// The screen the game opens over once the sheet is closed.
  final BuildContext launchContext;

  @override
  State<GamesPickerSheet> createState() => _GamesPickerSheetState();
}

class _GamesPickerSheetState extends State<GamesPickerSheet> {
  @override
  void initState() {
    super.initState();
    if (!widget.bloc.state.reqStateCatalogue.isLoaded) {
      widget.bloc.add(const FetchGamesEvent());
    }
  }

  void _open(GameDataEntity game) {
    Navigator.of(context).pop();
    GamesGridWidget.openGame(widget.launchContext, game, mini: true);
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<ExploreBloc, ExploreState>(
      bloc: widget.bloc,
      builder: (context, state) {
        final req = state.reqStateCatalogue;
        final games = state.catalogue?.fullGames ?? const <GameDataEntity>[];
        final retry = widget.bloc.add;
        if (req.isError) {
          return SizedBox(
            height: _panelHeight,
            child: AppEmptyState(
              quietIcon: AppSvg.cloudOff,
              title: GamesStrings.pickerErrorTitle,
              message: GamesStrings.pickerErrorMessage,
              actionLabel: GamesStrings.pickerRetry.tr(),
              onAction: () => retry(const FetchGamesEvent()),
            ),
          );
        }
        if (!req.isLoaded || games.isEmpty) {
          return SizedBox(
            height: _panelHeight,
            child: AppAsyncView(
              reqState: games.isEmpty && req.isLoaded ? RequestState.empty : req,
              title: GamesStrings.pickerEmptyTitle,
              subTitle: GamesStrings.pickerEmptyMessage,
              onTap: () => retry(const FetchGamesEvent()),
              child: const SizedBox.shrink(),
            ),
          );
        }
        // As tall as the cards, never over 60% of the screen (the handle and the title take about 90).
        return ConstrainedBox(
          constraints: BoxConstraints(maxHeight: 0.6.sh - 90.h),
          child: GridView.builder(
            shrinkWrap: true,
            itemCount: games.length,
            padding: context.paddingAll(10),
            gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
              crossAxisCount: 3,
              crossAxisSpacing: 10,
              mainAxisSpacing: 5,
            ),
            itemBuilder: (context, i) => InkWell(
              onTap: () => _open(games[i]),
              child: GameCardItem(title: games[i].name ?? '', img: games[i].image ?? '', nameScrim: true),
            ),
          ),
        );
      },
    );
  }

  double get _panelHeight => 260.h;
}
