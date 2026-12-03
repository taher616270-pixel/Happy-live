import 'package:general/src/features/chats/common/messages_parameter.dart';
import 'package:general/src/features/chats/chats_routes.dart';
import 'package:general/src/features/chats/domain/group_chat_parameter.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/chats/data/engine/in_app_chat_notifier.dart';

typedef PushDestination = ({String route, Object? arguments});

/// The `message-type` of the alert of a message, one per kind of room (server: `Modules/Chat/Support/PushTypes.php`). The app opens the
/// conversation by it; the kind of the message (text, picture...) is not on the alert.
const String directMessagePushType = 'chat-message';
const String groupMessagePushType = 'chat-group-message';
const String channelMessagePushType = 'chat-channel-message';

/// A group or a channel is opened by its own number (`group_id`, `channel_id`), and its messages by the number of its room
/// (`chat_room_id`): they are two numbers, and the one is not found by the other.
PushDestination _roomDestination(Map<String, dynamic> data, {required String idKey, required String route}) {
  final roomId = pushRoomId(data);
  final id = int.tryParse('${data[idKey] ?? ''}');
  if (roomId == null || roomId <= 0 || id == null || id <= 0) {
    return (route: ChatsRoutes.chatsPage, arguments: null);
  }
  return (
    route: route,
    arguments: GroupChatParameter(groupId: id, chatRoomId: roomId, avatar: '${data['image'] ?? ''}'),
  );
}

PushDestination groupChatPushDestination(Map<String, dynamic> data) =>
    _roomDestination(data, idKey: 'group_id', route: ChatsRoutes.groupChatDetailScreen);

PushDestination channelChatPushDestination(Map<String, dynamic> data) =>
    _roomDestination(data, idKey: 'channel_id', route: ChatsRoutes.channelChatDetailScreen);

/// The sender of a private message, the `user` of the alert.
Map<String, dynamic> _senderOf(Map<String, dynamic> data) {
  final user = data['user'];
  return user is Map ? Map<String, dynamic>.from(user) : const {};
}

PushDestination directChatPushDestination(Map<String, dynamic> data) {
  final user = _senderOf(data);
  final peerId = '${user['user_id'] ?? ''}';
  if (peerId.isEmpty) {
    return (route: ChatsRoutes.chatsPage, arguments: null);
  }
  return (
    route: ChatsRoutes.messages,
    arguments: MessagesParameter(
      userId: peerId,
      name: '${user['name'] ?? ''}',
      image: '${user['image'] ?? ''}',
      hasColorName: user['has_color_name'] == true,
      conversationId: pushRoomId(data),
    ),
  );
}

void _go(NavigatorState nav, PushDestination d) =>
    nav.pushNamed(d.route, arguments: d.arguments);

int? pushRoomId(Map<String, dynamic> data) => int.tryParse(
    '${data['chat_room_id'] ?? ''}');

int? directPushSenderId(Map<String, dynamic> data) =>
    int.tryParse('${_senderOf(data)['user_id'] ?? ''}');

bool _roomOnScreen(Map<String, dynamic> data) {
  final id = pushRoomId(data);
  return id != null && InAppChatNotifier.instance.activeGroupRoomId == id;
}

final NotificationRoute directChatPushRoute = NotificationRoute(
  id: directMessagePushType,
  feature: 'chat',
  alreadyOnScreen: (data) {
    final id = directPushSenderId(data);
    return id != null && InAppChatNotifier.instance.activePeerUserId == id;
  },
  open: (nav, data) => _go(nav, directChatPushDestination(data)),
);

final NotificationRoute groupChatPushRoute = NotificationRoute(
  id: groupMessagePushType,
  feature: 'chat_groups',
  alreadyOnScreen: _roomOnScreen,
  open: (nav, data) => _go(nav, groupChatPushDestination(data)),
);

final NotificationRoute channelChatPushRoute = NotificationRoute(
  id: channelMessagePushType,
  feature: 'chat_channels',
  alreadyOnScreen: _roomOnScreen,
  open: (nav, data) => _go(nav, channelChatPushDestination(data)),
);

final PushPayloadReader chatPushPayloadReader = PushPayloadReader(
  id: 'chat',
  feature: 'chat',
  typeOf: (raw) => raw['channel_id'] != null && raw['user_name'] != null && raw['to_user_id'] != null ? 'system-msg' : null,
);

final NotificationRoute systemMessagePushRoute = NotificationRoute(
  id: 'system-msg',
  feature: 'chat',
  open: (nav, data) => nav.pushNamed(ChatsRoutes.adminContactScreen),
);
