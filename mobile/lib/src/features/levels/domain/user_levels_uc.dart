import 'package:general/src/features/levels/data/user_levels_model.dart';
import 'package:general/src/features/levels/data/levels_repository.dart';

import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/base/base_use_case.dart';

class UserLevelsUc extends UseCaseWithoutParams<BaseResponse<UserLevelsModel>> {
  final LevelsRepository repository;
  UserLevelsUc({required this.repository});

  @override  
  ResultFuture <BaseResponse<UserLevelsModel>> call() async {
    final result = await repository.userLevels();
    return result;
  }
 
}


