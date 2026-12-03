import 'package:general/src/core/index.dart';

class MessagesParameter extends Equatable {
  final String userId;
  final String name;
  final String image;
  final bool hasColorName;

  final Map<String, Object?> extras;

  final int? conversationId;

  final int? messageIdToMove;

  const MessagesParameter({
    required this.name,
    required this.image,
    required this.userId,
    this.extras = const <String, Object?>{},
    this.conversationId,
    this.messageIdToMove,
    required this.hasColorName,
  });

  @override
  List<Object?> get props => [
        name,
        image,
        userId,
        hasColorName,
        extras,
        conversationId,
        messageIdToMove,
      ];
}
