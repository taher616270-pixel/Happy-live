import 'package:general/src/core/index.dart';

abstract final class ChatsEndPoints {
  static String get userAppSetting => "${EndPoints.baseURL}/user-app-setting";
  static const String configKeys = "${EndPoints.baseURL}/config/keys-values";
  static const String contactsMatch = "${EndPoints.baseURL}/contacts/match";
  static String makeReact = "${EndPoints.baseURL}/Chat-Message-React";
  static const String closeChat = "${EndPoints.baseURL}/close-chat";
  static String userOnline(String userId) {
    return "${EndPoints.baseURL}/user-status/$userId";
  }
  static String get sendMessageAll => "${EndPoints.baseURL}/invite-room";
  static String deleteMessage(
    String deleteType,
  ) {
    if (deleteType == "for_me") {
      return "${EndPoints.baseURL}/delete-Chat-Message-ForMe";
    } else {
      return "${EndPoints.baseURL}/delete-Chat-Message";
    }
  }
  static String deleteChat(int userId) {
    return "${EndPoints.baseURL}/Chat-room/$userId";
  }
  static String markRoomRead(int chatRoomId) {
    return "${EndPoints.baseURL}/Chat-room/$chatRoomId/read";
  }
  static String editMessage(int serverMessageId) => "${EndPoints.baseURL}/Chat-Message/$serverMessageId";
  static String pinRoom(int chatRoomId) => "${EndPoints.baseURL}/Chat-room/$chatRoomId/pin";
  static String clearRoom(int chatRoomId) => "${EndPoints.baseURL}/Chat-room/$chatRoomId/clear";
  static const String reportChat = "${EndPoints.baseURL}/chat/report";
  static const String linkPreview = "${EndPoints.baseURL}/chat/link-preview";
  static String get generateUploadChatVideoLink => "/chatVideo";
  static const String ensureChatRoom = "${EndPoints.baseURL}/Chat-room/ensure";
  static String roomMessagesBefore(int roomId, int beforeSeq,
          {int limit = 30}) =>
      "${EndPoints.domainURL}/api/v1/rooms/$roomId/messages?before_seq=$beforeSeq&limit=$limit";
  static String roomMessagesSince(int roomId, int sinceSeq) =>
      "${EndPoints.domainURL}/api/v1/rooms/$roomId/messages?since_seq=$sinceSeq";
  static const String sendMessage = "${EndPoints.baseURL}/Chat-Message";
  static const String syncRooms = "${EndPoints.domainURL}/api/v1/sync/rooms";
  static String groupSendMessage(int groupId) =>
      "${EndPoints.baseURL}/groups/$groupId/messages";
  static String channelSendMessage(int channelId) =>
      "${EndPoints.baseURL}/channels/$channelId/messages";
}
