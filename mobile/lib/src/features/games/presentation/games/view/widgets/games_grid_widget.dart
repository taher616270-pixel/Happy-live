import 'package:general/src/features/games/domain/game_entity.dart';
import 'package:general/src/features/games/games.dart';
import 'package:general/src/core/base/places.dart';
import 'game_card_item.dart';

/// The grid of games, and the one place that opens a game from it (OpenGameBloc and the web view). Whether the user
/// may play comes from [GamesAccess.canPlay].
class GamesGridWidget extends StatelessWidget {
  const GamesGridWidget({
    super.key,
    required this.bloc,
    this.shrinkWrap = false,
    this.physics,
    this.maxItems,
  });

  final ExploreBloc bloc;
  final bool shrinkWrap;
  final ScrollPhysics? physics;

  /// Caps the number of cards drawn; null shows the full list.
  final int? maxItems;

  /// [mini]: the game opens over another screen, so it plays in the mini sheet unless the panel set it to full
  /// screen.
  static void openGame(BuildContext context, GameDataEntity game, {bool mini = false}) {
    final inSheet = mini && !game.playsFullScreen;
    final miniUrl = game.miniUrl ?? '';
    Places.call('games.launch', {
      'context': context,
      'url': inSheet && miniUrl.isNotEmpty ? miniUrl : game.url ?? '',
      'gameId': game.id ?? -1,
      'mini': inSheet,
    });
  }

  @override
  Widget build(BuildContext context) {
    // Without `games.launch` nothing can open a game, so no game is drawn.
    if (Places.entries('games.launch').isEmpty) return const SizedBox.shrink();
    final List<GameDataEntity> games = [
      ...bloc.state.catalogue?.fullGames ?? [],
    ];

    final int itemCount = maxItems != null && games.length > maxItems!
        ? maxItems!
        : games.length;

    return GridView.builder(
      itemCount: itemCount,
      shrinkWrap: shrinkWrap,
      physics: physics,
      padding: context.paddingZero(),
      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: 3,
        crossAxisSpacing: 10,
        mainAxisSpacing: 5,
      ),
      itemBuilder: (context, index) {
        final game = games[index];
        return InkWell(
          onTap: () => openGame(context, game),
          child: GameCardItem(
            title: game.name ?? '',
            img: game.image ?? '',
          ),
        );
      },
    );
  }
}
