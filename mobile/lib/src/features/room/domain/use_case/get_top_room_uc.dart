import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/data/model/room_top_board_model.dart';
import 'package:general/src/features/room/room_params.dart';

class GetTopRoomUC extends UseCaseWithParams<BaseResponse<RoomTopBoardModel>,
    TopParameterInRoom> {
  final RoomBaseRepository _repo;

  GetTopRoomUC(this._repo);

  @override
  ResultFuture<BaseResponse<RoomTopBoardModel>> call(
      TopParameterInRoom params) async {
    final result = await _repo.fetchTopInRoom(params);
    return result;
  }
}
