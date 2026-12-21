import 'dart:async';

import 'package:flutter/foundation.dart';

import '../core/log.dart';
import '../models/seat_model.dart';

/// Opens the microphone capture MUTED as soon as the user is on a seat and the server has granted publish (4.0.5), so the echo canceller has
/// learnt by the time the user opens the microphone and the first unmute is clean and instant (the way ZEGO behaves).
///
/// * Nothing is captured for a listener: the preparation starts only when the user occupies a seat AND may publish.
/// * The user stays muted: the track is published disabled and muted. Whether the microphone is then opened is the app's / the user's call,
///   exactly as before (`turnOnMicrophoneWhenJoining`, the mic button, accepting an invitation).
/// * The capture is closed for real when the user leaves the seat, leaves the room, is refused or loses the right to publish (the
///   microphone indicator goes off); the app moving to the background while muted is the media client's guard.
class UTDMutedMicPreparer {
  UTDMutedMicPreparer({
    required ValueListenable<List<SeatState>> seats,
    required ValueListenable<bool> canPublish,
    required String? Function() identity,
    required Future<void> Function() publishMuted,
    required Future<void> Function() release,
  })  : _seats = seats,
        _canPublish = canPublish,
        _identity = identity,
        _publishMuted = publishMuted,
        _release = release {
    _seats.addListener(evaluate);
    _canPublish.addListener(evaluate);
  }

  final ValueListenable<List<SeatState>> _seats;
  final ValueListenable<bool> _canPublish;
  final String? Function() _identity;
  final Future<void> Function() _publishMuted;
  final Future<void> Function() _release;

  bool _prepared = false;
  bool _disposed = false;
  Future<void> _tail = Future<void>.value();

  /// Whether a prepared (open, muted) microphone is held for the current seat.
  bool get prepared => _prepared;

  /// Whether [dispose] ran (the preparer no longer listens).
  @visibleForTesting
  bool get isDisposed => _disposed;

  bool get _seated {
    final me = _identity();
    return me != null && _seats.value.any((s) => s.occupantUserId == me);
  }

  /// Re-reads the seat and the right to publish and opens or closes the capture to match. Calls are serialized.
  void evaluate() {
    if (_disposed) return;
    _tail = _tail.then((_) async {
      if (_disposed) return;
      final want = _seated && _canPublish.value;
      if (want && !_prepared) {
        _prepared = true;
        try {
          await _publishMuted();
        } catch (e) {
          // refused or timed out: nothing is open; the next change of seat or permission tries again
          utdLog(() => '[UTDMutedMicPreparer] the muted microphone could not be opened: $e');
          _prepared = false;
        }
      } else if (!want && _prepared) {
        _prepared = false;
        try {
          await _release();
        } catch (e) {
          // the room is going away: nothing is left to close
          utdLog(() => '[UTDMutedMicPreparer] release failed: $e');
        }
      }
    });
  }

  /// The room was left: close the capture if one is held. The preparer keeps listening (a controller serves one room after another).
  Future<void> closeCapture() async {
    await _tail;
    if (_prepared) {
      _prepared = false;
      try {
        await _release();
      } catch (_) {
        // the room is going away: nothing is left to close
      }
    }
  }

  void dispose() {
    _disposed = true;
    _seats.removeListener(evaluate);
    _canPublish.removeListener(evaluate);
  }
}
