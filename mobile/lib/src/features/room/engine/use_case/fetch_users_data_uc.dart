import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/room/engine/room_core_repository.dart';

class FetchUsersDataUc
    extends UseCaseWithParams<BaseResponse<List<UserEntity>>, List<String>> {
  final RoomCoreRepository _repo;
  const FetchUsersDataUc(this._repo);

  @override
  ResultFuture<BaseResponse<List<UserEntity>>> call(List<String> param) async {
    return await _repo.fetchUsersData(userIds: param);
  }
}
