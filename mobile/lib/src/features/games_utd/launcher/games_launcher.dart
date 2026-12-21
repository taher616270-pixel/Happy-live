import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/games/presentation/open_game/open_game_bloc.dart';
import 'package:general/src/features/games/presentation/open_game/open_game_event.dart';
import 'package:general/src/features/games_utd/web_view/leader_cc_game_web_view_screen.dart';
import 'package:general/src/features/games_utd/web_view/mini_game_sheet.dart';

/// The place other features open a game from: the `games.launch` action. A caller passes `context` (a BuildContext),
/// `url` (from the catalogue), and optionally `gameId` (int, so the server counts the play) and `mini` (bool: the
/// mini sheet over the caller's screen instead of a page).
const String gamesLaunchPlace = 'games.launch';

/// One game to open: its catalogue id and its url. The launcher adds the user, the token and the language.
class GameLaunch {
  const GameLaunch({
    required this.url,
    this.gameId,
    this.mini = false,
  });

  final String url;
  final int? gameId;

  /// true: the mini sheet over the screen that opened it. false: a page of its own.
  final bool mini;
}

/// Counts the play, builds the game url with the user, token and language, and shows the web view on a full page or
/// in the mini sheet.
class GamesLauncher {
  const GamesLauncher();

  /// The action behind the `games.launch` key.
  static final PlaceEntry entry = PlaceEntry(id: 'games_utd', data: {
    'call': (Map<String, Object?> args) async {
      final context = args['context'];
      if (context is BuildContext) {
        await const GamesLauncher().launch(
          context,
          GameLaunch(
            url: '${args['url'] ?? ''}',
            gameId: args['gameId'] as int?,
            mini: args['mini'] == true,
          ),
        );
      }
      return <String, Object?>{};
    },
  });

  static const _langMap = {
    'en': 'en-US',
    'ar': 'ar-SA',
    'tr': 'tr-TR',
    'hi': 'hi-IN',
    'ur': 'ur-PK',
  };

  /// The url the web view loads for [gameUrl].
  static String buildUrl(String gameUrl) {
    final uid = '${MyDataModel.getInstance().id}';
    final token = Methods.getUserToken();
    final langCode = _langMap[Methods.getLang()] ?? 'en-US';
    // The params go before a #fragment; a url with no query gets a ? first.
    final hash = gameUrl.indexOf('#');
    final base = hash < 0 ? gameUrl : gameUrl.substring(0, hash);
    final fragment = hash < 0 ? '' : gameUrl.substring(hash);
    final sep = base.endsWith('?') || base.endsWith('&') ? '' : (base.contains('?') ? '&' : '?');
    return '$base${sep}uid=$uid&token=$token&lang=$langCode$fragment';
  }

  Future<void> launch(BuildContext context, GameLaunch game) async {
    final id = game.gameId;
    if (id != null) di<OpenGameBloc>().add(OpenGameEvent(id: id));

    if (game.url.isEmpty) return;
    final view = LeaderCCGameWebViewScreen(gameUrl: buildUrl(game.url));

    if (!game.mini) {
      await Navigator.push(
        context,
        MaterialPageRoute(builder: (_) => view),
      );
      return;
    }
    if (!context.mounted) return;
    // A clear, non-opaque barrier: the screen under the sheet stays drawn and keeps going. It takes every touch, so
    // only the game's own back button (closeGame) and the back key end the game.
    await showAppBottomSheet<void>(
      context,
      bare: true,
      dismissible: false,
      barrierColor: ColorManager.transparent,
      child: MiniGameSheet(child: view),
    );
  }
}
