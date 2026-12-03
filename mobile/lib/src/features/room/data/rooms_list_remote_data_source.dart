import 'package:general/src/features/room/room_end_points.dart';
import 'package:general/src/features/room/room_params.dart';
import 'dart:io';
import 'package:general/src/features/room/room_params.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/data/model/create_room_model.dart';
import 'package:general/src/features/room/data/model/room_model.dart';
import 'package:general/src/features/room/data/model/room_types_model.dart';

/// The calls behind the lists of rooms (popular, follow, friends, country, last created), the room types and creating a room.
abstract class BaseRoomsListRemoteDataSource {
  Future<BaseResponse<List<RoomModel>>> fetchRooms({required RoomsParameterUC params});

  Future<BaseResponse<CreateRoomModel>> createRoom({required CreateRoomParameter creatRoomParameter});

  Future<BaseResponse<List<RoomTypesModel>>> fetchAllTypesRoom();
}

class RoomsListRemoteDataSourceImp extends BaseRoomsListRemoteDataSource {
  final DioFactory _dio;

  RoomsListRemoteDataSourceImp(this._dio);

  @override
  Future<BaseResponse<List<RoomModel>>> fetchRooms({required params}) async {
    String? type_;

    switch (params.type ?? '') {
      case TypeGetRooms.popular:
        type_ = TypeGetRooms.popular.name; // hot
        break;
      case TypeGetRooms.global:
        type_ = TypeGetRooms.global.name;
        break;
      case TypeGetRooms.following:
        type_ = TypeGetRooms.following.name;
        break;
      case TypeGetRooms.friends:
        type_ = TypeGetRooms.friends.name;
        break;
      case TypeGetRooms.follow:
        type_ = TypeGetRooms.follow.name;
      case TypeGetRooms.lastCreate:
        type_ = 'last_create';
        break;
    }

    final response = await _dio.get(
      RoomEndPoints.fetchRooms(
        page: params.currentPage,
        countryId: params.countryId,
        filter: type_,
      ),
    );
    return BaseResponse<List<RoomModel>>.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>).map((element) => RoomModel.fromJson(element)).toList(),
    );
  }

  @override
  Future<BaseResponse<CreateRoomModel>> createRoom({required CreateRoomParameter creatRoomParameter}) async {
    FormData formData;
    if (creatRoomParameter.roomCover == null) {
      formData = FormData.fromMap({
        'room_name': creatRoomParameter.roomName,
        'room_description': creatRoomParameter.roomIntero,
        // Category is optional (owner decision, 2026-09-20): send an empty
        // string instead of null/omitting the key so the server's truthy
        // check (`$request->room_type`) reliably skips category assignment.
        'room_type': creatRoomParameter.roomType ?? '',
        'room_pass': creatRoomParameter.roomPassword,
        'type': creatRoomParameter.type,
      });
    } else {
      File file = creatRoomParameter.roomCover!;
      String fileName = file.path.split('/').last;
      formData = FormData.fromMap({
        "room_cover": await MultipartFile.fromFile(file.path, filename: fileName),
        'room_description': creatRoomParameter.roomIntero,
        'room_type': creatRoomParameter.roomType ?? '',
        'room_pass': creatRoomParameter.roomPassword,
        'room_name': creatRoomParameter.roomName,
        'type': creatRoomParameter.type,
      });
    }

    final response = await _dio.post(
      RoomEndPoints.createRoom,
      data: formData,
    );
    return BaseResponse<CreateRoomModel>.fromJson(
      response.data,
      fromJsonT: (json) => CreateRoomModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<List<RoomTypesModel>>> fetchAllTypesRoom() async {
    final response = await _dio.get(
      RoomEndPoints.fetchAllTypesRoom,
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>).map((element) => RoomTypesModel.fromJson(element)).toList(),
    );
  }
}
