part of 'text_field__bloc.dart';

abstract class TextFieldEvents extends Equatable {
  const TextFieldEvents();

  @override
  List<Object?> get props => [];
}

class StartRecord extends TextFieldEvents {
  const StartRecord();
}

class StopRecord extends TextFieldEvents {
  const StopRecord();
}

class CancelRecord extends TextFieldEvents {
  const CancelRecord();
}

class LockRecord extends TextFieldEvents {
  const LockRecord();
}

/// Pause an active recording, or resume a paused one.
class PauseResumeRecord extends TextFieldEvents {
  const PauseResumeRecord();
}

class TickCounter extends TextFieldEvents {
  const TickCounter();
}

class _EmitState extends TextFieldEvents {
  const _EmitState(this.apply);

  final TextFieldStates Function(TextFieldStates state) apply;
}
