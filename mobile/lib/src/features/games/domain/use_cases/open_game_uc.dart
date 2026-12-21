import 'package:general/src/features/games/games.dart';

class OpenGameUseCase {
  final BaseGamesRepository _repo;
  OpenGameUseCase(this._repo);

  ResultFuture<String> call(int id) => _repo.openGame(id);
}
