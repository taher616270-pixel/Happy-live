import 'dart:async';

import 'package:agora_rtc_engine/agora_rtc_engine.dart';
import 'package:flutter/foundation.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';
import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart'
    show UTDChatMessage, UTDParticipant;

/// One seat of the room as the server's microphones table holds it.
class AgoraSeat {
  final int index;
  final String? userId;
  final bool locked;
  final bool muted;
  final String? userName;
  final String? userImage;

  const AgoraSeat({
    required this.index,
    this.userId,
    this.locked = false,
    this.muted = false,
    this.userName,
    this.userImage,
  });

  bool get isEmpty => userId == null && !locked;
  bool get isOccupied => userId != null;
}

enum AgoraRoomConnection { idle, connecting, connected, reconnecting, failed }

/// The Agora voice layer, shaped like the UTD kit's controller so the room
/// keeps its own design and behaviour: connection state, seats, mic on/off,
/// who is speaking, take/leave a seat, mute, reconnect, token renewal.
///
/// Seats are the server's truth (rooms/up-microphone, rooms/leave-microphone
/// and the microphones table read through GET /agora/room-state); Agora
/// carries the audio only. The channel is the room id and the Agora uid is
/// the user id, so a speaker's volume event names the seat holder directly.
/// Publishing needs a publisher token, which the server grants only to the
/// owner or to a user already on a microphone — so taking a seat is:
/// REST up-microphone, then a fresh token, then publish.
class AgoraRoomController {
  AgoraRoomController._();

  static final AgoraRoomController instance = AgoraRoomController._();

  final ValueNotifier<AgoraRoomConnection> connectionState =
      ValueNotifier(AgoraRoomConnection.idle);
  final ValueNotifier<List<AgoraSeat>> seats = ValueNotifier(const []);
  final ValueNotifier<bool> isMicEnabled = ValueNotifier(false);
  final ValueNotifier<bool> canPublish = ValueNotifier(false);
  final ValueNotifier<Set<String>> activeSpeakers = ValueNotifier(const {});
  final ValueNotifier<String?> lastError = ValueNotifier(null);

  /// The room's people as the server's presence holds them (the kit's
  /// participants roster), faces included for the header strip.
  final ValueNotifier<List<UTDParticipant>> visitors = ValueNotifier(const []);

  /// Chat lines, the same model the messages view draws on the UTD layer.
  final ValueNotifier<List<UTDChatMessage>> messages = ValueNotifier(const []);
  final ValueNotifier<bool> chatBanned = ValueNotifier(false);
  final ValueNotifier<bool> commentsClosed = ValueNotifier(false);

  /// Why the last chat line was refused, as the server's code
  /// (comments_closed / chat_muted / banned) or 'not_connected' /
  /// 'send_failed' when it never reached the server. The input board
  /// reads it to tell the sender; a refused line used to vanish with
  /// the field already cleared and nothing said, which read as the
  /// chat itself being broken.
  final ValueNotifier<String?> lastChatRejection = ValueNotifier(null);

  /// host / admin / audience, and the granular powers the server says are
  /// mine — the same reading RoomAdminPermissions makes, never wider.
  final ValueNotifier<String> myRole = ValueNotifier('audience');
  final ValueNotifier<Set<String>> myPermissions = ValueNotifier(const {});
  final ValueNotifier<Set<String>> admins = ValueNotifier(const {});
  final ValueNotifier<String?> modeId = ValueNotifier(null);
  final ValueNotifier<bool> isAllRemoteAudioMuted = ValueNotifier(false);
  final ValueNotifier<Set<String>> mutedParticipants = ValueNotifier(const {});

  /// The last moderation act the room broadcast (invite / kick / ban / …),
  /// for the screen to answer the way the kit's callbacks were answered.
  final ValueNotifier<Map<String, dynamic>?> lastModeration =
      ValueNotifier(null);

  /// Room data frames (gifts, entrances, music) as they arrive, with the
  /// server-stamped sender — fed to the room's own frame processor.
  void Function(Map<String, dynamic> frame, String? senderId, bool server)?
      onDataFrame;

  /// True while the room is minimized: the screen is gone but the session
  /// (and its seat) stays, as the kit's minimize kept it.
  bool minimized = false;

  String? get roomId => _roomId;

  StreamSubscription<RealtimeEvent>? _roomSub;
  Timer? _rejoinTimer;
  int _rejoinAttempts = 0;
  bool _mutedByModerator = false;

  RtcEngine? _engine;
  String? _roomId;
  String? _ownerId;
  int? _myUid;
  bool _joined = false;
  bool _publisher = false;
  Timer? _seatPoll;
  Timer? _tokenTimer;

  bool get isActive => _roomId != null;
  bool get isConnected =>
      connectionState.value == AgoraRoomConnection.connected ||
      connectionState.value == AgoraRoomConnection.reconnecting;

  int seatIndexOf(String userId) {
    for (final seat in seats.value) {
      if (seat.userId == userId) return seat.index;
    }
    return -1;
  }

  bool isUserOnSeat(String userId) => seatIndexOf(userId) >= 0;

  Future<void> join({
    required String roomId,
    required String ownerId,
    required int myUid,
  }) async {
    if (_roomId == roomId && _joined) return;
    await leave(notifyServer: false);
    _roomId = roomId;
    _ownerId = ownerId;
    _myUid = myUid;
    messages.value = const [];
    _subscribeRoomChannel(roomId);
    connectionState.value = AgoraRoomConnection.connecting;
    lastError.value = null;
    try {
      final token = await _fetchToken();
      if (token == null) throw StateError('agora token unavailable');
      final engine = createAgoraRtcEngine();
      _engine = engine;
      await engine.initialize(RtcEngineContext(
        appId: AgoraConfig.effectiveAppId,
        channelProfile: ChannelProfileType.channelProfileLiveBroadcasting,
      ));
      engine.registerEventHandler(RtcEngineEventHandler(
        onJoinChannelSuccess: (connection, elapsed) {
          _joined = true;
          connectionState.value = AgoraRoomConnection.connected;
        },
        onConnectionStateChanged: (connection, state, reason) {
          if (state == ConnectionStateType.connectionStateReconnecting) {
            connectionState.value = AgoraRoomConnection.reconnecting;
          } else if (state == ConnectionStateType.connectionStateConnected &&
              _joined) {
            connectionState.value = AgoraRoomConnection.connected;
          } else if (state == ConnectionStateType.connectionStateFailed) {
            connectionState.value = AgoraRoomConnection.failed;
            _scheduleRejoin();
          }
        },
        onAudioVolumeIndication: (connection, speakers, speakerNumber, totalVolume) {
          final speaking = <String>{};
          for (final speaker in speakers) {
            if ((speaker.volume ?? 0) > 5) {
              final uid = (speaker.uid ?? 0) == 0 ? _myUid : speaker.uid;
              if (uid != null) speaking.add(uid.toString());
            }
          }
          if (!setEquals(speaking, activeSpeakers.value)) {
            activeSpeakers.value = speaking;
          }
        },
        onTokenPrivilegeWillExpire: (connection, token) async {
          final fresh = await _fetchToken();
          if (fresh != null) await _engine?.renewToken(fresh);
        },
        onUserJoined: (connection, remoteUid, elapsed) => refreshSeats(),
        onUserOffline: (connection, remoteUid, reason) => refreshSeats(),
        onError: (err, msg) {
          lastError.value = '$err $msg';
          debugPrint('[AgoraRoom] error $err $msg');
        },
      ));
      await engine.enableAudio();
      await engine.enableAudioVolumeIndication(
        interval: 200,
        smooth: 3,
        reportVad: true,
      );
      await engine.joinChannel(
        token: token,
        channelId: roomId,
        uid: myUid,
        options: ChannelMediaOptions(
          autoSubscribeAudio: true,
          publishMicrophoneTrack: _publisher,
          clientRoleType: _publisher
              ? ClientRoleType.clientRoleBroadcaster
              : ClientRoleType.clientRoleAudience,
          audienceLatencyLevel:
              AudienceLatencyLevelType.audienceLatencyLevelLowLatency,
        ),
      );
      _joined = true;
      connectionState.value = AgoraRoomConnection.connected;
      isMicEnabled.value = _publisher;
      _startSeatPoll();
      _scheduleTokenRenewal();
    } catch (e) {
      lastError.value = '$e';
      connectionState.value = AgoraRoomConnection.failed;
      debugPrint('[AgoraRoom] join failed: $e');
    }
  }

  /// Take seat [index] (or move to it): the server seats first, then the
  /// publisher token, then the microphone goes live — the kit's order.
  Future<bool> takeSeat(int index) async {
    final roomId = _roomId;
    if (roomId == null) return false;
    try {
      await di<DioFactory>().post(
        '${EndPoints.baseURL}/rooms/up-microphone',
        data: {
          'room_id': int.tryParse(roomId) ?? roomId,
          'owner_id': int.tryParse(_ownerId ?? '') ?? _ownerId,
          'position': index,
        },
      );
    } catch (e) {
      debugPrint('[AgoraRoom] up-microphone failed: $e');
      return false;
    }
    await refreshSeats();
    // The publisher token rides inside the media options (see _publishFromSeat).
    await _publishFromSeat();
    // Seated is the server's truth: a slow publish must not report
    // "could not take the seat" to someone already on it.
    return _myUid != null && seatIndexOf(_myUid!.toString()) >= 0;
  }

  Future<bool> leaveSeat() async {
    final roomId = _roomId;
    if (roomId == null) return false;
    try {
      await di<DioFactory>().post(
        '${EndPoints.baseURL}/rooms/leave-microphone',
        data: {
          'room_id': int.tryParse(roomId) ?? roomId,
          'owner_id': int.tryParse(_ownerId ?? '') ?? _ownerId,
        },
      );
    } catch (e) {
      debugPrint('[AgoraRoom] leave-microphone failed: $e');
      // The seat row may already be gone server-side before a later error;
      // fall through to the forced refresh instead of reporting failure
      // while still drawn seated.
    }
    // Forced: an in-flight poll started before the leave would otherwise
    // be joined and redraw the seat occupied.
    await refreshSeats(force: true);
    try {
      await _engine?.muteLocalAudioStream(true);
      await _engine?.updateChannelMediaOptions(const ChannelMediaOptions(
        autoSubscribeAudio: true,
        publishMicrophoneTrack: false,
        clientRoleType: ClientRoleType.clientRoleAudience,
        audienceLatencyLevel:
            AudienceLatencyLevelType.audienceLatencyLevelLowLatency,
      ));
    } catch (_) {}
    isMicEnabled.value = false;
    canPublish.value = false;
    _publisher = false;
    // Server truth, not optimism: still seated after a forced refresh
    // means the leave really was refused and the sheet says so.
    return _myUid == null || seatIndexOf(_myUid!.toString()) < 0;
  }

  Future<void> setMicrophoneEnabled(bool enabled) async {
    if (enabled && (!canPublish.value || _mutedByModerator)) return;
    await _engine?.muteLocalAudioStream(!enabled);
    isMicEnabled.value = enabled;
  }

  Future<void> refreshSeats({bool force = false}) async {
    final roomId = _roomId;
    if (roomId == null) return;
    try {
      final response = await di<DioFactory>().get(
        '${EndPoints.baseURL}/agora/room-state',
        queryParameters: {'room_id': roomId},
        forceRefresh: force,
      );
      final body = response.data;
      final data = body is Map ? body['data'] : null;
      if (data is! Map) return;
      final list = data['seats'];
      if (list is List) {
        seats.value = [
          for (final row in list.whereType<Map>())
            AgoraSeat(
              index: (row['position'] as num?)?.toInt() ?? 0,
              userId: row['user_id']?.toString(),
              locked: row['locked'] == true,
              muted: row['muted'] == true,
              userName: row['user_name']?.toString(),
              userImage: row['user_image']?.toString(),
            ),
        ];
        mutedParticipants.value = {
          for (final seat in seats.value)
            if (seat.muted && seat.userId != null) seat.userId!,
        };
      }
      final people = data['visitors'];
      if (people is List) {
        visitors.value = [
          for (final row in people.whereType<Map>())
            UTDParticipant(
              id: row['user_id']?.toString() ?? '',
              name: row['user_name']?.toString() ?? '',
              attributes: {
                if (row['user_image'] != null)
                  'avatar': row['user_image'].toString(),
              },
            ),
        ];
      }
      final adminList = data['admins'];
      if (adminList is List) {
        admins.value = {for (final id in adminList) id.toString()};
      }
      modeId.value = data['mode']?.toString();
      commentsClosed.value = data['comments_closed'] == true;
      final me = data['me'];
      if (me is Map) {
        myRole.value = me['role']?.toString() ?? 'audience';
        final perms = me['permissions'];
        myPermissions.value =
            perms is List ? {for (final p in perms) p.toString()} : const {};
        chatBanned.value = me['chat_muted'] == true;
      }
      await _applyOwnSeatState();
    } catch (e) {
      debugPrint('[AgoraRoom] seat state failed: $e');
    }
  }

  /// My seat as the server holds it decides my microphone, as the kit's
  /// seat state did: removed from the seat -> audience; moderator-muted ->
  /// silent; unmuted again while seated -> publish again.
  Future<void> _applyOwnSeatState() async {
    final myId = _myUid?.toString();
    if (myId == null || !_joined) return;
    AgoraSeat? mine;
    for (final seat in seats.value) {
      if (seat.userId == myId) mine = seat;
    }
    if (mine == null) {
      if (_publisher) {
        _publisher = false;
        canPublish.value = false;
        isMicEnabled.value = false;
        try {
          await _engine?.muteLocalAudioStream(true);
          await _engine?.updateChannelMediaOptions(const ChannelMediaOptions(
            autoSubscribeAudio: true,
            publishMicrophoneTrack: false,
            clientRoleType: ClientRoleType.clientRoleAudience,
            audienceLatencyLevel:
                AudienceLatencyLevelType.audienceLatencyLevelLowLatency,
          ));
        } catch (_) {}
      }
      _mutedByModerator = false;
      return;
    }
    if (mine.muted && !_mutedByModerator) {
      _mutedByModerator = true;
      isMicEnabled.value = false;
      canPublish.value = false;
      try {
        await _engine?.muteLocalAudioStream(true);
      } catch (_) {}
    } else if (!mine.muted && _mutedByModerator) {
      _mutedByModerator = false;
      await _publishFromSeat();
    }
  }

  Future<bool> _publishFromSeat() async {
    final token = await _fetchToken();
    if (token == null || !_publisher) return false;
    try {
      await _engine?.muteLocalAudioStream(true);
      await _engine?.updateChannelMediaOptions(ChannelMediaOptions(
        autoSubscribeAudio: true,
        publishMicrophoneTrack: true,
        enableAudioRecordingOrPlayout: true,
        clientRoleType: ClientRoleType.clientRoleBroadcaster,
        token: token,
      ));
      await _engine?.muteLocalAudioStream(false);
      isMicEnabled.value = true;
      return true;
    } catch (e) {
      debugPrint('[AgoraRoom] publish failed: $e');
      return false;
    }
  }

  bool isSeatLocked(int index) =>
      seats.value.any((s) => s.index == index && s.locked);

  Stream<List<UTDParticipant>> get participantsStream async* {
    yield visitors.value;
    yield* Stream.periodic(const Duration(seconds: 5), (_) => visitors.value);
  }

  /// Speaker button: silence or restore everyone else, locally only — the
  /// kit's muteAllRemoteAudio, no power over anyone else's microphone.
  Future<void> muteAllRemoteAudio(bool muted) async {
    isAllRemoteAudioMuted.value = muted;
    try {
      await _engine?.muteAllRemoteAudioStreams(muted);
    } catch (_) {}
  }

  // ── moderation: the UTD menus' acts, gated on the server ────────────────

  Future<bool> moderate(
    String action, {
    String? userId,
    int? position,
    int? durationMinutes,
  }) async {
    final roomId = _roomId;
    if (roomId == null) return false;
    try {
      await di<DioFactory>().post(
        '${EndPoints.baseURL}/agora/moderate',
        data: {
          'room_id': int.tryParse(roomId) ?? roomId,
          'action': action,
          if (userId != null) 'user_id': int.tryParse(userId) ?? userId,
          if (position != null) 'position': position,
          if (durationMinutes != null) 'duration_minutes': durationMinutes,
        },
      );
      await refreshSeats();
      return true;
    } catch (e) {
      debugPrint('[AgoraRoom] moderate $action failed: $e');
      return false;
    }
  }

  Future<bool> lockSeat(int index) => moderate('lock_seat', position: index);
  Future<bool> unlockSeat(int index) =>
      moderate('unlock_seat', position: index);
  Future<bool> muteSeat(int index) => moderate('mute_seat', position: index);
  Future<bool> unmuteSeat(int index) =>
      moderate('unmute_seat', position: index);
  Future<bool> removeFromMic(String userId) =>
      moderate('remove_from_mic', userId: userId);
  Future<bool> kickUser(String userId, int durationMinutes) =>
      moderate('kick', userId: userId, durationMinutes: durationMinutes);
  Future<bool> unbanUser(String userId) => moderate('unban', userId: userId);
  Future<bool> inviteToSpeak(String userId, {int? seatIndex}) =>
      moderate('invite', userId: userId, position: seatIndex);
  Future<bool> clearChat() => moderate('clear_chat');

  Future<List<Map<String, dynamic>>> listBans() async {
    final roomId = _roomId;
    if (roomId == null) return const [];
    try {
      final response = await di<DioFactory>().get(
        '${EndPoints.baseURL}/agora/bans',
        queryParameters: {'room_id': roomId},
      );
      final body = response.data;
      final data = body is Map ? body['data'] : null;
      final list = data is Map ? data['bans'] : null;
      if (list is List) {
        return [for (final row in list.whereType<Map>()) Map<String, dynamic>.from(row)];
      }
    } catch (e) {
      debugPrint('[AgoraRoom] bans failed: $e');
    }
    return const [];
  }

  // ── chat and room data frames ───────────────────────────────────────────

  Future<bool> sendChat(String text, {Map<String, dynamic>? userData}) async {
    final roomId = _roomId;
    if (roomId == null || chatBanned.value) {
      lastChatRejection.value =
          chatBanned.value ? 'chat_muted' : 'not_connected';
      return false;
    }
    lastChatRejection.value = null;
    final messageId =
        '${_myUid ?? 0}-${DateTime.now().microsecondsSinceEpoch}';
    // The sender sees his own line at once, the way the kit's echo drew it:
    // the server only broadcasts and swallows a broadcast failure, so a lost
    // Pusher echo used to erase the message for its sender despite the 200.
    // The echo, when it lands, is dropped by the message_id dedupe in
    // _subscribeRoomChannel. Only real chat lines (type=message: the input
    // board, the join line, the admin line — all lines the view already
    // draws) are shown locally; games and any other frame keep waiting for
    // their echo, so no system line is invented here.
    final showLocally = userData?['type'] == 'message';
    if (showLocally) {
      messages.value = [
        ...messages.value,
        UTDChatMessage(
          senderUserId:
              userData?['senderId']?.toString() ?? _myUid?.toString() ?? '',
          senderIdentity: _myUid?.toString(),
          senderName: userData?['senderName']?.toString() ?? '',
          text: text,
          timestamp: DateTime.now(),
          userData: Map<String, dynamic>.from(userData ?? const {}),
          messageID: messageId,
        ),
      ];
    }
    if (showLocally) {
      unawaited(traceClient('local_echo:${messages.value.length}'));
    }
    try {
      final response = await di<DioFactory>().post(
        '${EndPoints.baseURL}/agora/message',
        data: {
          'room_id': int.tryParse(roomId) ?? roomId,
          'text': text,
          'user_data': userData ?? const {},
          'message_id': messageId,
        },
      );
      final body = response.data;
      if (body is Map && body['success'] == false) {
        if (showLocally) {
          messages.value = [
            for (final m in messages.value)
              if (m.messageID != messageId) m,
          ];
        }
        lastChatRejection.value = _rejectionCode(body);
        return false;
      }
      if (showLocally) {
        unawaited(traceClient('accepted:${messages.value.length}'));
      }
      return true;
    } catch (e) {
      if (showLocally) {
        messages.value = [
          for (final m in messages.value)
            if (m.messageID != messageId) m,
        ];
      }
      // A refusal (403 comments_closed / chat_muted / banned) arrives
      // here, not in the success:false branch: Dio throws on it.
      lastChatRejection.value = _rejectionCode(_errorBody(e));
      debugPrint('[AgoraRoom] chat failed: $e');
      return false;
    }
  }

  /// The refusal code inside an apiResponse body (`data.code`, falling
  /// back to the message the server sent), or 'send_failed' when the
  /// body carries neither — a network or server failure, still told.
  static String _rejectionCode(Object? body) {
    if (body is Map) {
      final data = body['data'];
      if (data is Map && data['code'] != null) {
        return data['code'].toString();
      }
      final message = body['message']?.toString() ?? '';
      if (message.isNotEmpty) return message;
    }
    return 'send_failed';
  }

  /// The response body a Dio failure carries, read dynamically so this
  /// layer needs no Dio import of its own.
  static Object? _errorBody(Object error) {
    try {
      return (error as dynamic).response?.data;
    } catch (_) {
      return null;
    }
  }

  void addDisplayMessage(UTDChatMessage message) {
    messages.value = [...messages.value, message];
  }

  void clearMessages() {
    messages.value = const [];
  }

  /// Temporary room-chat trace (read at ?diag=9 beside the server's own
  /// outcomes): which stage the sender's line reached on this device and
  /// how many lines the controller held then. Fire and forget; a trace
  /// failure never touches the chat.
  Future<void> traceClient(String stage) async {
    final roomId = _roomId;
    if (roomId == null) return;
    try {
      await di<DioFactory>().post(
        '${EndPoints.baseURL}/agora/data',
        data: {
          'room_id': int.tryParse(roomId) ?? roomId,
          'frame': {'trace': 'room_chat_client', 'stage': stage},
        },
      );
    } catch (_) {}
  }

  Future<void> sendRoomDataFrame(Map<String, dynamic> frame,
      {String? targetUserId}) async {
    final roomId = _roomId;
    if (roomId == null) return;
    try {
      await di<DioFactory>().post(
        '${EndPoints.baseURL}/agora/data',
        data: {
          'room_id': int.tryParse(roomId) ?? roomId,
          'frame': frame,
          if (targetUserId != null) 'target_user_id': targetUserId,
        },
      );
    } catch (e) {
      debugPrint('[AgoraRoom] data frame failed: $e');
    }
  }

  void _subscribeRoomChannel(String roomId) {
    _roomSub?.cancel();
    _roomSub = RealtimeLinks.subscribe('private-room.$roomId').listen((event) {
      if (event.event != 'agora-room') return;
      final payload = event.payload;
      if (payload is! Map) return;
      final map = Map<String, dynamic>.from(payload);
      switch (map['kind']) {
        case 'chat':
          final id = map['message_id']?.toString() ?? '';
          if (id.isNotEmpty &&
              messages.value.any((m) => m.messageID == id)) {
            return;
          }
          final userData = map['user_data'];
          messages.value = [
            ...messages.value,
            UTDChatMessage(
              senderUserId: map['sender_id']?.toString() ?? '',
              senderIdentity: map['sender_id']?.toString(),
              senderName: map['sender_name']?.toString() ?? '',
              text: map['text']?.toString() ?? '',
              timestamp: DateTime.fromMillisecondsSinceEpoch(
                  (map['timestamp'] as num?)?.toInt() ??
                      DateTime.now().millisecondsSinceEpoch),
              userData: userData is Map
                  ? Map<String, dynamic>.from(userData)
                  : const {},
              messageID: id.isEmpty ? null : id,
            ),
          ];
        case 'data':
          final target = map['target_user_id']?.toString();
          if (target != null && target != _myUid?.toString()) return;
          final frame = map['frame'];
          if (frame is Map &&
              map['server'] == true &&
              (frame['messageContent'] is Map &&
                  frame['messageContent']['message'] == 'removeChat')) {
            messages.value = const [];
          }
          if (frame is Map) {
            onDataFrame?.call(Map<String, dynamic>.from(frame),
                map['sender_id']?.toString(), map['server'] == true);
          }
        case 'moderation':
          lastModeration.value = map;
          refreshSeats();
      }
    });
  }

  void _scheduleRejoin() {
    if (_roomId == null || _rejoinAttempts >= 5) return;
    _rejoinAttempts++;
    _rejoinTimer?.cancel();
    _rejoinTimer = Timer(Duration(seconds: 2 * _rejoinAttempts), () async {
      final roomId = _roomId;
      final ownerId = _ownerId;
      final myUid = _myUid;
      if (roomId == null || ownerId == null || myUid == null) return;
      _joined = false;
      final keepRoom = roomId;
      await leave(notifyServer: false);
      await join(roomId: keepRoom, ownerId: ownerId, myUid: myUid);
      if (connectionState.value == AgoraRoomConnection.connected) {
        _rejoinAttempts = 0;
      }
    });
  }

  Future<String?> _fetchToken() async {
    final roomId = _roomId;
    if (roomId == null) return null;
    try {
      final response = await di<DioFactory>().post(
        '${EndPoints.baseURL}/agora/token',
        data: {'room_id': int.tryParse(roomId) ?? roomId},
      );
      final body = response.data;
      final data = body is Map ? body['data'] : null;
      if (data is Map) {
        _publisher = data['role'] == 'publisher';
        canPublish.value = _publisher;
        final token = data['token'];
        if (token is String && token.isNotEmpty) return token;
      }
    } catch (e) {
      debugPrint('[AgoraRoom] token failed: $e');
    }
    return null;
  }

  void _startSeatPoll() {
    _seatPoll?.cancel();
    refreshSeats();
    // Seat truth is the server's table; the kit pushed it over its data
    // channel, this layer polls it. Five seconds keeps faces current
    // without loading the room.
    _seatPoll = Timer.periodic(const Duration(seconds: 5), (_) {
      refreshSeats();
    });
  }

  void _scheduleTokenRenewal() {
    _tokenTimer?.cancel();
    _tokenTimer = Timer(const Duration(minutes: 50), () async {
      final fresh = await _fetchToken();
      if (fresh != null && _joined) {
        try {
          await _engine?.renewToken(fresh);
        } catch (_) {}
      }
      if (_roomId != null) _scheduleTokenRenewal();
    });
  }

  Future<void> leave({bool notifyServer = true}) async {
    minimized = false;
    // The kit cleared my seat row when its engine left; without this the
    // seat stays taken by a ghost. Best effort, before the engine goes.
    final leavingRoomId = _roomId;
    if (notifyServer && leavingRoomId != null) {
      try {
        await di<DioFactory>().post(
          '${EndPoints.baseURL}/agora/leave',
          data: {'room_id': int.tryParse(leavingRoomId) ?? leavingRoomId},
        );
      } catch (_) {}
    }
    _seatPoll?.cancel();
    _tokenTimer?.cancel();
    _rejoinTimer?.cancel();
    await _roomSub?.cancel();
    _roomSub = null;
    if (_roomId != null) {
      unawaited(RealtimeLinks.unsubscribe('private-room.$_roomId'));
    }
    final engine = _engine;
    _engine = null;
    _roomId = null;
    _joined = false;
    _publisher = false;
    canPublish.value = false;
    isMicEnabled.value = false;
    activeSpeakers.value = const {};
    seats.value = const [];
    visitors.value = const [];
    messages.value = const [];
    mutedParticipants.value = const {};
    chatBanned.value = false;
    _mutedByModerator = false;
    connectionState.value = AgoraRoomConnection.idle;
    if (engine != null) {
      try {
        await engine.leaveChannel();
      } catch (_) {}
      try {
        await engine.release();
      } catch (_) {}
    }
  }
}
