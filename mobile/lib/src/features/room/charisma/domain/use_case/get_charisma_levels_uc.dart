import 'package:general/src/features/room/charisma/data/model/charisma_level_model.dart';
import 'package:general/src/features/room/charisma/domain/charisma_repository.dart';

class GetCharismaLevelsUC {
  final CharismaRepository _repo;

  GetCharismaLevelsUC(this._repo);

  Future<List<CharismaLevelModel>> call() async {
    return _repo.getCharismaLevels();
  }
}
