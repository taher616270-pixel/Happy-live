import 'package:general/src/features/room/data/model/room_types_model.dart';
import 'package:general/src/features/room/domain/rooms_list_repository.dart';

import 'package:general/src/core/index.dart';


class GetAllRoomTypesUC extends UseCaseWithoutParams<BaseResponse<List<RoomTypesModel>>>{
  final RoomsListRepository _repo;
  GetAllRoomTypesUC(this._repo);

  @override
  ResultFuture <BaseResponse<List<RoomTypesModel>>> call() async {
    return await _repo.fetchAllTypesRoom();
  }
}