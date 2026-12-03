import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/features/room/data/model/create_room_model.dart';
import 'package:general/src/features/room/data/model/room_model.dart';
import 'package:general/src/features/room/data/model/room_types_model.dart';

abstract class RoomsListRepository {
  ResultFuture<BaseResponse<List<RoomModel>>> fetchRooms({required RoomsParameterUC params});

  ResultFuture<BaseResponse<CreateRoomModel>> createRoom({required CreateRoomParameter creatRoomParameter});

  ResultFuture<BaseResponse<List<RoomTypesModel>>> fetchAllTypesRoom();
}
