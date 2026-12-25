import 'package:general/src/features/room/engine/models/enter_room_model.dart';
import 'package:equatable/equatable.dart';

abstract class RoomHandlerStates extends Equatable {}

class InitialHandlerRoomStates extends RoomHandlerStates {
  @override
  List<Object?> get props => [];
}

class EnterRoomErrorMessageState extends RoomHandlerStates {
  final String errorMessage;

  /// The room is locked and no password was sent with the entry.
  final bool needsPassword;

  EnterRoomErrorMessageState({required this.errorMessage, this.needsPassword = false});

  @override
  List<Object?> get props => [errorMessage, needsPassword];
}

class EnterRoomLaoding extends RoomHandlerStates {
  EnterRoomLaoding();

  @override
  List<Object?> get props => [];
}

class EnterRoomSuccesMessageState extends RoomHandlerStates {
  final EnterRoomModel room;
  final int _timestamp;

  EnterRoomSuccesMessageState({
    required this.room,
  }) : _timestamp = DateTime.now().microsecondsSinceEpoch;

  @override
  List<Object?> get props => [room, _timestamp];
}
