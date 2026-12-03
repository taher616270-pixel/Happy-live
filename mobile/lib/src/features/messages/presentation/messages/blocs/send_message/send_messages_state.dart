part of 'send_messages_bloc.dart';

class SendMessagesState extends Equatable {
  final RequestState reqState;

  const SendMessagesState({
    this.reqState = RequestState.idle,
  });

  SendMessagesState copyWith({
    RequestState? reqState,
  }) {
    return SendMessagesState(
      reqState: reqState ?? this.reqState,
    );
  }

  @override
  List<Object?> get props => [
        reqState,
      ];
}
