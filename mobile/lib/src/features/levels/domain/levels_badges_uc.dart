import 'package:general/src/features/levels/data/levels_repository.dart';
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/base/base_use_case.dart';
import 'package:general/src/features/levels/data/levels_badges_model.dart';

class LevelsBadgesUc extends UseCaseWithoutParams<BaseResponse<BadgesModel>> {
  final  LevelsRepository repository;
  LevelsBadgesUc({required this.repository});
  @override
  ResultFuture<BaseResponse<BadgesModel>>  call() async {
    final result = await repository.levelsBadges();
    return result ;
  }
}
