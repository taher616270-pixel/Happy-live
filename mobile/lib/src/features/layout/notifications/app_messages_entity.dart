// ConversationEntity


// AppMessagesEntity
import 'package:general/src/core/index.dart';
//
// class SystemAndOfficialMessagesEntity extends Equatable {
//   final List<MessageDataEntity>? systemEntity;
//
//   const SystemAndOfficialMessagesEntity({required this.systemEntity});
//
//   @override
//   List<Object?> get props => [systemEntity];
// }


// MessageDataEntity
class SystemAndOfficialMessagesEntity extends Equatable {
  final String title;
  final String img;
  final String content;
  final String url;
  final String created;

  /// When it was sent, in local time; null when the server gave no readable date.
  final DateTime? createdAt;
  final String updated;
  final int fromUserId;
  final int id;
  final int userId;
  final int type;
  final bool isRead;

  /// The kind the server tagged the row with, and what it sent along; empty when it sent none.
  final String kind;
  final Map<String, dynamic> payload;

  const SystemAndOfficialMessagesEntity({
    required this.title,
    required this.img,
    required this.content,
    required this.url,
    required this.created,
    this.createdAt,
    required this.updated,
    required this.id,
    required this.userId,
    required this.type,
    required this.fromUserId,
    this.isRead = true,
    this.kind = '',
    this.payload = const <String, dynamic>{},
  });

  @override
  List<Object?> get props => [
    title,
    img,
    content,
    url,
    created,
    createdAt,
    updated,
    id,
    userId,
    type,
    fromUserId,
    isRead,
    kind,
    payload
  ];
}
