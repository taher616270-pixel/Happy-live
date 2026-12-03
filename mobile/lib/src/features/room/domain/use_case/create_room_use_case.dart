import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/features/room/data/model/create_room_model.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/domain/rooms_list_repository.dart';


class CreateRoomUC extends UseCaseWithParams<BaseResponse<CreateRoomModel>,CreateRoomParameter>{
  final RoomsListRepository _repo;
  CreateRoomUC(this._repo);

  @override
  ResultFuture <BaseResponse<CreateRoomModel>> call(CreateRoomParameter params) async {
    return await _repo.createRoom(creatRoomParameter: params);
  }
}