part of '../utd_room_controller.dart';

/// App-lifecycle handling of [UTDRoomController]: auto-leave on app kill, background video gating.
mixin _UTDLifecycle on _UTDSurface {
  _UTDAppLifecycleWatcher? _lifecycleWatcher;

  void _registerLifecycleWatcher() {
    if (_lifecycleWatcher != null) return;
    final watcher = _UTDAppLifecycleWatcher(_onAppLifecycleState);
    _lifecycleWatcher = watcher;
    WidgetsBinding.instance.addObserver(watcher);
  }

  void _unregisterLifecycleWatcher() {
    final watcher = _lifecycleWatcher;
    if (watcher == null) return;
    _lifecycleWatcher = null;
    WidgetsBinding.instance.removeObserver(watcher);
  }

  /// Single lifecycle dispatch:
  /// - `detached` (process kill) → best-effort leave-seat + disconnect.
  ///   Best-effort: `detached` is delivered mainly on Android task-removal and
  ///   is not guaranteed before an iOS swipe-kill, so the server seat
  ///   reconciler is the real backstop.
  /// - `paused` → disable remote VIDEO publications, if any exist (an audio
  ///   room normally has none — this is a no-op then; it only matters when a
  ///   host app runs stage/guest video through this kit). Skipped while in OS
  ///   Picture-in-Picture (entering PiP passes through inactive/paused and the
  ///   PiP window must keep its video). Audio is never touched — playing in
  ///   the background is the intended behavior.
  /// - `resumed` → re-enable them.
  void _onAppLifecycleState(AppLifecycleState state) {
    if (_disposed) return;
    switch (state) {
      case AppLifecycleState.detached:
        if (!leaveSeatOnAppKill) return;
        _leaveSeatBestEffort();
        unawaited(_roomManager.disconnect());
      case AppLifecycleState.paused:
        _appBackgrounded = true;
        if (!pip.isInPip.value) _setRemoteVideoPaused(true);
      case AppLifecycleState.resumed:
        _appBackgrounded = false;
        // Come back with fresh state rather than waiting up to one interval.
        _mic.refresh();
        _setRemoteVideoPaused(false);
      default:
        break;
    }
  }

  /// True while the app is in the background. Recovery work is suspended there:
  /// nothing is rendered, so re-reading mic state only costs battery.
  bool _appBackgrounded = false;

  void _setRemoteVideoPaused(bool paused) {
    if (_videoPausedForBackground == paused) return;
    _videoPausedForBackground = paused;
    for (final participant in _roomManager.remoteParticipants) {
      for (final pub in participant.videoTrackPublications) {
        try {
          unawaited(paused ? pub.disable() : pub.enable());
        } catch (_) {
          // Best-effort: a publication torn down mid-iteration must not abort
          // the rest.
        }
      }
    }
  }
}
