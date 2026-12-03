part of 'toggle_app_bar_bloc.dart';

class ToggleAppBarState extends Equatable {
  final bool isToggle, isReplying;
  final int counter;
  final Map<int, MessageData> messageSelectionMap;
  final MessageData? replay;

  const ToggleAppBarState({this.isToggle = false,
    this.isReplying = false,
    this.counter = 0,
    this.messageSelectionMap = const {},
    this.replay,
  });

  ToggleAppBarState copyWith({
    bool? isToggle,
    bool? isReplying,
    int? counter,
    Map<int, MessageData>? messageSelectionMap,
    MessageData? replay,
    bool isReplayNull = false,
  }) {
    return ToggleAppBarState(
      isToggle: isToggle ?? this.isToggle,
      isReplying: isReplying ?? this.isReplying,
      counter: counter ?? this.counter,
      messageSelectionMap: messageSelectionMap ?? this.messageSelectionMap,
      replay: isReplayNull ? null : replay ?? this.replay,
    );
  }

  @override
  List<Object?> get props => [
        isToggle,
        isReplying,
        counter,
        messageSelectionMap,
        replay,
      ];
}

class MessageData extends Equatable {
  final String? senderId;
  final String? messageId;
  final bool isSelected;
  final String? url;
  final String? message;
  final String? messageType;
  final String? createdAt;

  const MessageData({
     this.senderId,
     this.messageId,
    this.isSelected = false,
     this.url,
     this.message,
     this.messageType,
     this.createdAt,
  });

  @override
  List<Object?> get props => [
        senderId,
        messageId,
        isSelected,
        url,
        message,
        messageType,
        createdAt,
      ];
}
