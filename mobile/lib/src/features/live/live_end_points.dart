import 'package:general/src/core/index.dart';

/// Endpoints owned by the live feature (moved out of the base constants).
abstract final class LiveEndPoints {
  /// A broadcast is a stream: its calls are under `live/streams`, keyed by `stream_id`.
  static const String endLive = "${EndPoints.baseURL}/live/streams/end";
  static const String taps = "${EndPoints.baseURL}/live/streams/taps";
  /// A viewer joins a stream (counted once; the host is not a viewer): `StreamResource` + `taps_total`.
  static String enter(String streamId) => "${EndPoints.baseURL}/live/streams/$streamId/enter";

  /// The engine token for a stream; the role comes from the stream's row.
  static String token(String streamId) => "${EndPoints.baseURL}/live/streams/$streamId/token";
  static const String extraProfileData = "${EndPoints.baseURL}/users/data";
  /// The streams on air (`GET`), start a stream (`POST`).
  static const String streams = "${EndPoints.baseURL}/live/streams";

  /// The reader's friends who are on air now (same shape as the list).
  static const String friendsOnAir = "${EndPoints.baseURL}/live/streams/friends";

  /// The streams on air of the people the reader follows (same shape as the list; empty until the server has the follows).
  static const String followedOnAir = "${EndPoints.baseURL}/live/streams/followed";

  /// What the broadcast page draws (`GET`, `{show_voice_rooms: bool}`): the panel's switch for listing the live voice rooms beside the streams.
  static const String listOptions = "${EndPoints.baseURL}/live/streams/options";

  /// The voice rooms that are on now (`GET`, paged): listed on the broadcast page only while [listOptions] says so. The rooms own this url; the broadcast only reads it.
  static String voiceRooms(int page) => "${EndPoints.baseURL}/rooms?page=$page";

  /// The countries that have a stream on air now, with how many (`[{country_id, streams}]`): the home's "Global" list.
  static const String countriesOnAir = "${EndPoints.baseURL}/live/streams/countries";

  /// Edit a stream (`PATCH`: title, intro, cover, chat_tabs_enabled; its owner only).
  static String stream(String streamId) => "${EndPoints.baseURL}/live/streams/$streamId";

  /// The stream's admins: `GET` the list, `POST {user_id, permissions?}` add (its owner only).
  static String admins(String streamId) => "${EndPoints.baseURL}/live/streams/$streamId/admins";

  /// One admin: `PATCH {permissions}` change the powers, `DELETE` remove (its owner only).
  static String admin(String streamId, String userId) =>
      "${EndPoints.baseURL}/live/streams/$streamId/admins/$userId";
  /// Take a person out of the stream (`POST {user_id, type: kick|ban, minutes}`; its owner, or an admin with kick_from_room / ban_users).
  static String kick(String streamId) => "${EndPoints.baseURL}/live/streams/$streamId/kick";

  /// Who is banned from the stream and until when (`GET`: `[{user_id, name, expires_at}]`; its owner, or an admin with ban_users).
  static String bans(String streamId) => "${EndPoints.baseURL}/live/streams/$streamId/bans";

  /// Lift a ban (`DELETE`; same people as [kick]).
  static String ban(String streamId, String userId) =>
      "${EndPoints.baseURL}/live/streams/$streamId/bans/$userId";
  /// Report a person met inside a broadcast (`POST {user_id, type, details, image?}`).
  static const String reports = "${EndPoints.baseURL}/live/reports";
  static String usersDetails(List<String> users) =>
      "${EndPoints.baseURL}/users/details?users_ids=${users.join(",")}";
  static String getRoomUpdate({required String roomId}) =>
      "${EndPoints.baseURL}/rooms/$roomId/edit";
}
