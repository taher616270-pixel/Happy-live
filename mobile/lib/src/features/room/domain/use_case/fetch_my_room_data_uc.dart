import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/data/model/my_rooms_model.dart';
import 'package:general/src/features/room/data/repository_imp/my_rooms_repository.dart';


class FetchMyRoomDataUc
    extends UseCaseWithoutParams<BaseResponse<MyRoomsModel>> {
  final MyRoomsRepository _repo;

  const FetchMyRoomDataUc(this._repo);

  @override
  ResultFuture<BaseResponse<MyRoomsModel>> call() async {
    return await _repo.getMyRoomData();
  }
}
