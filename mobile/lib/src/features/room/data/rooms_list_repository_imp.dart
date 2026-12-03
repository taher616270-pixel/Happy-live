import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/features/room/data/model/create_room_model.dart';
import 'package:general/src/features/room/data/model/room_model.dart';
import 'package:general/src/features/room/data/model/room_types_model.dart';
import 'package:general/src/features/room/data/rooms_list_remote_data_source.dart';
import 'package:general/src/features/room/domain/rooms_list_repository.dart';

class RoomsListRepositoryImp extends RoomsListRepository {
  final BaseRoomsListRemoteDataSource _remote;

  RoomsListRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<List<RoomModel>>> fetchRooms({required RoomsParameterUC params}) {
    return execute<BaseResponse<List<RoomModel>>>(() => _remote.fetchRooms(params: params));
  }

  @override
  ResultFuture<BaseResponse<CreateRoomModel>> createRoom({required CreateRoomParameter creatRoomParameter}) async {
    return await execute(() => _remote.createRoom(creatRoomParameter: creatRoomParameter));
  }

  @override
  ResultFuture<BaseResponse<List<RoomTypesModel>>> fetchAllTypesRoom() async {
    return await execute(() => _remote.fetchAllTypesRoom());
  }
}
