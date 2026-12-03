import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/payload_keys.dart';

/// One live stream as the server's `StreamResource` describes it (`live/streams`, `live/streams/{stream_id}/enter`): the
/// key is `stream_id`; nothing in it is named after a room. The enter answer adds `taps_total` and the stream's own
/// settings (its admins, the session diamonds, the chat tabs switch, the guest seats). Whatever other features put on the
/// answer stays in [extras], by their own keys: each of them reads its key and draws itself, the stream names none.
class StreamModel extends Equatable {
  int? streamId;
  int? ownerId;
  String? ownerName;
  String? ownerImage;
  String? title;
  String? cover;
  String? intro;
  int? status;
  bool? isLive;
  bool? isBroadcasting;

  /// Cumulative UNIQUE viewers of the CURRENT broadcast.
  int? viewersTotal;
  bool? pin;
  int? hot;
  bool? commentsClosed;
  String? createdAt;

  /// Tap-hearts (التكبيس) accumulated by the CURRENT broadcast: what a joiner's counter starts from.
  int? tapsTotal;

  List<String>? admins;

  /// Granular admin permissions: user id -> permission keys (null = ALL).
  Map<String, List<String>?>? adminPermissions;

  /// The session's diamonds (`session_diamonds`).
  dynamic giftPrice;

  /// Owner setting: show the All / Chat / Games / Gift filter row above the chat.
  bool chatTabsEnabled;

  /// The guest seats of the broadcast (`microphones`).
  List<dynamic>? microphones;

  /// The answer as the server sent it, merged over earlier ones of the same stream.
  Map<String, dynamic>? extras;

  static StreamModel? _instance;

  StreamModel({
    this.streamId,
    this.ownerId,
    this.ownerName,
    this.ownerImage,
    this.title,
    this.cover,
    this.intro,
    this.status,
    this.isLive,
    this.isBroadcasting,
    this.viewersTotal,
    this.pin,
    this.hot,
    this.commentsClosed,
    this.createdAt,
    this.tapsTotal,
    this.admins,
    this.adminPermissions,
    this.giftPrice,
    this.chatTabsEnabled = false,
    this.microphones,
    this.extras,
  });

  void copyWith({
    int? streamId,
    int? ownerId,
    String? ownerName,
    String? ownerImage,
    String? title,
    String? cover,
    String? intro,
    int? status,
    bool? isLive,
    bool? isBroadcasting,
    int? viewersTotal,
    bool? pin,
    int? hot,
    bool? commentsClosed,
    String? createdAt,
    int? tapsTotal,
    List<String>? admins,
    Map<String, List<String>?>? adminPermissions,
    dynamic giftPrice,
    bool? chatTabsEnabled,
    List<dynamic>? microphones,
    Map<String, dynamic>? extras,
  }) {
    this.streamId = streamId ?? this.streamId;
    this.ownerId = ownerId ?? this.ownerId;
    this.ownerName = ownerName ?? this.ownerName;
    this.ownerImage = ownerImage ?? this.ownerImage;
    this.title = title ?? this.title;
    this.cover = cover ?? this.cover;
    this.intro = intro ?? this.intro;
    this.status = status ?? this.status;
    this.isLive = isLive ?? this.isLive;
    this.isBroadcasting = isBroadcasting ?? this.isBroadcasting;
    this.viewersTotal = viewersTotal ?? this.viewersTotal;
    this.pin = pin ?? this.pin;
    this.hot = hot ?? this.hot;
    this.commentsClosed = commentsClosed ?? this.commentsClosed;
    this.createdAt = createdAt ?? this.createdAt;
    this.tapsTotal = tapsTotal ?? this.tapsTotal;
    this.admins = admins ?? this.admins;
    this.adminPermissions = adminPermissions ?? this.adminPermissions;
    this.giftPrice = giftPrice ?? this.giftPrice;
    this.chatTabsEnabled = chatTabsEnabled ?? this.chatTabsEnabled;
    this.microphones = microphones ?? this.microphones;
    this.extras = extras ?? this.extras;
  }

  /// One stream as a plain value, taken from one `StreamResource` (a list row, the start answer): it touches nothing held,
  /// unlike [StreamModel.fromJson], which keeps the ENTERED stream.
  factory StreamModel.item(Map<String, dynamic> json) => StreamModel(
          streamId: parseValue<int>(json['stream_id'], 0),
          ownerId: parseValue<int>(json['owner_id'], 0),
          ownerName: parseValue<String>(json['owner_name'], ''),
          ownerImage: parseValue<String>(json['owner_image'], ''),
          title: parseValue<String>(json['title'], ''),
          cover: parseValue<String>(json['cover'], ''),
          intro: parseValue<String>(json['intro'], ''),
          status: parseValue<int>(json['status'], 0),
          isLive: parseValue<bool>(json['is_live'], false),
          isBroadcasting: parseValue<bool>(json['is_broadcasting'], false),
          viewersTotal: parseValue<int>(json['viewers_total'], 0),
          pin: parseValue<bool>(json['pin'], false),
          hot: parseValue<int>(json['hot'], 0),
          commentsClosed: parseValue<bool>(json['comments_closed'], false),
          createdAt: json['created_at']?.toString(),
          tapsTotal: parseValue<int>(json['taps_total'], 0),
          admins: json['admins'] is List ? List<String>.from(json['admins']) : null,
          adminPermissions: _parseAdminPermissions(json['admin_permissions']),
          giftPrice: json['session_diamonds'] ?? '0.0',
          chatTabsEnabled: parseValue<bool>(json['chat_tabs_enabled'], false),
          microphones: json['microphones'] is List ? json['microphones'] as List : null,
          extras: json,
        );

  factory StreamModel.fromJson(Map<String, dynamic> json) {
    // Panel-set gift-combo durations, re-sent on every entry so a panel change lands without an app restart. A missing key
    // (old server) leaves GiftCombo's current durations untouched.
    PayloadKeys.deliverPresent(json);

    StreamModel create() => StreamModel.item(json);

    final held = _instance;
    if (held == null) {
      _instance = create();
    } else if (json['stream_id'] != null && json['stream_id'] != held.streamId) {
      // A DIFFERENT stream: never merge - merging lets the previous broadcast's values leak through this one's null fields
      // (a coverless broadcast showing the PREVIOUS broadcast's cover/intro). Merge is for partial updates of the SAME stream.
      _instance = create();
    } else {
      held.copyWith(
        streamId: json['stream_id'] ?? held.streamId,
        ownerId: json['owner_id'] ?? held.ownerId,
        ownerName: json['owner_name'] ?? held.ownerName,
        ownerImage: json['owner_image'] ?? held.ownerImage,
        title: json['title'] ?? held.title,
        cover: json['cover'] ?? held.cover,
        intro: json['intro'] ?? held.intro,
        status: json['status'] ?? held.status,
        isLive: json['is_live'] ?? held.isLive,
        isBroadcasting: json['is_broadcasting'] ?? held.isBroadcasting,
        viewersTotal: json['viewers_total'] ?? held.viewersTotal,
        pin: json['pin'] ?? held.pin,
        hot: json['hot'] ?? held.hot,
        commentsClosed: json['comments_closed'] ?? held.commentsClosed,
        createdAt: json['created_at']?.toString() ?? held.createdAt,
        tapsTotal: json['taps_total'] ?? held.tapsTotal,
        admins: json['admins'] is List ? List<String>.from(json['admins']) : held.admins,
        adminPermissions: _parseAdminPermissions(json['admin_permissions']) ?? held.adminPermissions,
        giftPrice: json['session_diamonds'] ?? held.giftPrice,
        chatTabsEnabled: parseValue<bool>(json['chat_tabs_enabled'], held.chatTabsEnabled),
        microphones: json['microphones'] is List ? json['microphones'] as List : held.microphones,
        extras: {...?held.extras, ...json},
      );
    }
    return _instance!;
  }

  @override
  List<Object?> get props => [
        streamId,
        ownerId,
        ownerName,
        ownerImage,
        title,
        cover,
        intro,
        status,
        isLive,
        isBroadcasting,
        viewersTotal,
        pin,
        hot,
        commentsClosed,
        createdAt,
        tapsTotal,
        admins,
        adminPermissions,
        giftPrice,
        chatTabsEnabled,
        microphones,
        extras,
      ];
}

Map<String, List<String>?>? _parseAdminPermissions(dynamic raw) {
  if (raw is! Map) return null;
  final out = <String, List<String>?>{};
  raw.forEach((key, value) {
    out['$key'] = value is List ? value.map((e) => e.toString()).toList() : null; // null = all permissions
  });
  return out;
}
