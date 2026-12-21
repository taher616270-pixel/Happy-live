import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/games/games_access.dart';
import 'package:general/src/features/games/presentation/home_actions/games_home_action.dart';
import 'package:general/src/features/games/games_routes.dart';
import 'package:general/src/features/games/games_strings.dart';

/// Id of the games row in the profile menu.
const String gamesMenuEntryId = 'games';

/// The games row of the Me menu, which opens the games page. Shown only while the games are open for this user.
final ProfileMenuEntry gamesMenuEntry = ProfileMenuEntry(
  id: gamesMenuEntryId,
  order: 60,
  feature: 'games',
  titleKey: GamesStrings.games,
  iconKey: 'games_utd.menu.icon',
  iconBuilder: (_) => const GamesIcon(size: 30),
  onTap: (context) => Navigator.pushNamed(context, GamesRoutes.gamesPage),
  visible: (_) => GamesAccess.canPlay,
);
