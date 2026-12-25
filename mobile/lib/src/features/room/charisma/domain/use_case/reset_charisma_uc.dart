import 'package:general/src/features/room/charisma/domain/charisma_repository.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/charisma/charizma_params.dart';

class ResetCharismaUC extends UseCaseWithParams<BaseResponse<Map<String, dynamic>>, ResetCharismaParam> {
  final CharismaRepository _repo;

  ResetCharismaUC(this._repo);

  @override
  ResultFuture<BaseResponse<Map<String, dynamic>>> call(ResetCharismaParam params) async {
    return await _repo.resetCharisma(params);
  }
}
