import 'package:flutter/foundation.dart' show ValueListenable;
import 'package:utd_media_client/utd_media_client.dart';

import '../models/data_frame.dart';

/// What the room's participant list and chat need from a live session: who is here, who comes and goes, the data
/// messages that arrive and a way to send one. The kit's own [UTDRoomManager] is one implementation; a session of
/// `utd_stream_sdk` can be another (S-12 c), so the list and the chat do not care whose connection they ride.
abstract class UTDRoomFeed {
  LocalParticipant? get localParticipant;
  List<RemoteParticipant> get remoteParticipants;

  Stream<Participant> get participantJoinedStream;
  Stream<Participant> get participantLeftStream;
  Stream<Participant> get participantAttributesChangedStream;
  Stream<Participant> get participantMetadataChangedStream;

  /// The identities that said (data topic `utd.mic_state`) that their microphone is muted although their track is open for the media
  /// server: a host who plays a song into the room and muted the microphone. The room's participant list shows them as muted.
  ValueListenable<Set<String>> get micMutedByMessage;

  /// Every data message with the identity the media server stamped on it, duplicates already dropped.
  Stream<UTDDataFrame> get dataFrameStream;

  /// Sends one JSON message. Never throws: a failure is logged (a banned or offline sender must not break the UI).
  Future<void> sendData(Map<String, dynamic> data, {List<String>? destinationIdentities});
}
