import 'package:flutter/widgets.dart';

/// NOTHING MAY PAUSE THE APP WHILE A ROOM IS CONNECTING.
///
/// A runtime-permission dialog is an Activity of its own: raising one pauses
/// ours. `RoomScreen`'s `onControllerReady` — which `utd_audio_room_kit` fires
/// immediately BEFORE its own `_connect()` — used to call
/// `Methods.requestPermission(Permission.bluetoothConnect)` straight out, on
/// every single room entry.
///
/// Measured on the owner's device (samsung2.log, 2026-09-22, room 117, four
/// launches in twelve minutes):
///
/// ```
/// PID 27270  07:23:46.915  GrantPermissionsActivity  (BLUETOOTH_CONNECT)
///            07:23:46.928  jingle_peerconnection_so loaded   <- engine connects
///            07:23:47.045  App backgrounded
///            07:23:48.646  App foregrounded
///            07:23:49.755  onConnectionChangeCONNECTED
///            ...           onAddTrack: 0      getUserMedia: 0
/// PID 28567  no permission dialog, no pause  -> onAddTrack: 2, getUserMedia: 1
/// PID 6955   no permission dialog, no pause  -> onAddTrack: 1, getUserMedia: 1
/// ```
///
/// The dialog went up 13 ms before the engine loaded its native library, so the
/// whole handshake ran with the app paused. The room reported CONNECTED on a
/// fresh 200 token and then carried no media in either direction for three
/// minutes — two people in one room, neither hearing the other, and not one
/// error anywhere. It is granted-once, so the very next launch was clean: that
/// is the whole "first entry broken, second entry fine" report.
///
/// Two things come out of that, and this file is both of them:
///   * [mayPrompt] — the rule. A permission dialog waits for a connected room
///     in the foreground.
///   * [RoomConnectWatchdog] — the guard. If the app is paused during a connect
///     anyway (an incoming call, a notification tap, a dialog we did not raise),
///     the session is suspect and must SAY so. Silence was the real bug: the
///     failure cost three minutes of a live conversation and left no trace.
class RoomConnectGuard {
  RoomConnectGuard._();

  /// True when it is safe to raise a runtime-permission dialog for a room.
  ///
  /// Connected, because pausing mid-handshake is what breaks the media session.
  /// Resumed, because a dialog raised while we are already in the background
  /// queues up and fires at the worst possible moment — when the user comes
  /// back, which is usually the moment the room is reconnecting.
  static bool mayPrompt({
    required bool isConnected,
    required AppLifecycleState lifecycle,
  }) =>
      isConnected && lifecycle == AppLifecycleState.resumed;
}

/// Watches one room connect and reports when it happened under conditions that
/// are known to produce a silent, media-less room.
///
/// Pure state machine on purpose: no kit types, no plugins, no timers — so the
/// rule it encodes is testable without a device.
class RoomConnectWatchdog {
  RoomConnectWatchdog({required this.onSuspect});

  /// Called at most once per connect, with a human-readable reason.
  final void Function(String reason) onSuspect;

  bool _armed = false;
  bool _pausedDuringConnect = false;

  /// True while a connect is being watched.
  bool get isArmed => _armed;

  /// The room started connecting.
  void connectStarted() {
    _armed = true;
    _pausedDuringConnect = false;
  }

  /// Feed every lifecycle change here for as long as the room lives.
  void lifecycleChanged(AppLifecycleState state) {
    if (!_armed) return;
    if (state != AppLifecycleState.resumed) _pausedDuringConnect = true;
  }

  /// The room reported connected. Fires [onSuspect] when the app did not stay
  /// in the foreground for the whole handshake.
  void connected() {
    if (!_armed) return;
    _armed = false;
    if (!_pausedDuringConnect) return;
    onSuspect(
      'the app left the foreground while the room was connecting — the audio '
      'session may never have opened',
    );
  }

  /// Entry was abandoned (screen closed, room switched) — stop watching.
  void cancel() {
    _armed = false;
    _pausedDuringConnect = false;
  }
}
