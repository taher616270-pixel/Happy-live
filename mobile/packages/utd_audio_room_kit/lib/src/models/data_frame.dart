/// One data message delivered to the room, with the transport metadata the
/// decoded payload cannot carry.
///
/// `dataStream` hands over `jsonDecode(...)` of the payload and nothing else,
/// so an app has no way to tell two arrivals of ONE message from two separate
/// sends of the same content. That distinction is the whole difference between
/// a transport fault and a sender sending twice — so it is exposed here rather
/// than by injecting a reserved key into the app's own payload map, which
/// would change the shape every existing integration already parses.
class UTDDataFrame {
  const UTDDataFrame({
    required this.payload,
    this.id,
    this.senderIdentity,
  });

  /// Exactly what `dataStream` delivers — the decoded message.
  final Map<String, dynamic> payload;

  /// Unique id of this SEND, assigned by the engine.
  ///
  /// Two arrivals with the same id are one message delivered twice (a
  /// transport duplicate — the kit already drops those). Two arrivals with
  /// DIFFERENT ids are two separate sends, however identical their content:
  /// that is a real repeat and the kit will never collapse it.
  ///
  /// Null when the message came from another participant rather than the
  /// engine, or from an engine older than the one that stamps ids.
  final String? id;

  /// Identity of the participant who sent it, or null for a message the room did not receive from a
  /// participant (an engine message, a frame injected through the REST API, or a sender the SDK could
  /// no longer match to a participant).
  final String? senderIdentity;

  /// WHO sent it, as far as the room can prove: the participant the transport authenticated, or, for a
  /// frame a user injected through the engine's REST `send-data`, the `_sender` the ENGINE stamped on it
  /// (it overwrites whatever the client wrote there). Null means the room has no proof of a sender, which
  /// is what a message from your own backend looks like.
  ///
  /// A participant's own frame is NEVER read for `_sender`: the transport identity wins, so a payload
  /// that carries one cannot lend a participant someone else's name.
  String? get verifiedSender {
    if (senderIdentity != null) return senderIdentity;
    final stamp = payload['_sender'];
    return stamp is String && stamp.isNotEmpty ? stamp : null;
  }

  @override
  String toString() =>
      'UTDDataFrame(id: $id, from: ${senderIdentity ?? 'server'})';
}
