import 'package:general/src/core/index.dart';

class GroupChatParameter extends Equatable {
  final int groupId;
  final int chatRoomId;
  final String name;
  final String avatar;

  const GroupChatParameter({
    required this.groupId,
    required this.chatRoomId,
    this.name = '',
    this.avatar = '',
  });

  @override
  List<Object?> get props => [groupId, chatRoomId, name, avatar];
}
