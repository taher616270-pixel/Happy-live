import 'package:general/src/features/room/engine/room_core_repository.dart';
import 'package:general/src/features/room/engine/models/enter_room_model.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_params.dart';

class EnterRoomUC extends UseCaseWithParams <BaseResponse<EnterRoomModel>, EnterRoomParameter> {
  final RoomCoreRepository _repo;

  EnterRoomUC( this._repo);

  @override
  ResultFuture<BaseResponse<EnterRoomModel>> call(EnterRoomParameter params) async {
    final result = await _repo.enterRoom(params);
    return result;
  }
}
