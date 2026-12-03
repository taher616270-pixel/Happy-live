import 'package:general/src/core/index.dart';
import 'package:general/src/features/levels/data/level_model.dart';
import 'package:general/src/features/levels/data/levels_repository.dart';

class GetMyLevelDataUseCase
    extends UseCaseWithoutParams<BaseResponse<LevelModel>> {
  LevelsRepository repository;
  GetMyLevelDataUseCase({required this.repository});
  @override
  ResultFuture<BaseResponse<LevelModel>> call() async {
    final result = await repository.getMyLevelsData();
    return result;
  }
}
