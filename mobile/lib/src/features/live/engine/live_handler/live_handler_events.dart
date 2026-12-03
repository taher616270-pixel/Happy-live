import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';

abstract class LiveHandlerEvents extends Equatable {}

class EnterLiveEvent extends LiveHandlerEvents {
  final String streamId;
  final BuildContext context;

  EnterLiveEvent(this.context, {required this.streamId});

  @override
  List<Object?> get props => [streamId];
}

class EmitCachedLiveDataEvent extends LiveHandlerEvents {
  final StreamModel room;

  EmitCachedLiveDataEvent(this.room);

  @override
  List<Object?> get props => [room];
}

class ResetLiveHandlerEvent extends LiveHandlerEvents {
  @override
  List<Object?> get props => [];
}
