import 'package:general/src/core/index.dart';

class FetchMessagesParamsUC extends Equatable {
  final String? userId;
  final int? chatId;
  final List<int>? messageIds;
  final int? messageIdToMove;

  const FetchMessagesParamsUC(
      {this.chatId, this.userId, this.messageIds, this.messageIdToMove});

  @override
  List<Object?> get props => [userId, chatId, messageIds, messageIdToMove];
}
