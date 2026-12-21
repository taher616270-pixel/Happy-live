import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:utd_media_client/utd_media_client.dart';

import '../core/log.dart';
import '../core/participant_registry.dart';
import '../core/room_manager.dart';
import 'media_controller.dart';
import 'seat_controller.dart';

/// Mic-state tracking for the room: which seat icons show "muted", the 3 s
/// recovery tick, and the admin-mute reconcile after a reconnect.
///
/// Moved out of `UTDRoomController` unchanged in behaviour. It reaches the
/// controller only through the closures it is given, so it can be read and
/// tested on its own.
class UTDMicTracker {
  UTDMicTracker({
    required UTDRoomManager roomManager,
    required UTDParticipantRegistry registry,
    required UTDSeatController Function() seats,
    required UTDMediaController Function() media,
    required this.muted,
    required bool Function() isDisposed,
    required bool Function() isConnected,
    required bool Function() isBackgrounded,
  })  : _roomManager = roomManager,
        _registry = registry,
        _seats = seats,
        _media = media,
        _isDisposed = isDisposed,
        _isConnected = isConnected,
        _isBackgrounded = isBackgrounded;

  final UTDRoomManager _roomManager;
  final UTDParticipantRegistry _registry;
  final UTDSeatController Function() _seats;
  final UTDMediaController Function() _media;
  final bool Function() _isDisposed;
  final bool Function() _isConnected;
  final bool Function() _isBackgrounded;

  /// Identities whose mic is off, among the ones rendered. Owned by the controller (public API).
  final ValueNotifier<Set<String>> muted;

  Timer? _timer;
  VoidCallback? _seatsListener;
  UTDConnectionState? _prevConnForAdminMute;

  /// Recovery interval for mic state. Everything is event-driven now
  /// ([TrackMutedEvent]/[TrackUnmutedEvent] land within milliseconds); this only
  /// exists so a dropped event cannot leave a mute icon wrong forever.
  ///
  /// Was a 300ms sweep of EVERY participant: in a 300-person room that read the
  /// mic state ~1,000 times a second to render at most a couple of dozen seat
  /// icons. It also ran while disconnected and while the app was backgrounded.
  static const Duration recoveryInterval = Duration(seconds: 3);

  /// Identities whose mute icon is actually rendered: the local user plus the
  /// seat occupants. The audience has no mute icon, so its mic state is not
  /// tracked — the single biggest saving in a crowded room.
  Set<String> watchedIdentities() {
    final watched = <String>{};
    final local = _roomManager.localParticipant?.identity;
    if (local != null) watched.add(local.toString());
    for (final seat in _seats().seats.value) {
      final occupant = seat.occupantUserId;
      if (occupant != null) watched.add(occupant);
    }
    return watched;
  }

  /// Recomputes the rendered mute set from the index. O(seats), not O(room).
  void refresh() {
    if (_isDisposed()) return;
    final next = _registry.mutedAmong(watchedIdentities());
    if (!setEquals(muted.value, next)) {
      muted.value = next;
    }
  }

  /// Event-driven mic tracking: one entry updated, one scoped recompute.
  void onTrackMuteChanged(String identity, bool micOn) {
    if (_isDisposed()) return;
    if (!_registry.setMicEnabled(identity, micOn)) return; // no-op event
    refresh();
  }

  /// The rendered mute set is scoped to the CURRENT seat occupants, so a seat
  /// change alters which identities it covers — and taking a seat fires no mic
  /// event of its own. Re-registered per connect, torn down with [stop].
  void listenToSeats() {
    if (_seatsListener != null) return;
    _seatsListener = refresh;
    _seats().seats.addListener(_seatsListener!);
  }

  void start() {
    _timer?.cancel();
    _timer = Timer.periodic(recoveryInterval, (_) {
      if (!shouldRunMicRecovery(
        disposed: _isDisposed(),
        connected: _isConnected(),
        backgrounded: _isBackgrounded(),
      )) {
        return;
      }

      try {
        final local = _roomManager.localParticipant;

        // Re-read ONLY the identities whose icon is on screen.
        for (final identity in watchedIdentities()) {
          final p = identity == local?.identity.toString() ? local : _remoteByIdentity(identity);
          if (p == null) continue;
          _registry.setMicEnabled(identity, p.isMicrophoneEnabled());
        }
        refresh();

        // Backstop: keep the controls-bar mic icon in sync with the local mic's real state in case a
        // TrackMuted/Unmuted event was missed (e.g. a host mute that landed during reconnect).
        if (local != null) syncLocalMicBackstop(local.isMicrophoneEnabled());
      } catch (e) {
        // A participant disposed by the RTC engine mid-tick is harmless: the
        // next tick reads the room as it then is.
        utdLog(() => '[UTDRoomController] mic recovery tick skipped: $e');
      }
    });
  }

  /// Stops the tick.
  void stop() {
    _timer?.cancel();
    _timer = null;
  }

  /// Detaches the seat listener; called on dispose.
  void detachSeats() {
    final l = _seatsListener;
    if (l == null) return;
    _seats().seats.removeListener(l);
    _seatsListener = null;
  }

  /// The recovery tick's backstop for the controls-bar mic icon.
  ///
  /// It does NOT touch [UTDMediaController.mutedByAdmin]. The tick used to clear it whenever the local mic read as live
  /// ("a live track proves you are not admin-muted"), and that wiped a real admin mute about 8 seconds after it was set,
  /// so an app showing "muted by the host" saw it blink away. The flag now holds until the engine really unmutes the
  /// user: the host's `_force_mute: false` message, the local track's unmute event, or, after a reconnect, the mic
  /// reading live ([reconcileAdminMuteAfterReconnect]). Leaving the seat and switching room clear it as before.
  void syncLocalMicBackstop(bool localMicOn) {
    final media = _media();
    if (media.isMicEnabled.value != localMicOn) {
      media.isMicEnabled.value = localMicOn;
    }
  }

  /// A `_force_mute: false` that was dropped while disconnected would leave the flag set for good, and the user unable to
  /// unmute. After a RECONNECT (once, not on every tick) a live local mic is evidence the admin mute is over.
  void reconcileAdminMuteAfterReconnect() {
    final state = _roomManager.connectionState.value;
    final back = _prevConnForAdminMute == UTDConnectionState.reconnecting && state == UTDConnectionState.connected;
    _prevConnForAdminMute = state;
    if (!back || _isDisposed()) return;
    final local = _roomManager.localParticipant;
    if (local != null && local.isMicrophoneEnabled()) _media().applyAdminUnmute();
  }

  /// Looks up a remote participant by identity. Falls back to a scan only
  /// because the SDK exposes no index; called at most once per watched seat,
  /// on the 3s recovery tick — never per frame and never for the audience.
  Participant? _remoteByIdentity(String identity) {
    for (final p in _roomManager.remoteParticipants) {
      if (p.identity.toString() == identity) return p;
    }
    return null;
  }
}
