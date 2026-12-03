import 'package:general/src/features/room/engine/room_core_repository.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_params.dart';

class LockCommentsUC extends UseCaseWithParams<String, LockCommentsParameter> {
  final RoomCoreRepository _repo;
  LockCommentsUC(this._repo);

  @override
  ResultFuture<String> call(LockCommentsParameter params) async {
    return await _repo.lockComments(params);
  }
}

class UnLockCommentsUC
    extends UseCaseWithParams<String, LockCommentsParameter> {
  final RoomCoreRepository _repo;
  UnLockCommentsUC(this._repo);

  @override
  ResultFuture<String> call(LockCommentsParameter params) async {
    return await _repo.unLockComments(params);
  }
}
