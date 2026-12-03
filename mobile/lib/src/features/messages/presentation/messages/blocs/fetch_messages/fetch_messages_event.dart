part of 'fetch_messages_bloc.dart';

abstract class BaseFetchMessagesEvent extends Equatable {
  const BaseFetchMessagesEvent();

  @override
  List<Object?> get props => [];
}

final class FetchMessagesEvent extends BaseFetchMessagesEvent {
  final FetchMessagesParamsUC params;
  final bool isLoading;
  final bool isFirstPage;

  const FetchMessagesEvent(
      {required this.params, this.isLoading = true, this.isFirstPage = false});
  @override
  List<Object?> get props => [params, isLoading, isFirstPage];
}

/// The message a search hit pointed at is not in the chat any more (or not reachable): the page tells the person.
final class JumpTargetMissedEvent extends BaseFetchMessagesEvent {
  const JumpTargetMissedEvent();
}

final class AddListenerEvent extends BaseFetchMessagesEvent {
  final FetchMessagesParamsUC params;
  const AddListenerEvent({required this.params});

  @override
  List<Object?> get props => [params];
}

final class RemoveListenerEvent extends BaseFetchMessagesEvent {
  final FetchMessagesParamsUC params;
  const RemoveListenerEvent({required this.params});

  @override
  List<Object?> get props => [params];
}

final class RetrySendMessageEvent extends BaseFetchMessagesEvent {
  final MessagesEntity failedMessage;
  const RetrySendMessageEvent({required this.failedMessage});

  @override
  List<Object?> get props => [failedMessage];
}

final class DiscardFailedMessageEvent extends BaseFetchMessagesEvent {
  final String clientKey;
  const DiscardFailedMessageEvent({required this.clientKey});

  @override
  List<Object?> get props => [clientKey];
}

final class CloseMessagesEvent extends BaseFetchMessagesEvent {
  const CloseMessagesEvent();
}

final class LocalDeleteMessagesEvent extends BaseFetchMessagesEvent {
  final FetchMessagesParamsUC params;

  final bool forEveryone;

  const LocalDeleteMessagesEvent({required this.params, this.forEveryone = false});
  @override
  List<Object?> get props => [params, forEveryone];
}

final class LocalUpdateReactMessagesEvent extends BaseFetchMessagesEvent {
  final String reactType;

  final int? messageId;

  const LocalUpdateReactMessagesEvent({required this.reactType, this.messageId});
  @override
  List<Object?> get props => [reactType, messageId];
}

final class RealtimeMessagesUpdatedEvent extends BaseFetchMessagesEvent {
  final List<db.Message> messages;
  const RealtimeMessagesUpdatedEvent(this.messages);
  @override
  List<Object?> get props => [messages];
}

final class JumpToMessageEvent extends BaseFetchMessagesEvent {
  final int messageId;
  const JumpToMessageEvent(this.messageId);
  @override
  List<Object?> get props => [messageId];
}

final class ClearJumpTargetEvent extends BaseFetchMessagesEvent {
  const ClearJumpTargetEvent();
}
