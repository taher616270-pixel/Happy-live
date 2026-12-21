import 'package:general/src/core/index.dart';

/// The endpoints of the games.
abstract final class GamesEndPoints {
  static const String usersPlay = "${EndPoints.baseURL}/users/play";
  static const String stopPlay = "${EndPoints.baseURL}/users/stop-play";
  static const String getAllGamesData = "${EndPoints.baseURL}/all-games1/v2/";
  static const String openGame = "${EndPoints.baseURL}/all-games1/update-game";
}
