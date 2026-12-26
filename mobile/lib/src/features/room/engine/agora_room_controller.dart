import 'dart:async';

import 'package:agora_rtc_engine/agora_rtc_engine.dart';
import 'package:flutter/foundation.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';
import 'package:general/src/features/room/engine/agora_config.dart';

/// One seat of the room as the server's microphones table holds it.
class AgoraSeat {
  final int index;
  final String? userId;
  final bool locked;
  final String? userName;
  final String? userImage;

  const AgoraSeat({
    required this.index,
    this.userId,
    this.locked = false,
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
    await leave();
    _roomId = roomId;
    _ownerId = ownerId;
    _myUid = myUid;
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
    final token = await _fetchToken();
    if (token == null || !_publisher) return false;
    try {
      // The publisher token rides inside the media options: that is the
      // documented way a role switch takes its new token (renewToken alone
      // keeps the audience privileges the channel was joined with, and the
      // publish then fails). Mute first, switch, then unmute — Agora's own
      // seat-switch order.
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
      return false;
    }
    await refreshSeats();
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
    return true;
  }

  Future<void> setMicrophoneEnabled(bool enabled) async {
    if (enabled && !canPublish.value) return;
    await _engine?.muteLocalAudioStream(!enabled);
    isMicEnabled.value = enabled;
  }

  Future<void> refreshSeats() async {
    final roomId = _roomId;
    if (roomId == null) return;
    try {
      final response = await di<DioFactory>().get(
        '${EndPoints.baseURL}/agora/room-state',
        queryParameters: {'room_id': roomId},
      );
      final body = response.data;
      final data = body is Map ? body['data'] : null;
      final list = data is Map ? data['seats'] : null;
      if (list is List) {
        seats.value = [
          for (final row in list.whereType<Map>())
            AgoraSeat(
              index: (row['position'] as num?)?.toInt() ?? 0,
              userId: row['user_id']?.toString(),
              locked: row['locked'] == true,
              userName: row['user_name']?.toString(),
              userImage: row['user_image']?.toString(),
            ),
        ];
      }
    } catch (e) {
      debugPrint('[AgoraRoom] seat state failed: $e');
    }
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

  Future<void> leave() async {
    _seatPoll?.cancel();
    _tokenTimer?.cancel();
    final engine = _engine;
    _engine = null;
    _roomId = null;
    _joined = false;
    _publisher = false;
    canPublish.value = false;
    isMicEnabled.value = false;
    activeSpeakers.value = const {};
    seats.value = const [];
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
