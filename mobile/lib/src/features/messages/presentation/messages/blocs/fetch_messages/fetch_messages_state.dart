part of 'fetch_messages_bloc.dart';

class FetchMessagesState extends Equatable {
  final List<MessagesEntity> data;
  final bool? moveToMessage;
  final int? messageIdToMove;
  final int chatId;
  final String userId;
  final RequestState reqState;
  final ScrollController scrollController;
  final bool isPagination;
  final bool jumpMissed;

  /// The last read sequence when this conversation opened; null when nothing was unread.
  final int? unreadAfterSeq;

  const FetchMessagesState({
    this.data = const [],
    this.moveToMessage,
    this.userId = '-1',
    this.messageIdToMove,
    this.chatId = -1,
    this.reqState = RequestState.loading,
    required this.scrollController,
    this.isPagination=false,
    this.jumpMissed = false,
    this.unreadAfterSeq,
  });

  FetchMessagesState copyWith({
    List<MessagesEntity>? data,
    RequestState? reqState,
    bool? moveToMessage,
    bool? isPagination,
    bool? jumpMissed,
    int? messageIdToMove,
    int? chatId,
    ScrollController? scrollController,
    String? userId,
    int? unreadAfterSeq,
    bool clearUnreadAfter = false,
  }) {
    return FetchMessagesState(
        data: data ?? this.data,
        userId: userId ?? this.userId,
        reqState: reqState ?? this.reqState,
        moveToMessage: moveToMessage ?? this.moveToMessage,
        isPagination: isPagination ?? this.isPagination,
        jumpMissed: jumpMissed ?? this.jumpMissed,
        unreadAfterSeq: clearUnreadAfter ? null : (unreadAfterSeq ?? this.unreadAfterSeq),
        messageIdToMove: messageIdToMove ?? this.messageIdToMove,
        chatId: chatId ?? this.chatId,
        scrollController: scrollController ?? this.scrollController);
  }

  @override
  List<Object?> get props => [
        data,
        reqState,
        chatId,
        userId,
        messageIdToMove,
        moveToMessage,
        scrollController,
        isPagination,
        jumpMissed,
        unreadAfterSeq
      ];
}
