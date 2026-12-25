import 'package:general/src/core/index.dart';

/// Endpoints owned by the room feature (moved out of the base constants).
abstract final class RoomEndPoints {
  static const String getConfigKey = "${EndPoints.baseURL}/config/keys-values";
  static const String rooms = "/rooms";

  /// The countries that have an open room now, with the count (`?with_rooms=1`); the answer is the resource collection `{data: [...]}`, biggest first, without the excluded region.
  static const String activeCountries = "${EndPoints.baseURL}/room-countries?with_rooms=1";
  static const String fetchAllTypesRoom = "${EndPoints.baseURL}/room_category/types";
  static const String createRoom = "${EndPoints.baseURL}/rooms/create";
  static const String reportUser = "${EndPoints.baseURL}/rooms/report-user";
  static const String removeBlock = "${EndPoints.baseURL}/rooms/remove-block";

  /// Saves the layout the host chose inside the room (`rooms.mode`), so the next session of the room comes back with it.
  static const String changeRoomMode = "${EndPoints.baseURL}/change_room_mode";

  static String fetchRooms({
    int? countryId,
    String? search,
    String? filter,
    int? page,
  }) =>
      "$rooms?page=$page&country_id=${countryId ?? ''}&search=${search ?? ''}&filter=${filter ?? ''}";
  static const String myRooms = "${EndPoints.baseURL}/rooms/mine";
  static const yallowBanner = "${EndPoints.baseURL}/rooms/yellow-banner";
  static const extraProfileData = "${EndPoints.baseURL}/users/data";
  static const String removePassRoom = "${EndPoints.baseURL}/rooms/remove_pass";
  static const String checkAdminOwner = "${EndPoints.baseURL}/rooms/check-admin-owner";
  // App-backend admin persistence (engine `changeRole` handles the live session;
  // these persist the admin list so it survives a full rejoin via enter_room).
  static const String addAdmin = "${EndPoints.baseURL}/rooms/add_admin_to_room";
  static const String removeAdmin = "${EndPoints.baseURL}/rooms/remove_admin";
  static const String roomAdmins = "${EndPoints.baseURL}/rooms/admins";
  static String chatTabs(String roomId) => "${EndPoints.baseURL}/rooms/$roomId/chat_tabs";
  /// Clears the chat of the room for everyone: the server checks the power and sends the frame itself.
  static const String clearChat = "${EndPoints.baseURL}/rooms/clear-chat";
  static String lockComments(String roomId) =>
      "${EndPoints.baseURL}/rooms/$roomId/comment_status";
  static const String clearMode = "${EndPoints.baseURL}/change-room-effect";
  static const String updateAdminPermissions =
      "${EndPoints.baseURL}/rooms/update_admin_permissions";
  ///Room
  static const String enterRoom = "${EndPoints.baseURL}/rooms/enter_room";
  static const String getRoomUsers = "${EndPoints.baseURL}/rooms/getRoomUsers";
  static const String topUrlInRoom = "${EndPoints.baseURL}/ranking/one-room";
  static String blockComments(String roomId, bool value) => "${EndPoints.baseURL}/";
  static String gamesImages(int type) => "${EndPoints.baseURL}/images?type=2";
  static String get roomSettings => "/room_settings";
  static const createMusic = "/music/create";
  static String deleteSong(int songId) => "/music/$songId/user";
  static const getMusic = "${EndPoints.baseURL}/music/all";
  static const getMyMusic = "${EndPoints.baseURL}/music/user";
  static String getUsers(List<String> users) =>
      "${EndPoints.baseURL}/users/details?users_ids=${users.join(",")}";
static String get generateUploadLink => "/generate-upload-link";
  static String getRoomUpdate({required String roomId}) =>
      "${EndPoints.baseURL}/rooms/$roomId/edit";
}
