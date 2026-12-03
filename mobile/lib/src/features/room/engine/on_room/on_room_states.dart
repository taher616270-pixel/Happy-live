import 'package:general/src/features/room/engine/models/background_model.dart';
import 'package:equatable/equatable.dart';

abstract class OnRoomStates extends Equatable {
  const OnRoomStates();

  @override
  List<Object?> get props => [];
}

class OnRoomInitialState extends OnRoomStates {
  const OnRoomInitialState();
}

class RemovePassRoomErrorState extends OnRoomStates {
  final String message;
  const RemovePassRoomErrorState({required this.message});
}

class RemovePassRoomSucssesState extends OnRoomStates {
  final String message;
  const RemovePassRoomSucssesState({required this.message});
}

class LockCommentsLoadingState extends OnRoomStates {}

class LockCommentsErrorState extends OnRoomStates {
  final String message;
  const LockCommentsErrorState({required this.message});
}

class LockCommentsSuccessState extends OnRoomStates {
  final String message;
  const LockCommentsSuccessState({required this.message});
}

class UnLockCommentsLoadingState extends OnRoomStates {}

class UnLockCommentsErrorState extends OnRoomStates {
  final String message;
  const UnLockCommentsErrorState({required this.message});
}

class UnLockCommentsSuccessState extends OnRoomStates {
  final String message;
  const UnLockCommentsSuccessState({required this.message});
}
