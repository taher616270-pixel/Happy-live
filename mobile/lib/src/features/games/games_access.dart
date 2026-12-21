import 'package:general/src/core/index.dart';

/// Whether the user may open the games. The server decides (the per-user switch, then the unlock conditions) and
/// sends the answer as `game_available`; the app only reads it, because it does not have the inputs of the rule.
///
/// It is read from the user-data bloc, because the flag can change during a session. The MyDataModel singleton is the
/// fallback until the first fetch lands.
abstract final class GamesAccess {
  const GamesAccess._();

  /// The live `game_available` from the profile feature's user-data bloc, set by `ProfileModule.registerDependencies`
  /// before any screen can ask. Unset (no profile feature): the fallback is read.
  static bool? Function()? liveFlag;

  /// Whether the current user may see and open the games entry points.
  static bool get canPlay =>
      allowed(liveFlag?.call() ?? MyDataModel.getInstance().extras.flag('game_available'));

  /// The decision every games entry point shares: the panel switch (`is_games_active`) AND the user's
  /// `game_available`. It hides entries only: a game already open is left to finish. The light chat games (dice,
  /// rock-paper-scissors, lucky number) do not use it.
  static bool allowed(bool? userGameAvailable) =>
      panelSwitchOn() && (userGameAvailable ?? false);

  /// The reader of the panel switch of the games; on by default.
  static bool Function() panelSwitchOn = () => true;
}
