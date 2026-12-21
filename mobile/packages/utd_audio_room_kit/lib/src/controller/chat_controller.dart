import 'dart:async';

import 'package:flutter/foundation.dart';

import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import '../core/room_feed.dart';
import '../models/chat_message.dart';
import '../models/data_frame.dart';

class UTDChatController {
  final UTDRoomFeed _roomManager;
  StreamSubscription<UTDDataFrame>? _dataSub;
  bool _disposed = false;

  final ValueNotifier<List<UTDChatMessage>> messages = ValueNotifier([]);

  /// Outgoing chat gate. When set and it returns `false`, [sendMessage] refuses
  /// to publish (used by the comment-lock feature: locked + not host/admin).
  /// Wired by [UTDRoomController] to `() => canIComment`.
  bool Function()? canSendChat;

  /// True while this device may not send data at all (the engine's writing ban took `canPublishData` away, or the
  /// room's `_chat_bans` list names the local user). Wired by [UTDRoomController]. When it is true [sendMessage]
  /// adds nothing locally, publishes nothing, and says why on [lastSendReason].
  bool Function()? dataBlocked;

  /// Why the last [sendMessage] returned `false` for a reason the developer must know: `chat_banned`, or
  /// `message_too_long` (over 500 characters: every receiver would drop it, so the sender must not see it either). Cleared at the
  /// start of every send. (An empty text, the comment lock and "not connected" keep returning `false` with null.)
  final ValueNotifier<String?> lastSendReason = ValueNotifier(null);

  /// The longest message the kit sends (and the longest a receiver shows).
  static const int maxMessageChars = 500;

  /// The receiving side's limits: a message over 500 characters is dropped, and so is every message of one member
  /// beyond 5 in any second. Chat travels straight between devices, so the receiver is where this can be enforced.
  final sdk.UTDChatInboundLimits inboundLimits = sdk.UTDChatInboundLimits();

  /// Incoming chat gate, as it has always been: it receives the `senderUserId` the sender wrote.
  ///
  /// If the app sets it, it REPLACES the kit's own comment-lock gate (the app decides what is shown in a
  /// locked room, as it could before). It does not replace the writing
  /// ban: [banGate] always applies on top.
  bool Function(String senderUserId)? get canReceiveChatFrom =>
      _appCanReceiveChatFrom ?? (id) => commentLockGate?.call(null, id) ?? true;

  set canReceiveChatFrom(bool Function(String senderUserId)? gate) => _appCanReceiveChatFrom = gate;

  /// What the app assigned to [canReceiveChatFrom], or null. The getter above returns the kit's own comment-lock
  /// gate (wrapped to the old one-argument shape) while the app has set none, so code that reads it and chains onto
  /// it (`final prev = chat.canReceiveChatFrom; chat.canReceiveChatFrom = (id) => prev!(id) && mine(id);`) keeps
  /// working exactly as it did when the kit stored its own gate in the field.
  bool Function(String senderUserId)? _appCanReceiveChatFrom;

  /// An extra incoming gate for the app, given BOTH ids: who the room proved sent the message (null when it
  /// has no proof: a message from the app's own backend) and the `senderUserId` the sender wrote. It is
  /// applied in addition to every other gate; a message must pass all of them.
  bool Function(String? senderIdentity, String senderUserId)? canReceiveChatFromSender;

  /// The kit's own comment-lock gate (set by [UTDRoomController]): in a locked room only host/admin chat
  /// is shown. Used only while the app has NOT set [canReceiveChatFrom]; an app that sets it takes the
  /// decision over, as it always could.
  bool Function(String? senderIdentity, String senderUserId)? commentLockGate;

  /// The kit's own writing-ban gate (set by [UTDRoomController]): `false` for a sender the server banned
  /// from writing. Applied ALWAYS, on top of whatever else the app or the kit decided, and only for a
  /// sender the room could identify (a message with no proof of a sender comes from the app's backend
  /// and is not judged by name).
  bool Function(String senderIdentity)? banGate;

  /// Cap on retained chat messages. In long-lived rooms the list otherwise
  /// grows unbounded, leaking memory and slowing every list rebuild.
  static const int _maxMessages = 300;

  UTDChatController(this._roomManager);

  /// Appends [msg], trimming the oldest entries past [_maxMessages].
  void _appendMessage(UTDChatMessage msg) {
    final next = [...messages.value, msg];
    messages.value = next.length > _maxMessages
        ? next.sublist(next.length - _maxMessages)
        : next;
  }

  /// Returns `false` when the message was dropped (empty text, comment-lock
  /// gate, or not yet connected) so callers can keep the input text or retry.
  Future<bool> sendMessage(String text, {Map<String, dynamic>? userData}) async {
    lastSendReason.value = null;
    final trimmed = text.trim();
    if (trimmed.isEmpty) return false;

    // A banned device's data is dropped by the media server WITHOUT an error. Without this check the kit added the
    // message to the sender's own list and the banned user saw it while nobody else did.
    if (dataBlocked?.call() ?? false) {
      lastSendReason.value = 'chat_banned';
      return false;
    }

    // Every receiver drops a message over the limit, so it must not appear at the sender either.
    if (trimmed.runes.length > maxMessageChars) {
      lastSendReason.value = 'message_too_long';
      return false;
    }

    // Comment-lock gate: refuse to publish when chat is locked and the local
    // user is not host/admin. Enforcement lives in the send path (not only the
    // UI) so a hidden composer can never be bypassed.
    if (canSendChat != null && !canSendChat!()) return false;

    final local = _roomManager.localParticipant;
    if (local == null) return false;

    final msg = UTDChatMessage(
      senderUserId: local.identity,
      senderName: local.name.isNotEmpty ? local.name : local.identity,
      text: trimmed,
      timestamp: DateTime.now(),
      userData: userData ?? {},
    );

    _appendMessage(msg);

    await _roomManager.sendData({'roomChat': msg.toJson()});
    return true;
  }

  void startListening() {
    _dataSub?.cancel();
    _dataSub = _roomManager.dataFrameStream.listen(_onFrameReceived);
    _nameSubs
      ..forEach((s) => s.cancel())
      ..clear();
    _remember(_roomManager.remoteParticipants);
    _nameSubs
      ..add(_roomManager.participantJoinedStream.listen((p) => _remember([p])))
      ..add(_roomManager.participantAttributesChangedStream.listen((p) => _remember([p])));
  }

  /// The name the server put in each participant's token, as last seen. A person who has left is still shown under it.
  final Map<String, String> _trustedNames = {};

  /// How many names are kept (the oldest goes first), so a long room cannot grow it without end.
  static const int maxTrustedNames = 500;
  final List<StreamSubscription<dynamic>> _nameSubs = [];

  void _remember(Iterable<dynamic> people) {
    for (final p in people) {
      final String id = p.identity as String;
      final String name = p.name as String;
      if (id.isEmpty || name.isEmpty) continue;
      _trustedNames.remove(id); // re-written at the end: the oldest one is the first
      _trustedNames[id] = name;
      if (_trustedNames.length > maxTrustedNames) _trustedNames.remove(_trustedNames.keys.first);
    }
  }

  /// The name shown for a message: the participant's name from the token (the transport's identity of the sender), else the one
  /// last seen, else the identity. The payload's `senderName` is never read for a message that has a proven sender: anybody can
  /// write anything there. A message with no proven sender is the server's own, and keeps the name it carries.
  String _trustedName(String identity) {
    for (final p in _roomManager.remoteParticipants) {
      if (p.identity == identity) _remember([p]);
    }
    return _trustedNames[identity] ?? identity;
  }

  static UTDChatMessage _withoutSystemMark(UTDChatMessage m) => UTDChatMessage(
        senderUserId: m.senderUserId,
        senderIdentity: m.senderIdentity,
        senderName: m.senderName,
        text: m.text,
        timestamp: m.timestamp,
        userData: Map<String, dynamic>.of(m.userData)..remove('system'),
        messageID: m.messageID,
      );

  void _onFrameReceived(UTDDataFrame frame) {
    final content = frame.payload['roomChat'] as Map<String, dynamic>?;
    if (content == null || !UTDChatMessage.isChat(content)) return;

    // [senderUserId] stays exactly as the sender wrote it: it is the app's own id and can differ from the
    // room identity (`user_123` vs `123`), and rewriting it would break every app that reads it. WHO sent the
    // message is a separate field, [senderIdentity], which only the room can set: the participant the
    // transport authenticated or, for a frame injected through the engine's REST send-data, the `_sender` the
    // engine stamped. The sender cannot choose either, so it is what every decision below is made on. Null
    // means the room has no proof of a sender: that is a message from the app's own backend.
    var msg = UTDChatMessage.fromJson(content).withSenderIdentity(frame.verifiedSender);
    final identity = msg.senderIdentity;
    if (identity != null) msg = msg.withSenderName(_trustedName(identity));
    // A system line is shown with no sender name, like the kit's own notices. Only a line with no proven sender (the app's own
    // backend, with the project secret) may be one: a participant who marks his line `system` would pass as the kit.
    if (identity != null && msg.userData.containsKey('system')) msg = _withoutSystemMark(msg);

    final localId = _roomManager.localParticipant?.identity;
    if ((identity != null && identity == localId) || msg.senderUserId == localId) return;

    // Comment lock: the app's own gate when it set one (it replaces the kit's, as it always did; it sees
    // the id the sender wrote), else the kit's.
    final lockOk = _appCanReceiveChatFrom != null
        ? _appCanReceiveChatFrom!(msg.senderUserId)
        : (commentLockGate?.call(identity, msg.senderUserId) ?? true);
    if (!lockOk) return;
    // The writing ban applies on top of any of that: an app's gate cannot free a banned sender.
    if (identity != null && banGate != null && !banGate!(identity)) return;

    if (canReceiveChatFromSender != null && !canReceiveChatFromSender!(identity, msg.senderUserId)) return;
    // Limits last: only a message that would be shown counts against a member's rate. The rate is judged on the PROVEN
    // identity only: a message with none (the app's own backend, a `system` line) is judged on length alone.
    if (inboundLimits.check(identity, msg.text) != sdk.UTDChatDrop.none) return;
    _appendMessage(msg);
  }

  void addDisplayMessage(UTDChatMessage message) {
    _appendMessage(message);
  }

  void clearMessages() {
    messages.value = [];
  }

  void stopListening() {
    _dataSub?.cancel();
    _dataSub = null;
  }

  void dispose() {
    if (_disposed) return;
    _disposed = true;
    stopListening();
    for (final s in _nameSubs) {
      s.cancel();
    }
    _nameSubs.clear();
    canSendChat = null;
    _appCanReceiveChatFrom = null;
    canReceiveChatFromSender = null;
    commentLockGate = null;
    banGate = null;
    dataBlocked = null;
    lastSendReason.dispose();
    messages.dispose();
  }
}
