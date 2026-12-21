import 'dart:async';

import 'package:flutter/foundation.dart';

import '../core/room_manager.dart';
import '../models/chat_message.dart';
import '../models/data_frame.dart';

class UTDChatController {
  final UTDRoomManager _roomManager;
  StreamSubscription<UTDDataFrame>? _dataSub;
  bool _disposed = false;

  final ValueNotifier<List<UTDChatMessage>> messages = ValueNotifier([]);

  /// Outgoing chat gate. When set and it returns `false`, [sendMessage] refuses
  /// to publish (the local user is banned from writing). Wired by
  /// [UTDRoomController].
  bool Function()? canSendChat;

  /// An incoming chat gate for the app, new in this kit: it receives the `senderUserId` the sender wrote, and a
  /// message the gate refuses is dropped instead of rendered. This kit has no comment lock, so there is no kit
  /// gate for it to replace; it is simply the app's own filter. The writing ban is separate and always applies on
  /// top of it: [banGate] is checked whatever this returns.
  bool Function(String senderUserId)? canReceiveChatFrom;

  /// An extra incoming gate for the app, given BOTH ids: who the room proved sent the message (null when it
  /// has no proof: a message from the app's own backend) and the `senderUserId` the sender wrote. It is
  /// applied in addition to every other gate; a message must pass all of them.
  bool Function(String? senderIdentity, String senderUserId)? canReceiveChatFromSender;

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

  /// Returns `false` when the message was dropped (empty text, writing ban, or
  /// not yet connected) so callers can keep the input text or retry.
  Future<bool> sendMessage(String text, {Map<String, dynamic>? userData}) async {
    final trimmed = text.trim();
    if (trimmed.isEmpty) return false;

    // Enforced in the send path, not only the UI, so a hidden composer cannot be bypassed.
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
  }

  void _onFrameReceived(UTDDataFrame frame) {
    final content = frame.payload['roomChat'] as Map<String, dynamic>?;
    if (content == null || !UTDChatMessage.isChat(content)) return;

    // [senderUserId] stays exactly as the sender wrote it: it is the app's own id and can differ from the
    // room identity (`user_123` vs `123`), and rewriting it would break every app that reads it. WHO sent the
    // message is a separate field, [senderIdentity], which only the room can set: the participant the
    // transport authenticated or, for a frame injected through the engine's REST send-data, the `_sender` the
    // engine stamped. The sender cannot choose either, so it is what every decision below is made on. Null
    // means the room has no proof of a sender: that is a message from the app's own backend.
    final msg = UTDChatMessage.fromJson(content).withSenderIdentity(frame.verifiedSender);
    final identity = msg.senderIdentity;

    final localId = _roomManager.localParticipant?.identity;
    if ((identity != null && identity == localId) || msg.senderUserId == localId) return;

    // The app's own gate, when it set one: it sees the id the sender wrote.
    if (canReceiveChatFrom != null && !canReceiveChatFrom!(msg.senderUserId)) return;
    // The writing ban applies on top of any of that: an app's gate cannot free a banned sender.
    if (identity != null && banGate != null && !banGate!(identity)) return;

    if (canReceiveChatFromSender != null && !canReceiveChatFromSender!(identity, msg.senderUserId)) return;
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
    canSendChat = null;
    canReceiveChatFrom = null;
    canReceiveChatFromSender = null;
    banGate = null;
    messages.dispose();
  }
}
