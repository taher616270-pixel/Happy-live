import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/features/games/games.dart';

abstract class BaseGamesRepository {
  ResultFuture<BaseResponse<GamesModel>> fetchGames();

  ResultFuture<BaseResponse<List<UserModel>>> fetchGamers(String page);
  ResultFuture<String> stopGamers();
  ResultFuture<String> openGame(int id);
}
