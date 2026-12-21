import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import '../api/token_api.dart';
import 'device_id.dart';
import 'device_info.dart';

/// What the kit needs your server to mint, handed to your [UTDTokenProvider]. The token comes from ONE place: your own server, which holds
/// the project secret. The kit never mints on its own and holds no key that could.
///
/// Send the engine's `POST /api/v1/token` (see [enginePath]) with your `X-App-Secret`, from your server. [toTokenBody] is written by the
/// device: copy to the engine only the fields you allow (the room, the seats, the device facts), and set on your server who this user
/// is, the name, the picture, the role, the room's owner, `attributes` and `metadata`. The engine reads `user_id` before `identity`, so
/// a body forwarded as it is could name another user. Answer with the engine's JSON. See `doc/upgrade-4.0-token-provider.md`.
class UTDTokenRequest {
  const UTDTokenRequest({
    required this.identity,
    required this.roomName,
    required this.roomOwnerId,
    required this.type,
    required this.role,
    this.name,
    this.seatCount,
    this.seatMode,
    this.hostSeat,
    this.modeId,
    this.deviceId,
    this.imageUrl,
    this.metadata,
    this.attributes,
    this.rejoin = false,
    this.device = const <String, dynamic>{},
  });

  final String identity;
  final String roomName;
  final String roomOwnerId;
  final String type;
  final String role;
  final String? name;
  final int? seatCount;
  final String? seatMode;
  final int? hostSeat;
  final String? modeId;
  final String? deviceId;
  final String? imageUrl;
  final Map<String, dynamic>? metadata;
  final Map<String, String>? attributes;

  /// True for the token of a redial after a drop. Send the header `X-UTD-Reason: rejoin` to the engine on it ([engineHeaders]).
  final bool rejoin;

  /// The device facts the kit collected (`device_id`, `device_model`, `os`, `os_version`, `app_version`, `device_manufacturer`,
  /// `android_sdk`). Already inside [toTokenBody].
  final Map<String, dynamic> device;

  /// The engine route to call.
  String get enginePath => '/api/v1/token';

  /// Headers to add to the engine call (`X-UTD-Reason: rejoin` on a redial).
  Map<String, String> get engineHeaders => rejoin ? const {'X-UTD-Reason': 'rejoin'} : const {};

  UTDTokenRequest copyWith({bool? rejoin, String? deviceId, Map<String, dynamic>? device}) => UTDTokenRequest(
        identity: identity,
        roomName: roomName,
        roomOwnerId: roomOwnerId,
        type: type,
        role: role,
        name: name,
        seatCount: seatCount,
        seatMode: seatMode,
        hostSeat: hostSeat,
        modeId: modeId,
        deviceId: deviceId ?? this.deviceId,
        imageUrl: imageUrl,
        metadata: metadata,
        attributes: attributes,
        rejoin: rejoin ?? this.rejoin,
        device: device ?? this.device,
      );

  /// The body of `POST /api/v1/token`.
  Map<String, dynamic> toTokenBody() => {
        'identity': identity,
        'room_name': roomName,
        'type': type,
        'room_owner_id': roomOwnerId,
        if (name != null) 'name': name,
        'role': role,
        if (seatCount != null) 'seat_count': seatCount,
        if (seatMode != null) 'seat_mode': seatMode,
        if (hostSeat != null) 'host_seat': hostSeat,
        if (modeId != null) 'mode_id': modeId,
        if (deviceId != null && !device.containsKey('device_id')) 'device_id': deviceId,
        ...device,
        // Profile image URL, persisted server-side and shown in the dashboard.
        if (imageUrl != null) 'image': imageUrl,
        if (metadata != null) 'metadata': metadata,
        if (attributes != null) 'attributes': attributes,
      };

  /// JSON for the call from the device to YOUR server (`jsonEncode(request.toJson())`): `kind` (always 'room' in the kit), `rejoin`, the
  /// engine `path` and the engine `body` ready to forward to it.
  Map<String, dynamic> toJson() => {
        'kind': 'room',
        'rejoin': rejoin,
        'path': enginePath,
        'body': toTokenBody(),
      };
}

/// Your server's answer source: the ONLY way the kit gets a token. Given what the kit needs ([UTDTokenRequest]) it returns the engine's
/// answer (the JSON of `POST /api/v1/token` as a [UTDTokenResponse], `UTDTokenResponse.fromJson`). It runs on every join, every redial
/// and every renewal. Throw to refuse: the kit retries nothing on its own, and a final answer (a ban, a suspended project) stops its
/// loops. [utdTokenErrorFromResponse] turns the engine's refusal into the kit's own exceptions.
typedef UTDTokenProvider = Future<UTDTokenResponse> Function(UTDTokenRequest request);

/// Where the kit's tokens come from: the app's provider, always. It replays the arguments of the last [request] for a renewal or a redial
/// (an expired user token, or a session it has to re-establish) without asking the host app to repeat itself, and hands a final refusal to
/// [noteRefusal]. What stays here besides is the facts only the kit resolves (the device id and the device facts).
class UTDTokenSource {
  UTDTokenSource({
    required this.provider,
    required this.adopt,
    required this.noteRefusal,
  });

  /// The app's token function, read each time (the app may replace it).
  final UTDTokenProvider Function() provider;

  /// Applies a minted response (bearer, renewal schedule, prewarm).
  final void Function(UTDTokenResponse res) adopt;

  /// A refusal the engine called final must stop the loops before it reaches the caller.
  final void Function(Object error) noteRefusal;

  /// The arguments of the last [request].
  UTDTokenRequest? last;

  /// Whether a token can be asked for on its own (a previous [request] to replay).
  bool get canMint => last != null;

  /// Asks the provider for [req]. The stable per-install device id (single-active-session enforcement) and the device facts (dashboard)
  /// are resolved when the app did not pass them; both lookups start before either is awaited, and a cold platform channel never holds
  /// the request hostage for more than 150 ms (device facts are cosmetics; the id stays awaited).
  Future<UTDTokenResponse> request(
    UTDTokenRequest req, {
    String? deviceModel,
    String? os,
    String? osVersion,
    String? appVersion,
  }) async {
    final deviceIdFuture = req.deviceId != null ? Future<String>.value(req.deviceId) : UTDDeviceId.resolve();
    final infoFuture = UTDDeviceInfoCollector.collect();
    final deviceId = await deviceIdFuture;
    final info = await infoFuture.timeout(const Duration(milliseconds: 150), onTimeout: () => const UTDDeviceInfo());
    final model = deviceModel ?? info.deviceModel;
    final osName = os ?? info.os;
    final osVer = osVersion ?? info.osVersion;
    final appVer = appVersion ?? info.appVersion;
    final device = <String, dynamic>{
      'device_id': deviceId,
      if (model != null) 'device_model': model,
      if (osName != null) 'os': osName,
      if (osVer != null) 'os_version': osVer,
      if (appVer != null) 'app_version': appVer,
    };
    // The engine chooses this handset's audio settings from these two (the `audio_profile` of the answer). Android only; read once per
    // process and never block the request.
    try {
      await sdk.UTDDeviceIdentity.resolve();
      final maker = sdk.UTDDeviceIdentity.manufacturer;
      final api = sdk.UTDDeviceIdentity.androidSdk;
      if (maker != null) device['device_manufacturer'] = maker;
      if (api != null) device['android_sdk'] = api;
    } catch (_) {}

    final stored = req.copyWith(deviceId: deviceId, device: device);
    last = stored;
    final UTDTokenResponse res;
    try {
      res = await provider()(stored);
      if (res.token.isEmpty || res.url.isEmpty) throw UTDTokenException('Malformed token response from your token provider');
    } catch (e) {
      noteRefusal(e);
      rethrow;
    }
    adopt(res);
    return res;
  }

  /// Asks for a brand-new token for the room with the arguments of the last [request]. Always goes to the provider, never replays a stored
  /// token or URL: the engine assigns the media node per room. [replay] asks from the stored arguments (the controller passes its public
  /// [request] method, so a subclass that overrides it is still the one that asks). [rejoin] marks the request as the token of a redial
  /// after a drop (`request.rejoin`, and the `X-UTD-Reason: rejoin` header of the engine call): a provider that caches tokens must mint a
  /// fresh one for it.
  Future<UTDTokenResponse> mintFresh({Future<UTDTokenResponse> Function(UTDTokenRequest last)? replay, bool rejoin = false}) {
    final l = last;
    if (l == null) {
      throw StateError('No token can be requested yet: the kit asks your tokenProvider for the first token when a room is joined.');
    }
    return (replay ?? request)(l.copyWith(rejoin: rejoin));
  }
}
