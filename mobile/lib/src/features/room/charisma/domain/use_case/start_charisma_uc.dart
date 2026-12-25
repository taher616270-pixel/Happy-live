
import 'package:general/src/features/room/charisma/domain/charisma_repository.dart';

import 'package:general/src/core/index.dart';

class StartCharismaUC extends UseCaseWithParams<BaseResponse<Map<String, dynamic>>,String>{
  final CharismaRepository _repo;

  StartCharismaUC(this._repo);

  @override
  ResultFuture<BaseResponse<Map<String, dynamic>>> call(String params) async {
    return await _repo.startCharisma(params);
  }
}
