import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';

/// The result of flipping a guest's mic: whether the kit accepted it, and
/// the state the mic is in now (the caller words its notice from it).
class LiveMicToggle {
  const LiveMicToggle({required this.ok, required this.nowMuted});

  final bool ok;
  final bool nowMuted;
}

/// Where the live (video) room's mini-window is.
enum LiveMinimizeState { none, minimizing, restoring }

/// What the room feature needs from the live session it shares the room
/// lifecycle with, without importing the live feature or its kit: the same
/// moderation, chat and minimize actions the room runs on its own audio
/// session, and the few live-only touches (host follow, guest stage, room
/// data). The live feature provides it; with no live room
/// [LiveSessions.available] is false and every action is a no-op that answers
/// "not done".
abstract interface class LiveSession {
  /// A live controller is held (the viewer is in, or minimized out of, a live
  /// room). [changes] fires when that flips.
  bool get isActive;
  Listenable get changes;

  /// Id and owner id of the live room held, or null.
  String? get roomId;
  int? get ownerId;

  // ── moderation (same meaning as the audio controller's) ──
  Future<bool> banUser(String userId, {int? durationSeconds});

  /// Flips the remote mic of [userId]. Null when that user is not on a seat.
  Future<LiveMicToggle?> toggleRemoteMic(String userId);
  Future<void> changeRole(String userId, String role);

  // ── chat ──
  /// Sends [message] (a chat line type or text) into the live chat.
  void sendChatMessage(String message, {Map<String, dynamic>? userData});

  /// Shows a local system line in the live chat.
  void showSystemLine(String text);
  Future<void> refreshParticipants();

  // ── minimize ──
  ValueListenable<LiveMinimizeState> get minimizeState;

  /// A live room is held and its mini-window is up.
  bool get isMinimizing;
  bool startMinimize(BuildContext roomContext);
  void restoreMinimized();
  void closeMinimized();

  /// The floating mini-window while minimized, else null.
  Widget? buildMiniWindow();

  /// Leaves the live room for good (dismisses the mini-window first).
  Future<void> leave();

  // ── live-only touches ──
  /// Applies a `live_meta_updated` change to the held live room (any of
  /// these may be null: leave it as it is).
  void applyMeta({String? name, String? description, String? cover});
  void noteHostFollowed(int userId);
  void addGuestStageTouches(Iterable<String> recipientIds, int amount);
  void sendRoomData(Map<String, dynamic> data, {String? userId});
  void reset();
}

class _NoLive implements LiveSession {
  _NoLive();

  final ValueNotifier<LiveMinimizeState> _state =
      ValueNotifier<LiveMinimizeState>(LiveMinimizeState.none);
  final ChangeNotifier _changes = ChangeNotifier();

  @override
  bool get isActive => false;
  @override
  Listenable get changes => _changes;
  @override
  String? get roomId => null;
  @override
  int? get ownerId => null;
  @override
  Future<bool> banUser(String userId, {int? durationSeconds}) async => false;
  @override
  Future<LiveMicToggle?> toggleRemoteMic(String userId) async => null;
  @override
  Future<void> changeRole(String userId, String role) async {}
  @override
  void sendChatMessage(String message, {Map<String, dynamic>? userData}) {}
  @override
  void showSystemLine(String text) {}
  @override
  Future<void> refreshParticipants() async {}
  @override
  ValueListenable<LiveMinimizeState> get minimizeState => _state;
  @override
  bool get isMinimizing => false;
  @override
  bool startMinimize(BuildContext roomContext) => false;
  @override
  void restoreMinimized() {}
  @override
  void closeMinimized() {}
  @override
  Widget? buildMiniWindow() => null;
  @override
  Future<void> leave() async {}
  @override
  void applyMeta({String? name, String? description, String? cover}) {}
  @override
  void noteHostFollowed(int userId) {}
  @override
  void addGuestStageTouches(Iterable<String> recipientIds, int amount) {}
  @override
  void sendRoomData(Map<String, dynamic> data, {String? userId}) {}
  @override
  void reset() {}
}

abstract final class LiveSessions {
  const LiveSessions._();

  static final LiveSession none = _NoLive();

  static LiveSession _current = none;

  /// False in a build without the live feature.
  static bool get available => !identical(_current, none);

  static LiveSession get current => _current;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(LiveSession session) => _current = session;

  static void clear() => _current = none;
}
