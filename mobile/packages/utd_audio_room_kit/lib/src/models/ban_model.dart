// Models for the UTD Stream Engine user-ban feature.
//
// Covers the REST list endpoint (`GET /api/v1/rooms/bans`), the realtime
// `_banned` data message, and the token-fetch `403 User is banned` response.

import '../core/engine_refusal.dart';

/// Attributes snapshotted for a banned user (mirrors the participant attributes
/// the client set, e.g. avatar and frame). All fields are optional —
/// the whole object is `null` when the user was offline at ban time.
class UTDBanUserAttributes {
  @Deprecated('Read the attribute you need from the participant attributes. Removed in 5.0.')
  final String? fr;
  @Deprecated('Read the attribute you need from the participant attributes. Removed in 5.0.')
  final String? frt;
  final String? avatar;
  final String? cn;

  const UTDBanUserAttributes({this.fr, this.frt, this.avatar, this.cn});

  factory UTDBanUserAttributes.fromJson(Map<String, dynamic> json) {
    return UTDBanUserAttributes(
      fr: json['fr'] as String?,
      frt: json['frt'] as String?,
      avatar: json['avatar'] as String?,
      cn: json['cn'] as String?,
    );
  }
}

/// A single active ban row from `GET /api/v1/rooms/bans`.
class UTDBannedUser {
  final int id;
  final String identity;
  final String? name;
  final UTDBanUserAttributes? attributes;

  /// `null` => global ban (all rooms in the project).
  final String? roomName;
  final String? reason;
  final DateTime? bannedAt;

  /// `null` => permanent ban.
  final DateTime? expiresAt;

  const UTDBannedUser({
    required this.id,
    required this.identity,
    this.name,
    this.attributes,
    this.roomName,
    this.reason,
    this.bannedAt,
    this.expiresAt,
  });

  bool get isGlobal => roomName == null;
  bool get isPermanent => expiresAt == null;

  factory UTDBannedUser.fromJson(Map<String, dynamic> json) {
    final attrs = json['attributes'];
    return UTDBannedUser(
      id: (json['id'] as num?)?.toInt() ?? 0,
      identity: json['identity'] as String? ?? '',
      name: json['name'] as String?,
      attributes: attrs is Map<String, dynamic>
          ? UTDBanUserAttributes.fromJson(attrs)
          : null,
      roomName: json['room_name'] as String?,
      reason: json['reason'] as String?,
      bannedAt: json['banned_at'] != null
          ? DateTime.tryParse(json['banned_at'] as String)
          : null,
      expiresAt: json['expires_at'] != null
          ? DateTime.tryParse(json['expires_at'] as String)
          : null,
    );
  }
}

/// One page of the paginated bans list.
class UTDBanListPage {
  final List<UTDBannedUser> data;
  final int page;
  final int perPage;
  final int total;
  final int totalPages;

  const UTDBanListPage({
    required this.data,
    required this.page,
    required this.perPage,
    required this.total,
    required this.totalPages,
  });

  factory UTDBanListPage.fromJson(Map<String, dynamic> json) {
    final list = (json['data'] as List?) ?? const [];
    final pagination =
        (json['pagination'] as Map<String, dynamic>?) ?? const {};
    final parsed = list
        .whereType<Map<String, dynamic>>()
        .map(UTDBannedUser.fromJson)
        .toList();
    return UTDBanListPage(
      data: parsed,
      page: (pagination['page'] as num?)?.toInt() ?? 1,
      perPage: (pagination['per_page'] as num?)?.toInt() ?? parsed.length,
      total: (pagination['total'] as num?)?.toInt() ?? parsed.length,
      totalPages: (pagination['total_pages'] as num?)?.toInt() ?? 1,
    );
  }
}

/// Where a forced-exit notice originated — affects how much info is available
/// and which message is shown. (Most are bans; [signedInElsewhere] is a
/// single-active-session takeover, surfaced through the same exit funnel.)
enum UTDBanSource {
  /// A `_banned` data message — richest (reason + expiry known).
  dataMessage,

  /// `DisconnectReason.participantRemoved` — fallback, reason/expiry unknown.
  disconnect,

  /// A `403 User is banned` on token (re)fetch — re-entry blocked.
  tokenForbidden,

  /// A `_kicked` data message with reason `signed_in_elsewhere` — this account
  /// started a session on another device (newest-wins). NOT a ban.
  signedInElsewhere,
}

/// A ban notice delivered to the local (banned) user.
class UTDBanNotice {
  final String? roomName;
  final String? reason;
  final DateTime? expiresAt;
  final UTDBanSource source;

  const UTDBanNotice({
    this.roomName,
    this.reason,
    this.expiresAt,
    this.source = UTDBanSource.dataMessage,
  });

  bool get isPermanent => expiresAt == null;

  /// Builds a notice from a `_banned` data message payload.
  factory UTDBanNotice.fromData(Map<String, dynamic> data) {
    return UTDBanNotice(
      roomName: data['room_name'] as String?,
      reason: data['reason'] as String?,
      expiresAt: data['expires_at'] != null
          ? DateTime.tryParse(data['expires_at'] as String)
          : null,
      source: UTDBanSource.dataMessage,
    );
  }

  /// Built when the server removed the participant but the `_banned` message
  /// was not received (reason/expiry unknown).
  const UTDBanNotice.fromDisconnect()
      : roomName = null,
        reason = null,
        expiresAt = null,
        source = UTDBanSource.disconnect;

  /// Built when (re)joining is blocked by a `403 User is banned` token error.
  const UTDBanNotice.fromTokenForbidden()
      : roomName = null,
        reason = null,
        expiresAt = null,
        source = UTDBanSource.tokenForbidden;

  /// Built from a `_removed` data message with `reason: kicked`: the host or an admin removed this user from the room (a kick, not a
  /// ban and not a takeover). The notice has the [UTDBanSource.disconnect] source and `reason == 'kicked'`.
  const UTDBanNotice.fromRemoved([this.reason = 'kicked'])
      : roomName = null,
        expiresAt = null,
        source = UTDBanSource.disconnect;

  /// Whether this notice is a kick by the host (see [UTDBanNotice.fromRemoved]) and not a ban.
  bool get isRemovedByHost => source == UTDBanSource.disconnect && reason == 'kicked';

  /// Built from the whole `_removed` data message: `reason: banned` is a ban (with its room name and expiry), any other reason is a
  /// removal by the engine, whose reason the notice keeps (`kicked`, or `service_suspended`, see [isServiceSuspended]).
  factory UTDBanNotice.fromRemovedMessage(Map<String, dynamic> data) {
    final reason = data['reason'];
    if (reason == 'banned') return UTDBanNotice.fromData(data);
    return UTDBanNotice.fromRemoved(reason is String && reason.isNotEmpty ? reason : 'kicked');
  }

  /// Whether the service of the project is suspended: the engine removed everybody in the same moment (`_removed` with
  /// `reason: service_suspended`). Not a ban and not a kick: show "the service is suspended" and do not dial again (a new token is
  /// refused until the project is active). The cause (balance, invoice, abuse) is never in the message and never shown to a user.
  bool get isServiceSuspended => source == UTDBanSource.disconnect && reason == 'service_suspended';

  /// Built from a `_kicked` (`signed_in_elsewhere`) data message — the account
  /// signed in on another device, so this session is being ended (not a ban).
  const UTDBanNotice.fromKicked([this.reason])
      : roomName = null,
        expiresAt = null,
        source = UTDBanSource.signedInElsewhere;
}

/// Thrown by token generation when the engine refuses because THIS USER is
/// banned — `403` with `code: user_banned` on engines that send the refusal
/// contract, or the legacy `403 User is banned` message on those that do not.
///
/// A ban is a decision about the person, which is why it is a separate type
/// from [UTDServiceNotAvailableException]: only this one may show the ban flow.
class UTDBannedException implements Exception, UTDEngineRefusal {
  @override
  final String message;
  final int statusCode;

  /// The engine's refusal code, when it sent one.
  @override
  final String? code;

  const UTDBannedException([
    this.message = 'User is banned',
    this.statusCode = 403,
    this.code,
  ]);

  /// A ban is the engine's final answer; redialing does not appeal it.
  @override
  bool get isTerminal => true;

  /// A ban is about the user, never about the customer's billing.
  @override
  bool get isSuspension => false;

  @override
  String toString() => 'UTDBannedException($statusCode): $message';
}
