/// PK battle state — the client-side mirror of the engine's `battleView` shape
/// (see `pkManager.battleView`). The engine is the single source of truth for
/// lifecycle + score; this model only renders what the engine broadcasts.
///
/// Wire shape (snake_case, from `/api/v1/pk` REST + `_pk_*` data messages):
/// ```
/// { battle_id, status, room_a, host_a, host_a_name, room_b, host_b,
///   host_b_name, score_a, score_b, duration_seconds, winner, end_reason,
///   started_at, ends_at, ended_at, metadata }
/// ```
library;

/// Lifecycle status of a battle. Mirrors the engine's `pk_battles.status`.
enum UTDPkStatus {
  /// Invite sent, awaiting the target host's accept/reject (TTL 60s server-side).
  inviting,

  /// Both hosts publishing cross-room; score counting; clock running.
  active,

  /// Ended (timer, host end, or host left) — [UTDPkBattle.winner] is set.
  ended,

  /// Target host declined the invite.
  rejected,

  /// Inviter withdrew the invite before it was answered.
  cancelled,

  /// Invite TTL elapsed with no answer.
  expired,

  /// Unrecognized status (forward-compat guard).
  unknown;

  static UTDPkStatus fromWire(String? s) {
    switch (s) {
      case 'inviting':
        return UTDPkStatus.inviting;
      case 'active':
        return UTDPkStatus.active;
      case 'ended':
        return UTDPkStatus.ended;
      case 'rejected':
        return UTDPkStatus.rejected;
      case 'cancelled':
        return UTDPkStatus.cancelled;
      case 'expired':
        return UTDPkStatus.expired;
      default:
        return UTDPkStatus.unknown;
    }
  }

  /// A battle that is still live on-screen (invite pending or in progress).
  bool get isLive =>
      this == UTDPkStatus.inviting || this == UTDPkStatus.active;

  /// A battle that has reached a final state (no further updates expected).
  bool get isTerminal =>
      this == UTDPkStatus.ended ||
      this == UTDPkStatus.rejected ||
      this == UTDPkStatus.cancelled ||
      this == UTDPkStatus.expired;
}

/// Winner side of a finished battle.
enum UTDPkWinner {
  a,
  b,
  draw,
  none;

  static UTDPkWinner fromWire(String? s) {
    switch (s) {
      case 'a':
        return UTDPkWinner.a;
      case 'b':
        return UTDPkWinner.b;
      case 'draw':
        return UTDPkWinner.draw;
      default:
        return UTDPkWinner.none;
    }
  }
}

/// Immutable snapshot of a PK battle. Rebuilt from each `_pk_update` /
/// `_pk_score` message and REST response — never mutated in place.
class UTDPkBattle {
  final String battleId;
  final UTDPkStatus status;

  /// Room A (the inviter's room) and its host identity/display name.
  final String roomA;
  final String hostA;
  final String hostAName;

  /// Room B (the invited room) and its host identity/display name.
  final String roomB;
  final String hostB;
  final String hostBName;

  /// Avatar URLs for the two hosts, or null when the engine did not send one.
  ///
  /// The opponent is in ANOTHER room, so the local participant list has no
  /// entry for them and no avatar to look up — their tile rendered blank for
  /// every viewer of every battle. These come down with the battle instead.
  final String? hostAAvatar;
  final String? hostBAvatar;

  final int scoreA;
  final int scoreB;

  /// Battle length in seconds (drives the countdown).
  final int durationSeconds;

  final UTDPkWinner winner;
  final String? endReason;

  /// ISO-8601 timestamps from the engine, or null before the transition. Parsed
  /// leniently — a malformed value yields null rather than throwing.
  final DateTime? startedAt;
  final DateTime? endsAt;
  final DateTime? endedAt;

  /// The biggest contributors behind each side's score, highest first.
  ///
  /// The scoreboard says a side is winning; this says WHO is winning it for
  /// them, which is the part the room reacts to. Empty when nobody has sent
  /// anything, or when the integrator's backend posts scores without naming a
  /// contributor — never null.
  final List<UTDPkContributor> topA;
  final List<UTDPkContributor> topB;

  final Map<String, dynamic>? metadata;

  const UTDPkBattle({
    required this.battleId,
    required this.status,
    required this.roomA,
    required this.hostA,
    required this.hostAName,
    required this.roomB,
    required this.hostB,
    required this.hostBName,
    this.hostAAvatar,
    this.hostBAvatar,
    required this.scoreA,
    required this.scoreB,
    required this.durationSeconds,
    required this.winner,
    required this.endReason,
    required this.startedAt,
    required this.endsAt,
    required this.endedAt,
    required this.metadata,
    this.topA = const [],
    this.topB = const [],
  });

  factory UTDPkBattle.fromJson(Map<String, dynamic> json) {
    return UTDPkBattle(
      battleId: (json['battle_id'] ?? '') as String,
      status: UTDPkStatus.fromWire(json['status'] as String?),
      roomA: (json['room_a'] ?? '') as String,
      hostA: (json['host_a'] ?? '') as String,
      // NOT `?? host_a`. Falling back to the identity put a user id where a
      // name goes: an invite read "48 invited you to a PK battle", and the
      // opponent's camera-off tile drew a circle with "4" in it, which an
      // owner reasonably read as a counter. An identity is not a name, and a
      // missing name must look missing.
      hostAName: (json['host_a_name'] ?? '') as String,
      hostAAvatar: _asUrl(json['host_a_avatar']),
      roomB: (json['room_b'] ?? '') as String,
      hostB: (json['host_b'] ?? '') as String,
      hostBName: (json['host_b_name'] ?? '') as String,
      hostBAvatar: _asUrl(json['host_b_avatar']),
      scoreA: _asInt(json['score_a']),
      scoreB: _asInt(json['score_b']),
      durationSeconds: _asInt(json['duration_seconds'], fallback: 300),
      winner: UTDPkWinner.fromWire(json['winner'] as String?),
      endReason: json['end_reason'] as String?,
      startedAt: _asDate(json['started_at']),
      endsAt: _asDate(json['ends_at']),
      endedAt: _asDate(json['ended_at']),
      metadata: json['metadata'] is Map<String, dynamic>
          ? json['metadata'] as Map<String, dynamic>
          : null,
      topA: UTDPkContributor.listFrom(json['top_a']),
      topB: UTDPkContributor.listFrom(json['top_b']),
    );
  }

  /// Whether [identity] is one of the two battling hosts.
  bool isHost(String identity) => identity == hostA || identity == hostB;

  /// The side ('a' | 'b') [identity] hosts, or null if not a host.
  String? sideOf(String identity) {
    if (identity == hostA) return 'a';
    if (identity == hostB) return 'b';
    return null;
  }

  /// The opponent's room name for [identity], or null if not a host. This is the
  /// room a host dual-publishes INTO (matches the engine's `cross_room_name`).
  String? opponentRoomOf(String identity) {
    if (identity == hostA) return roomB;
    if (identity == hostB) return roomA;
    return null;
  }

  /// Seconds remaining until [endsAt] from [now], clamped to ≥0. Null when the
  /// battle has no end time yet (still inviting). [now] is injectable for tests.
  int? remainingSeconds({DateTime? now}) {
    final end = endsAt;
    if (end == null) return null;
    final delta = end.difference(now ?? DateTime.now()).inSeconds;
    return delta < 0 ? 0 : delta;
  }

  static int _asInt(dynamic v, {int fallback = 0}) {
    if (v is int) return v;
    if (v is num) return v.toInt();
    if (v is String) return int.tryParse(v) ?? fallback;
    return fallback;
  }

  /// A URL the UI can hand to an image loader, or null. Anything that is not
  /// a non-empty string — a JSON null, a number, an empty field — is null, so
  /// a caller never builds a NetworkImage out of "".
  static String? _asUrl(dynamic v) {
    if (v is! String) return null;
    final trimmed = v.trim();
    return trimmed.isEmpty ? null : trimmed;
  }

  static DateTime? _asDate(dynamic v) {
    if (v is! String || v.isEmpty) return null;
    // Engine emits MySQL DATETIME/ISO strings; parse leniently, never throw.
    return DateTime.tryParse(v)?.toLocal();
  }
}

/// The cross-room publish credential a host receives on accept — the token +
/// URL to open a SECOND connection into the OPPONENT's room and publish their
/// camera there (SFU-native dual-publish). Carried by the accept REST response
/// (for the invited host) and the `_pk_accepted` data message (for the inviter).
class UTDPkCrossRoom {
  final String token;
  final String url;

  /// The opponent's room name this token authorizes publishing into.
  final String roomName;

  const UTDPkCrossRoom({
    required this.token,
    required this.url,
    required this.roomName,
  });

  bool get isValid => token.isNotEmpty && url.isNotEmpty && roomName.isNotEmpty;

  factory UTDPkCrossRoom.fromJson(Map<String, dynamic> json) {
    return UTDPkCrossRoom(
      token: (json['cross_room_token'] ?? '') as String,
      url: (json['cross_room_url'] ?? '') as String,
      roomName: (json['cross_room_name'] ?? '') as String,
    );
  }
}

/// One contributor's standing in a battle: who they are, and how much of a
/// side's score is theirs.
class UTDPkContributor {
  /// Their identity in the room. Present even when the name is not.
  final String identity;

  /// Their display name, or null when the engine was never told one. NOT the
  /// identity: a fallback that looks like a name hides the gap instead of
  /// showing it, and the UI draws an icon for a nameless sender.
  final String? name;

  final String? avatar;

  /// Points this person contributed to their side's total.
  final int points;

  const UTDPkContributor({
    required this.identity,
    required this.name,
    required this.avatar,
    required this.points,
  });

  /// Every user-shaped payload in this API carries two vocabularies — the
  /// current `user_id` / `user_name` / `user_avatar` and the original
  /// `identity` / `name` / `avatar_url` — so both are read here. Taking only
  /// one spelling is how a field silently arrives empty: the avatar is sent as
  /// `avatar_url` and `user_avatar`, and reading `avatar` alone returned null
  /// for every sender while the payload was carrying the picture all along.
  factory UTDPkContributor.fromJson(Map<String, dynamic> json) =>
      UTDPkContributor(
        identity:
            _text(json['identity']) ?? _text(json['user_id']) ?? '',
        name: _text(json['name']) ?? _text(json['user_name']),
        avatar: _text(json['avatar_url']) ??
            _text(json['user_avatar']) ??
            _text(json['avatar']),
        points: UTDPkBattle._asInt(json['points']),
      );

  /// Parses the engine's `top_a` / `top_b`. Anything that is not a list of
  /// objects — absent, null, a bare number from an older engine — is an empty
  /// list, so the row simply does not render.
  static List<UTDPkContributor> listFrom(dynamic v) {
    if (v is! List) return const [];
    return v
        .whereType<Map<String, dynamic>>()
        .map(UTDPkContributor.fromJson)
        .toList(growable: false);
  }

  /// A non-empty string, or null. Numbers are accepted for the identity —
  /// plenty of backends send a numeric user id — and anything else is null.
  static String? _text(dynamic v) {
    if (v is num) return v.toString();
    if (v is! String) return null;
    final trimmed = v.trim();
    return trimmed.isEmpty ? null : trimmed;
  }
}
