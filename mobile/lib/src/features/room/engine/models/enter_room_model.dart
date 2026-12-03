import 'dart:async';
import 'package:general/src/components/id_look/id_look_model.dart';
import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/features/room/engine/models/pk_model.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/features/room/engine/enter_room_hooks.dart';
import 'package:general/src/features/profile/profile_reads.dart';
import 'package:general/src/features/room/mic_image_store.dart';

class EnterRoomModel extends Equatable {
  int? id;
  int? ownerId;
  bool? roomPassStatus;
  String? roomName;
  String? roomCover;
  String? roomDescription;
  String? roomPass;
  String? roomBackground;
  String? roomWelcome;
  dynamic giftPrice;
  int? isPK;
  PKModel? pkModel;
  String? mode;
  List<String>? admins;

  /// Granular admin permissions: user id -> permission keys (null = ALL).
  /// Parsed from `admin_permissions` in the enter-room payload.
  Map<String, List<String>?>? adminPermissions;
  String? uidOwnerRoom;
  int? showPk;
  String roomRule;
  bool? isCommentsClosed;

  /// Owner setting: show the All / Chat / Games / Gift filter row above
  /// the in-room chat. Off unless the room says otherwise (app#186).
  bool chatTabsEnabled;
  String? ownerSpecialId;
  ImageColorEntity? ownerImageColor;
  bool? isCharisma;
  ProfileNameLook? vip;
  /// The entry response as the server sent it, merged over earlier ones of the same room:
  /// what a feature that fills itself from it (the couples' seat pairs) reads by its own keys.
  Map<String, dynamic>? raw;
  bool? isLive;
  String? ownerName;
  String? ownerImage;
  String? streamType;
  List<dynamic>? mics;
  int? myTaskId;
  int? currentTaskId;
  String? luckyGiftCoins;
  String? roomLevelImage;

  /// Cumulative UNIQUE viewers of the CURRENT broadcast (server-counted in
  /// enter_room, reset on end-live). Live rooms only; 0 for audio.
  int? liveViewersTotal;

  /// Whether the requesting user already follows the host (true for the host
  /// themself). Drives the live "متابعة" pill.
  bool? isFollowingOwner;

  /// Tap-hearts (التكبيس) accumulated by the CURRENT broadcast, straight off
  /// the Redis counter LiveTapsController writes (backend c8801826). Live
  /// rooms only; 0 for audio. This is what a joiner's counter starts from —
  /// without it every device counted only what it personally witnessed.
  int? liveTapsTotal;

  static EnterRoomModel? _instance;

  EnterRoomModel({
    this.ownerId,
    this.admins,
    this.adminPermissions,
    this.pkModel,
    this.roomName,
    this.roomCover,
    this.roomDescription,
    this.roomPass,
    this.roomBackground,
    this.roomWelcome,
    this.giftPrice,
    this.isPK,
    this.id,
    this.roomPassStatus,
    this.mode,
    this.uidOwnerRoom,
    this.showPk,
    this.roomRule = '',
    this.isCommentsClosed,
    this.chatTabsEnabled = false,
    this.isCharisma,
    this.vip,
    this.raw,
    this.mics,
    this.ownerSpecialId,
    this.ownerImageColor,
    this.isLive,
    this.ownerName,
    this.ownerImage,
    this.streamType,
    this.myTaskId,
    this.currentTaskId,
    this.luckyGiftCoins,
    this.roomLevelImage,
    this.liveViewersTotal,
    this.isFollowingOwner,
    this.liveTapsTotal,
  });

  void copyWith({
    int? id,
    int? ownerId,
    bool? roomPassStatus,
    String? roomName,
    String? roomCover,
    String? roomDescription,
    String? roomPass,
    String? roomBackground,
    String? roomWelcome,
    dynamic giftPrice,
    int? isPK,
    PKModel? pkModel,
    String? mode,
    List<String>? admins,
    Map<String, List<String>?>? adminPermissions,
    String? uidOwnerRoom,
    int? showPk,
    String? roomRule,
    bool? isCommentsClosed,
    bool? chatTabsEnabled,
    String? ownerSpecialId,
    ImageColorEntity? ownerImageColor,
    bool? isCharisma,
    ProfileNameLook? vip,
    Map<String, dynamic>? raw,
    bool? isLive,
    String? ownerName,
    String? ownerImage,
    String? streamType,
    List<dynamic>? mics,
    int? myTaskId,
    int? currentTaskId,
    String? luckyGiftCoins,
    String? roomLevelImage,
    int? liveViewersTotal,
    int? liveTapsTotal,
    bool? isFollowingOwner,
  }) {
    this.ownerSpecialId = ownerSpecialId ?? this.ownerSpecialId;
    this.ownerImageColor = ownerImageColor ?? this.ownerImageColor;
    this.ownerId = ownerId ?? this.ownerId;
    this.admins = admins ?? this.admins;
    this.adminPermissions = adminPermissions ?? this.adminPermissions;
    this.pkModel = pkModel ?? this.pkModel;
    this.roomName = roomName ?? this.roomName;
    this.roomCover = roomCover ?? this.roomCover;
    this.roomDescription = roomDescription ?? this.roomDescription;
    this.roomPass = roomPass ?? this.roomPass;
    this.roomBackground = roomBackground ?? this.roomBackground;
    this.roomWelcome = roomWelcome ?? this.roomWelcome;
    this.giftPrice = giftPrice ?? this.giftPrice;
    this.isPK = isPK ?? this.isPK;
    this.id = id ?? this.id;
    this.roomPassStatus = roomPassStatus ?? this.roomPassStatus;
    this.mode = mode ?? this.mode;
    this.uidOwnerRoom = uidOwnerRoom ?? this.uidOwnerRoom;
    this.showPk = showPk ?? this.showPk;
    this.roomRule = roomRule ?? this.roomRule;
    this.isCommentsClosed = isCommentsClosed ?? this.isCommentsClosed;
    this.chatTabsEnabled = chatTabsEnabled ?? this.chatTabsEnabled;
    this.isCharisma = isCharisma ?? this.isCharisma;
    this.vip = vip ?? this.vip;
    this.raw = raw ?? this.raw;
    this.mics = mics ?? this.mics;
    this.isLive = isLive ?? this.isLive;
    this.ownerName = ownerName ?? this.ownerName;
    this.ownerImage = ownerImage ?? this.ownerImage;
    this.streamType = streamType ?? this.streamType;
    this.myTaskId = myTaskId ?? this.myTaskId;
    this.currentTaskId = currentTaskId ?? this.currentTaskId;
    this.luckyGiftCoins = luckyGiftCoins ?? this.luckyGiftCoins;
    this.roomLevelImage = roomLevelImage ?? this.roomLevelImage;
    this.liveViewersTotal = liveViewersTotal ?? this.liveViewersTotal;
    this.liveTapsTotal = liveTapsTotal ?? this.liveTapsTotal;
    this.isFollowingOwner = isFollowingOwner ?? this.isFollowingOwner;
  }

  factory EnterRoomModel.fromJson(Map<String, dynamic> json) {
    // Panel-set gift-combo durations, re-sent on every room entry so a panel
    // change lands without an app restart. A missing key (old server) leaves
    // GiftCombo's current durations untouched.
    // deliverPresent, not deliver: this answer is not the app-check one, and deliver tells every switch whose key is absent here that it is off.
    // `mic_images` of this answer is the ROOM's own seat (synced below by syncRoom); under the same key the app-check carries the phone's GLOBAL pair,
    // so it must not reach the global listener.
    PayloadKeys.deliverPresent({...json}..remove('mic_images'));

    // The seat this room wears (its owner's product): its pictures are downloaded for the seats to draw.
    if (json['mic_images'] is Map) unawaited(MicImageStore.syncRoom(json['mic_images']));

    // The audio room's own reaction (charisma visibility and its server-seeded
    // badges) is registered by the room; see EnterRoomHooks.
    EnterRoomHooks.onParsed?.call(json);

    EnterRoomModel createInstance() {
      return EnterRoomModel(
        id: parseValue<int>(json['id'], 0),
        ownerId: parseValue<int>(json['owner_id'], 0),
        roomPassStatus: parseValue<bool>(json['password_status'], false),
        roomName: parseValue<String>(json['room_name'], ''),
        roomCover: parseValue<String>(json['room_cover'], ''),
        roomDescription: parseValue<String>(json['room_description'], ''),
        roomPass: parseValue<String>(json['room_pass'], ''),
        roomBackground: parseValue<String>(json['room_background'], ''),
        roomWelcome: parseValue<String>(json['room_welcome'], ''),
        giftPrice: json['giftPrice'] ?? "0.0",
        isPK: parseValue<int>(json['is_pk'], 0),
        pkModel: json['pk'] is Map<String, dynamic>
            ? PKModel.fromJson(json['pk'])
            : null,
        mode: parseValue<String>(json['mode'], ''),
        admins:
            json['admins'] is List ? List<String>.from(json['admins']) : null,
        adminPermissions: _parseAdminPermissions(json['admin_permissions']),
        uidOwnerRoom: parseValue<String>(json['uid'], ''),
        showPk: parseValue<int>(json['show_pk'], 0),
        roomRule: parseValue<String>(json['room_rule'], ''),
        isCommentsClosed: parseValue<bool>(json['is_comment_closed'], false),
        chatTabsEnabled: parseValue<bool>(json['chat_tabs_enabled'], false),
        ownerSpecialId: parseValue<String>(json['owner_id_image'], ''),
        ownerName: parseValue<String>(json['owner_name'], ''),
        ownerImage: parseValue<String>(json['owner_image'], ''),
        isCharisma: parseValue<bool>(json['charisma_status'], false),
        isLive: parseValue<bool>(json['is_live'], false),
        streamType: parseValue<String>(json['stream_type'], ""),
        vip: json.containsKey('owner_vip_level')
            ? ProfileNameLook(
                emblem: parseValue<String>(json['owner_vip_img'], ''),
                grade: parseValue<int>(json['owner_vip_level'], 0),
                exists: true)
            : null,
        ownerImageColor: ImageColorModel.fromPayload(json, styleKey: 'owner_id_style', legacyKey: 'owner_image_color'),
        raw: json,
        mics: (json['microphones'] is List ? json['microphones'] as List : [])
            .map((item) {
          final microphone = MicrophoneBox.fromJson(item);
          return microphone;
        }).toList(),
        myTaskId: parseValue<int>(json['owner_task_room_id'], 0),
        currentTaskId: parseValue<int>(json['current_task_room_id'], 0),
        luckyGiftCoins: parseValue<String>(json['lucky_gift_coins'], "0"),
        roomLevelImage: parseValue<String>(json['room_level_image'], ""),
        liveViewersTotal: parseValue<int>(json['live_viewers_total'], 0),
        isFollowingOwner: parseValue<bool>(json['is_following_owner'], false),
        liveTapsTotal: parseValue<int>(json['live_taps_total'], 0),
      );
    }

    if (_instance == null) {
      _instance = createInstance();
    } else if (json['id'] != null && json['id'] != _instance!.id) {
      // A DIFFERENT room: never merge — merging lets the previous room's
      // values leak through this room's null fields (e.g. a coverless
      // broadcast showing the PREVIOUS broadcast's cover/intro — owner
      // report 2026-06-12). Merge semantics are for partial updates of the
      // SAME room only.
      _instance = createInstance();
    } else {
      _instance!.copyWith(
        id: json['id'] ?? _instance!.id,
        ownerId: json['owner_id'] ?? _instance!.ownerId,
        roomPassStatus: json['password_status'] ?? _instance!.roomPassStatus,
        roomName: json['room_name'] ?? _instance!.roomName,
        roomCover: json['room_cover'] ?? _instance!.roomCover,
        roomDescription: json['room_description'] ?? _instance!.roomDescription,
        roomPass: json['room_pass'] ?? _instance!.roomPass,
        roomBackground: json['room_background'] ?? _instance!.roomBackground,
        roomWelcome: json['room_welcome'] ?? _instance!.roomWelcome,
        giftPrice: json['giftPrice'] ?? _instance!.giftPrice,
        isPK: json['is_pk'] ?? _instance!.isPK,
        pkModel: json['pk'] is Map<String, dynamic>
            ? PKModel.fromJson(json['pk'])
            : _instance!.pkModel,
        mode: json['mode']?.toString() ?? _instance!.mode,
        admins: json['admins'] is List
            ? List<String>.from(json['admins'])
            : _instance!.admins,
        adminPermissions: _parseAdminPermissions(json['admin_permissions']) ??
            _instance!.adminPermissions,
        uidOwnerRoom: json['uid'] ?? _instance!.uidOwnerRoom,
        showPk: json['show_pk'] ?? _instance!.showPk,
        roomRule: json['room_rule'] ?? _instance!.roomRule,
        isCommentsClosed:
            json['is_comment_closed'] ?? _instance!.isCommentsClosed,
        chatTabsEnabled: parseValue<bool>(
            json['chat_tabs_enabled'], _instance!.chatTabsEnabled),
        isCharisma: json['charisma_status'] ?? _instance!.isCharisma,
        ownerSpecialId: json['owner_id_image'] ?? _instance!.ownerSpecialId,
        isLive: json['is_live'] ?? _instance!.isLive,
        ownerName: json['owner_name'] ?? _instance!.ownerName,
        ownerImage: json['owner_image'] ?? _instance!.ownerImage,
        streamType: json['stream_type'] ?? _instance!.streamType,
        ownerImageColor: ImageColorModel.fromPayload(json,
                styleKey: 'owner_id_style', legacyKey: 'owner_image_color') ??
            _instance!.ownerImageColor,
        vip: json.containsKey('owner_vip_level')
            ? ProfileNameLook(
                emblem: parseValue<String>(json['owner_vip_img'], ''),
                grade: parseValue<int>(json['owner_vip_level'], 0),
                exists: true)
            : _instance!.vip,
        raw: {...?_instance!.raw, ...json},
        mics: json['microphones'] is List
            ? (json['microphones'] as List)
                .map((item) => MicrophoneBox.fromJson(item))
                .toList()
            : _instance!.mics,
        myTaskId: parseValue<int>(json['owner_task_room_id'], 0),
        currentTaskId: parseValue<int>(json['current_task_room_id'], 0),
        luckyGiftCoins: parseValue<String>(json['lucky_gift_coins'], "0"),
        roomLevelImage: parseValue<String>(json['room_level_image'], ""),
        liveViewersTotal:
            json['live_viewers_total'] ?? _instance!.liveViewersTotal,
        isFollowingOwner:
            json['is_following_owner'] ?? _instance!.isFollowingOwner,
        liveTapsTotal: json['live_taps_total'] ?? _instance!.liveTapsTotal,
      );
    }

    return _instance!;
  }

  @override
  List<Object?> get props => [
        ownerId,
        admins,
        pkModel,
        roomName,
        roomCover,
        roomDescription,
        roomPass,
        roomBackground,
        roomWelcome,
        giftPrice,
        isPK,
        id,
        roomPassStatus,
        mode,
        uidOwnerRoom,
        showPk,
        roomRule,
        isCommentsClosed,
        chatTabsEnabled,
        isCharisma,
        ownerSpecialId,
        ownerImageColor,
        vip,
        raw,
        mics,
        isLive,
        ownerImage,
        ownerName,
        streamType,
        myTaskId,
        currentTaskId,
        luckyGiftCoins,
        roomLevelImage,
        liveViewersTotal,
        isFollowingOwner,
        liveTapsTotal,
      ];
}

class MicrophoneBox extends Equatable {
  final int? id;
  final String? name;
  final String? img;
  final String? seatCondition;

  const MicrophoneBox({
    this.id,
    this.name,
    this.img,
    this.seatCondition,
  });

  factory MicrophoneBox.fromJson(dynamic json) {
    if (json is String) {
      return MicrophoneBox(seatCondition: json);
    }

    if (json is Map) {
      return MicrophoneBox(
        id: parseValue<int>(json['id'], 0),
        name: parseValue<String>(json['name'], ''),
        img: parseValue<String>(json['img'], ''),
        seatCondition: parseValue<String>(json['seat_condition'], ''),
      );
    }

    return const MicrophoneBox(seatCondition: 'empty');
  }

  @override
  List<Object?> get props => [id, name, img, seatCondition];
}

Map<String, List<String>?>? _parseAdminPermissions(dynamic raw) {
  if (raw is! Map) return null;
  final out = <String, List<String>?>{};
  raw.forEach((key, value) {
    out['$key'] = value is List
        ? value.map((e) => e.toString()).toList()
        : null; // null = all permissions
  });
  return out;
}
