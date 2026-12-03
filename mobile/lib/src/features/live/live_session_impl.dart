import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/components/utd_stream/live_session.dart' show LiveSession, LiveMicToggle, LiveMinimizeState;
import 'package:general/src/components/utd_stream/system_lines.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;

/// Flips a remote mic. The live kit drives it at the engine, so passing the
/// CURRENT muted state turns it back on, and the other way round.
Future<LiveMicToggle> flipRemoteMic({
  required bool wasMuted,
  required Future<bool> Function(bool enabled) setRemoteMicEnabled,
}) async {
  final ok = await setRemoteMicEnabled(wasMuted);
  return LiveMicToggle(ok: ok, nowMuted: ok ? !wasMuted : wasMuted);
}

/// The one session the live module provides, so providing it again (a
/// container rebuild) is the same object.
const String _systemSenderUserId = '-1';

final LiveSessionImpl liveSession = LiveSessionImpl();

/// The live room as the audio room's code sees it, over [LiveRoomData].
class LiveSessionImpl implements LiveSession {
  LiveSessionImpl([LiveRoomData? data]) : _data = data ?? LiveRoomData.instance;

  final LiveRoomData _data;

  live.UTDRoomController? get _c => _data.liveController;

  @override
  bool get isActive => _c != null;

  @override
  Listenable get changes => _data.liveControllerNotifier;

  @override
  String? get roomId => _data.roomOrNull?.streamId?.toString();

  @override
  int? get ownerId => _data.roomOrNull?.ownerId;

  @override
  Future<bool> banUser(String userId, {int? durationSeconds}) async {
    final c = _c;
    if (c == null) return false;
    return c.banUser(userId, durationSeconds: durationSeconds);
  }

  @override
  Future<LiveMicToggle?> toggleRemoteMic(String userId) async {
    final c = _c;
    if (c == null) return null;
    if (c.seatController.getSeatIndexByUserId(userId) < 0) return null;
    return flipRemoteMic(
      wasMuted: c.mutedParticipants.value.contains(userId),
      setRemoteMicEnabled: (enabled) => c.setRemoteMicEnabled(userId, enabled),
    );
  }

  @override
  Future<void> changeRole(String userId, String role) async {
    await _c?.changeRole(targetIdentity: userId, role: role);
  }

  @override
  void sendChatMessage(String message, {Map<String, dynamic>? userData}) =>
      _data.chatController?.sendMessage(message, userData: userData);

  @override
  void showSystemLine(String text) {
    _data.chatController?.addDisplayMessage(buildLiveSystemLine(text));
  }

  @override
  Future<void> refreshParticipants() async => _c?.refreshParticipants();

  // The kit has no "restoring" state: it leaves `minimizing` for
  // `inAudioRoom` the moment a restore is attempted.
  @override
  late final ValueListenable<LiveMinimizeState> minimizeState =
      _MinimizeStateView(live.UTDMiniOverlayMachine.instance.stateNotifier);

  @override
  bool get isMinimizing => _c?.minimize.isMinimizing ?? false;

  @override
  bool startMinimize(BuildContext roomContext) =>
      _c?.minimize.startMinimize(roomContext) ?? false;

  @override
  void restoreMinimized() => _c?.minimize.restoreWithNavigator();

  @override
  void closeMinimized() => _c?.minimize.close();

  @override
  Widget? buildMiniWindow() {
    final c = _c;
    if (c == null) return null;
    if (live.UTDMiniOverlayMachine.instance.stateNotifier.value !=
        live.UTDMiniOverlayState.minimizing) {
      return null;
    }
    return live.UTDMiniOverlayPage(controller: c);
  }

  @override
  Future<void> leave() async {
    final c = _c;
    if (c == null) return;
    if (c.minimize.isMinimizing) c.minimize.dismiss();
    await c.leave();
  }

  /// The host edited name/intro/cover mid-broadcast. `StreamModel.copyWith`
  /// writes into the model it is called on, so this does update the room.
  @override
  void applyMeta({String? name, String? description, String? cover}) {
    _data.roomOrNull
        ?.copyWith(title: name, intro: description, cover: cover);
    _c?.refreshParticipants();
  }

  @override
  void noteHostFollowed(int userId) => _data.noteHostFollowed(userId);

  @override
  void addGuestStageTouches(Iterable<String> recipientIds, int amount) =>
      _data.addGuestStageTouches(recipientIds, amount);

  @override
  void sendRoomData(Map<String, dynamic> data, {String? userId}) =>
      _data.sendLiveRoomData(data: data, userId: userId);

  @override
  void reset() => _data.reset();
}

/// The kit has no "restoring" state: it leaves `minimizing` for `inAudioRoom`
/// the moment a restore is attempted.
LiveMinimizeState liveMinimizeStateOf(live.UTDMiniOverlayState s) =>
    switch (s) {
      live.UTDMiniOverlayState.idle => LiveMinimizeState.none,
      live.UTDMiniOverlayState.minimizing => LiveMinimizeState.minimizing,
      live.UTDMiniOverlayState.inAudioRoom => LiveMinimizeState.restoring,
    };

class _MinimizeStateView extends ValueNotifier<LiveMinimizeState> {
  _MinimizeStateView(this._source) : super(_map(_source.value)) {
    _source.addListener(_sync);
  }

  final ValueListenable<live.UTDMiniOverlayState> _source;

  static LiveMinimizeState _map(live.UTDMiniOverlayState s) =>
      liveMinimizeStateOf(s);

  void _sync() => value = _map(_source.value);

  @override
  void dispose() {
    _source.removeListener(_sync);
    super.dispose();
  }
}

/// A local system line for the live chat: marked as ours and with the sender id
/// that opens no profile when tapped.
live.UTDChatMessage buildLiveSystemLine(String text) {
  final now = DateTime.now();
  return SystemLines.mark(live.UTDChatMessage(
    senderUserId: _systemSenderUserId,
    senderName: '',
    text: text,
    timestamp: now,
    messageID: 'sys-${now.microsecondsSinceEpoch}',
  ));
}
