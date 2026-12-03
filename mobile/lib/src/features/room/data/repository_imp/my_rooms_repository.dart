import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/data/model/my_rooms_model.dart';
import 'package:general/src/features/room/room_end_points.dart';

/// The rooms the signed-in user owns (`GET rooms/mine`): one audio room and one
/// live. The endpoint exists only with the rooms feature, so the call lives here.
class MyRoomsRepository {
  final DioFactory _dio;

  MyRoomsRepository(this._dio);

  ResultFuture<BaseResponse<MyRoomsModel>> getMyRoomData() => execute(() async {
        final response = await _dio.get(RoomEndPoints.myRooms);
        final data = MyRoomsModel.fromJson(response.data['data']);
        return BaseResponse.fromJson(response.data, fromJsonT: (json) => data);
      });
}
