import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/features/games/games.dart';

class GamesRepositoryImp implements BaseGamesRepository {
  final BaseGamesRemoteDataSource _remote;

  GamesRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<GamesModel>> fetchGames() {
    return execute<BaseResponse<GamesModel>>(() => _remote.fetchGames());
  }

  @override
  ResultFuture<String> openGame(int id) {
    return execute<String>(() => _remote.openGame(id));
  }

  @override
  ResultFuture<BaseResponse<List<UserModel>>> fetchGamers(String page) {
    return execute<BaseResponse<List<UserModel>>>(
        () => _remote.fetchGamers(page));
  }

  @override
  ResultFuture<String> stopGamers() {
    return execute<String>(() => _remote.stopGamers());
  }
}
