/// Response model returned by the UTD Stream Engine token generation API.
///
/// Contains the RTC [token], server [url], and resolved [roomName].
class UTDTokenResponse {
  final String token;
  final String url;
  final String roomName;

  /// Per-user bearer (engine `user_token`) used for server-verified moderation/WS. Empty in
  /// legacy responses that predate it.
  final String userToken;

  /// Lifetime of [userToken] in SECONDS (engine `user_token_expires_in`), or
  /// null on engines that do not send it. The kit renews the bearer at 80% of
  /// this, so a long room visit never reaches the point where the engine
  /// starts refusing privileged calls.
  final int? userTokenExpiresIn;

  /// Initial seat snapshot embedded by newer engines
  /// (`{count, mode, mode_id, seats, ...}` — same shape as `_seat_update`), so
  /// the seat grid can be painted at token receipt without waiting for the RTC
  /// connect or an extra GET /seats round trip. Null on older engines.
  final Map<String, dynamic>? seats;

  /// The audio settings the engine chose for this device (`audio_profile`: `profile_id`, `settings`, `fallbacks`), raw, or null from an
  /// engine that does not send them. [UTDRoomController.adoptTokenResponse] hands it to the audio engine before the first dial.
  final Map<String, dynamic>? audioProfile;

  /// True when the engine says this member is muted in the chat of the room (`chat_muted` of the answer; absent for everybody else), so the
  /// composer is closed from the first moment.
  final bool chatMuted;

  UTDTokenResponse({
    required this.token,
    required this.url,
    required this.roomName,
    this.userToken = '',
    this.userTokenExpiresIn,
    this.seats,
    this.audioProfile,
    this.chatMuted = false,
  });

  factory UTDTokenResponse.fromJson(Map<String, dynamic> json) {
    // The engine uses snake_case everywhere else; accept both and never let an
    // unguarded cast throw a TypeError (which would bypass the 403 ban handler
    // and be misreported as a connection failure). roomName is not consumed by
    // any caller, so its parse must be especially harmless.
    final rawSeats = json['seats'];
    return UTDTokenResponse(
      token: (json['token'] ?? '') as String,
      url: (json['url'] ?? '') as String,
      roomName: (json['room_name'] ?? json['roomName'] ?? '') as String,
      userToken: (json['user_token'] ?? json['userToken'] ?? '') as String,
      userTokenExpiresIn: _asPositiveInt(
        json['user_token_expires_in'] ?? json['userTokenExpiresIn'],
      ),
      seats: rawSeats is Map<String, dynamic> ? rawSeats : null,
      audioProfile: json['audio_profile'] is Map ? Map<String, dynamic>.from(json['audio_profile'] as Map) : null,
      chatMuted: json['chat_muted'] == true,
    );
  }
}

/// The engine sends the lifetime as a number, but a JSON body that travelled
/// through a gateway can deliver it as a string — and a lifetime that parses to
/// null silently disables the renewal it exists to drive.
int? _asPositiveInt(Object? value) {
  final parsed = value is num
      ? value.toInt()
      : (value is String ? int.tryParse(value.trim()) : null);
  if (parsed == null || parsed <= 0) return null;
  return parsed;
}
