import 'package:general/src/core/index.dart';
import 'package:general/src/features/messages/presentation/messages/blocs/text_field_bloc/text_field__bloc.dart';

part 'toggle_app_bar_event.dart';
part 'toggle_app_bar_state.dart';

class ToggleAppBarBloc extends Bloc<BaseToggleAppBarEvent, ToggleAppBarState> {
  ToggleAppBarBloc() : super(const ToggleAppBarState()) {
    on<InitAppBarEvent>(_initAppBarEvent);
    on<ToggleAppBarEvent>(_toggleEvent);
    on<ShowReplayBoxEvent>(_showReplayBoxEvent);
    on<SelectedMessagesEvent>(_selectedMessagesEvent);
  }

  void _toggleEvent(
    ToggleAppBarEvent event,
    Emitter<ToggleAppBarState> emit,
  ) {
    if (state.counter > 0) {
      emit(
        state.copyWith(
          isToggle: event.isToggle,
          isReplying: false,
          messageSelectionMap: state.messageSelectionMap..clear(),
          counter: 0,
          isReplayNull: true,
        ),
      );
    }
    emit(state.copyWith(isToggle: event.isToggle));
  }

  void _showReplayBoxEvent(
    ShowReplayBoxEvent event,
    Emitter<ToggleAppBarState> emit,
  ) {
    di<TextFieldBloc>().cancelRecord();
    emit(
      state.copyWith(
        isReplying: event.isReplying,
      ),
    );
  }

  void _selectedMessagesEvent(
    SelectedMessagesEvent event,
    Emitter<ToggleAppBarState> emit,
  ) {
    final Map<int, MessageData> messages = Map.from(state.messageSelectionMap);
    final int? messageId = int.tryParse(event.messageId);
    if (messageId == null) return;

    if (messages.containsKey(messageId)) {
      messages.remove(messageId);
      int counter = state.counter - 1;

      final replayData = messages.length == 1 ? messages.values.first : null;

      emit(
        state.copyWith(
          messageSelectionMap: messages,
          counter: counter,
          replay: replayData,
        ),
      );
    } else {
      final newMessageData = MessageData(
        senderId: event.senderId,
        isSelected: true,
        url: event.url ?? "",
        message: event.message,
        messageType: event.messageType,
        messageId: event.messageId,
        createdAt: event.createdAt,
      );
      messages[messageId] = newMessageData;
      int counter = state.counter + 1;

      final replayData = messages.length == 1 ? messages.values.first : null;

      emit(
        state.copyWith(
          messageSelectionMap: messages,
          counter: counter,
          replay: replayData,
        ),
      );
    }

    if (state.counter == 0) {
      messages.clear();
      emit(_cleared(messages));
    }
  }

  void _initAppBarEvent(
    InitAppBarEvent event,
    Emitter<ToggleAppBarState> emit,
  ) {
    Map<int, MessageData>? messages;
    if (state.messageSelectionMap.isNotEmpty) {
      messages = Map.from(state.messageSelectionMap);
      messages.clear();
    }
    emit(_cleared(messages));
  }

  ToggleAppBarState _cleared(Map<int, MessageData>? messages) => state.copyWith(
        messageSelectionMap: messages,
        isReplayNull: true,
        counter: 0,
        isReplying: false,
        isToggle: false,
      );

  List<int> messagesId() => state.messageSelectionMap.keys.toList();
}
