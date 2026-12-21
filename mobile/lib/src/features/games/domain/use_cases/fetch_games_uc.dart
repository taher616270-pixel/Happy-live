import 'package:general/src/features/games/games.dart';

class FetchGamesUC extends UseCaseWithoutParams<BaseResponse<GamesModel>> {
  final BaseGamesRepository _repo;
  const FetchGamesUC(this._repo);
  @override
  ResultFuture<BaseResponse<GamesModel>> call() async {
    final result = await _repo.fetchGames();
    return result;
  }
}
