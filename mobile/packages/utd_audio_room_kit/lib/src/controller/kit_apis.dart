import '../api/ban_api.dart';
import '../api/chat_mute_api.dart';
import '../api/comment_api.dart';
import '../api/quality_api.dart';
import '../api/role_api.dart';
import '../api/seat_api.dart';
import '../api/speaker_api.dart';
import '../api/utd_api_client.dart';

/// The engine API clients the kit talks to, built together by `initApi` and released together on dispose. Moved out
/// of `UTDRoomController` unchanged in behaviour.
class UTDKitApis {
  /// App ID for the UTD Stream Engine (e.g. "9325906999").
  String? appId;

  /// Per-user bearer your server minted; re-applied to rebuilt clients on [init] so the session
  /// survives restore-from-minimize (which re-inits without asking for a token again).
  String? lastUserToken;

  /// In-room engine host client (seats, speakers, bans, roles).
  UTDApiClient? apiClient;

  UTDSeatApi? seatApi;
  UTDSpeakerApi? speakerApi;
  UTDBanApi? banApi;
  UTDChatMuteApi? chatMuteApi;
  UTDRoleApi? roleApi;
  UTDCommentApi? commentApi;
  UTDQualityApi? qualityApi;

  void init({
    required String baseUrl,
    required String? appId,
  }) {
    this.appId = appId;
    // In-room calls authenticate with the per-user bearer your server minted, applied after the first token.
    final api = apiClient = UTDApiClient(baseUrl: baseUrl, appId: appId);
    seatApi = UTDSeatApi(api);
    speakerApi = UTDSpeakerApi(api);
    banApi = UTDBanApi(api);
    chatMuteApi = UTDChatMuteApi(api);
    roleApi = UTDRoleApi(api);
    commentApi = UTDCommentApi(api);
    qualityApi = UTDQualityApi(api);
  }

  /// Applies the per-user bearer returned by the token flow to every client, so seat/speaker/ban/role/comment
  /// calls authenticate as the verified user.
  void applyUserToken(String userToken) {
    if (userToken.isEmpty) return;
    lastUserToken = userToken;
    apiClient?.updateToken(userToken);
  }

  void dispose() {
    apiClient?.dispose();
    apiClient = null;
    seatApi = null;
    speakerApi = null;
    banApi = null;
    chatMuteApi = null;
    roleApi = null;
    commentApi = null;
    qualityApi = null;
  }
}
