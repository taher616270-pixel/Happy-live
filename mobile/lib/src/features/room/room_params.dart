import 'package:general/src/components/id_look/id_look_entity.dart';
import 'dart:io';

import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/model/my_data_model.dart';

class ParameterUpdate extends Equatable {
  final String ownerId;
  final String? roomId;
  final String? roomName;
  final String? freeMic;
  final File? roomCover;
  final String? roomBackgroundId;
  final String? roomDescription;
  final String? roomPass;
  final String? roomType;
  final String? roomClass;
  final String? change;
  final String? roomVideoType;

  const ParameterUpdate({
    required this.ownerId,
    this.roomName,
    this.freeMic,
    this.roomCover,
    this.roomBackgroundId,
    this.roomDescription,
    this.roomPass,
    this.roomType,
    this.roomClass,
    this.change,
    this.roomId,
    this.roomVideoType,
  });

  @override
  List<Object?> get props => [
        ownerId,
        roomName,
        freeMic,
        roomCover,
        roomBackgroundId,
        roomDescription,
        roomPass,
        roomType,
        roomClass,
        change,
        roomVideoType,
        roomId
      ];
}

class TopParameterInRoom extends Equatable {
  final String date;
  final String innerType;
  final String? roomId;

  const TopParameterInRoom({
    required this.date,
    required this.innerType,
    this.roomId,
  });

  @override
  List<Object?> get props => [date, roomId];
}

class EnterRoomParameter extends Equatable {
  final String roomId;
  final String? roomPassword;
  final bool? ignoreRoomPassword;
  final int isVip;

  const EnterRoomParameter(
      {required this.isVip,
      required this.roomId,
      this.roomPassword,
      this.ignoreRoomPassword});

  @override
  List<Object?> get props => [roomId, roomPassword, ignoreRoomPassword];
}

class LockCommentsParameter extends Equatable {
  final String roomId;
  final int status;

  const LockCommentsParameter({
    required this.roomId,
    required this.status,
  });

  @override
  List<Object?> get props => [
        roomId,
        status,
      ];
}

class BlockCommentsParameter extends Equatable {
  final String ownerId;
  final String roomId;
  final bool value;

  const BlockCommentsParameter({
    required this.ownerId,
    required this.roomId,
    required this.value,
  });

  @override
  List<Object?> get props => [ownerId, roomId, value];
}

class CheckAdminOwnerParam extends Equatable {
  final String? roomId;
  final String? type;

  const CheckAdminOwnerParam({
    this.roomId,
    this.type,
  });

  @override
  List<Object?> get props => [roomId, type];
}

enum TypeGetRooms {
  global,
  popular,
  following,
  friends,
  lastCreate,
  follow
}

class RoomsParameterUC extends Equatable {
  final int? countryId;
  final int? currentPage;
  final TypeGetRooms? type;

  const RoomsParameterUC({this.countryId, this.currentPage, this.type});

  @override
  List<Object?> get props => [countryId, currentPage, type];
}

class CreateRoomParameter extends Equatable {
  final String? roomIntero;
  final File? roomCover;
  final String? roomType;
  final String? roomName;
  final String? roomPassword;
  final String? type;

  const CreateRoomParameter({
    this.roomName,
    this.roomIntero,
    this.roomCover,
    this.roomPassword,
    this.type,
    this.roomType,
  });

  @override
  List<Object?> get props =>
      [id, roomIntero, roomCover, roomType, roomPassword, roomName, type];
}

class AddAdminParameter extends Equatable {
  final String roomId;
  final String? userId;

  /// Granular admin permission keys; null = ALL powers (legacy default).
  final List<String>? permissions;

  const AddAdminParameter({
    required this.roomId,
    this.userId,
    this.permissions,
  });

  @override
  List<Object?> get props => [roomId, userId, permissions];
}

class RemoveAdminParameter extends Equatable {
  final String roomId;
  final String? userId;

  const RemoveAdminParameter({
    required this.roomId,
    this.userId,
  });

  @override
  List<Object?> get props => [roomId, userId];
}

class RoomParameter {
  final MyDataModel myDataModel;
  final Object? entryPayload;
  final bool isHost;
  final bool isLocked;
  final bool? isGame;
  final bool? fromDynamicLink;
  final bool? isExit;
  final String roomId;
  final String ownerId;
  final String? specialIdImage;
  final ImageColorEntity? imageColorEntity;

  const RoomParameter({
    required this.myDataModel,
    required this.isHost,
    required this.isLocked,
    required this.roomId,
    required this.ownerId,
    this.isGame,
    this.fromDynamicLink,
    this.isExit,
    this.entryPayload,
    this.specialIdImage,
    this.imageColorEntity,
  });

  /// What the stream route takes: plain values, so the stream screen never names this class.
  Map<String, Object?> toStreamArgs() => {
        'myData': myDataModel,
        'streamId': roomId,
        'ownerId': ownerId,
        'isHost': isHost,
        'isLocked': isLocked,
      };
}
