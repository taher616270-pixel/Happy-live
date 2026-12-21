import 'package:flutter/foundation.dart' show ValueListenable;
import 'package:utd_media_client/utd_media_client.dart';
import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import '../models/data_frame.dart';
import 'log.dart';
import 'room_feed.dart';

/// [UTDRoomFeed] over a session of `utd_stream_sdk` ([sdk.UTDRoom]), so the participant list and the chat can ride the
/// SDK's connection (S-12 c). Same contract as the kit's own room manager, which the shared contract test asserts:
///
///  * the four participant streams are the room's own events (the SDK forwards them on `events`);
///  * frames carry the engine's id and the server-stamped sender, and a repeated delivery was already dropped by the SDK;
///  * [sendData] never throws. The SDK throws `chat_banned` / `not_connected` / a timeout; the kit's UI has always been
///    handed a quiet failure (a banned or offline sender must not break the screen), so it is logged here and returned.
class UTDSdkRoomFeed implements UTDRoomFeed {
  UTDSdkRoomFeed(this._room);

  final sdk.UTDRoom _room;

  Stream<T> _only<T extends RoomEvent>() => _room.events.where((e) => e is T).cast<T>();

  @override
  ValueListenable<Set<String>> get micMutedByMessage => _room.mutedByMessage;

  @override
  LocalParticipant? get localParticipant => _room.localParticipant;

  @override
  List<RemoteParticipant> get remoteParticipants => _room.remoteParticipants.value;

  @override
  Stream<Participant> get participantJoinedStream => _only<ParticipantConnectedEvent>().map((e) => e.participant);

  @override
  Stream<Participant> get participantLeftStream => _only<ParticipantDisconnectedEvent>().map((e) => e.participant);

  @override
  Stream<Participant> get participantAttributesChangedStream =>
      _only<ParticipantAttributesChanged>().map((e) => e.participant);

  @override
  Stream<Participant> get participantMetadataChangedStream =>
      _only<ParticipantMetadataUpdatedEvent>().map((e) => e.participant);

  @override
  Stream<UTDDataFrame> get dataFrameStream => _room.dataFrames
      .map((f) => UTDDataFrame(payload: f.payload, id: f.id, senderIdentity: f.senderIdentity));

  @override
  Future<void> sendData(Map<String, dynamic> data, {List<String>? destinationIdentities}) async {
    try {
      await _room.sendJson(data, to: destinationIdentities);
    } catch (e) {
      utdLog(() => '⚠️ [UTDSdkRoomFeed] sendData failed: $e');
    }
  }
}
