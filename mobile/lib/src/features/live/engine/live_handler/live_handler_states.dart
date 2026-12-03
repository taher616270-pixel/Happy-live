import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:equatable/equatable.dart';

abstract class LiveHandlerStates extends Equatable {}

class InitialHandlerLiveStates extends LiveHandlerStates {
  @override
  List<Object?> get props => [];
}

class EnterLiveErrorMessageState extends LiveHandlerStates {
  final String errorMessage;

  EnterLiveErrorMessageState({required this.errorMessage});

  @override
  List<Object?> get props => [errorMessage];
}

class EnterLiveLoading extends LiveHandlerStates {
  EnterLiveLoading();

  @override
  List<Object?> get props => [];
}

class EnterLiveSuccesMessageState extends LiveHandlerStates {
  final StreamModel room;
  final int _timestamp;

  EnterLiveSuccesMessageState({
    required this.room,
  }) : _timestamp = DateTime.now().microsecondsSinceEpoch;

  @override
  List<Object?> get props => [room, _timestamp];
}
