import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/features/room/data/model/room_model.dart';
import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/domain/rooms_list_repository.dart';

class FetchRoomsUC extends UseCaseWithParams<
    BaseResponse<List<RoomModel>>, RoomsParameterUC> {
  final RoomsListRepository _repo;
  const FetchRoomsUC(this._repo);
  @override
  ResultFuture<BaseResponse<List<RoomModel>>> call(params) async {
    return await _repo.fetchRooms(params: params);
  }
}
