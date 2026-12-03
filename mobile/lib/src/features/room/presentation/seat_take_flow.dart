import 'package:flutter/foundation.dart';
import 'package:general/src/features/room/presentation/seat_connection_gate.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart'
    show UTDConnectionState;

/// How a seat tap ended. The caller turns each into UI; nothing here touches
/// widgets, so the whole decision is testable with a fake [SeatTakePort].
enum SeatTakeOutcome {
  /// The seat is ours (taken or moved to).
  seated,

  /// Request-mode room: the speaker request went out.
  requestSent,

  /// Request-mode room: the speaker request failed.
  requestFailed,

  /// The engine refused (seat taken / locked / not allowed). Never retried.
  refused,

  /// The connection did not come up within the wait. No attempt was made.
  notConnected,

  /// Another tap on this room is already being served.
  ignored,

  /// The user left the room (or the sheet closed) while we waited.
  abandoned,

  /// The user refused the microphone, so the kit did not take the seat (it says so itself, once, through `onError`). No speaker request, no second
  /// message.
  micDenied,
}

/// What the seat tap needs from the room session.
abstract class SeatTakePort {
  /// Identity of the room session: one tap at a time per session.
  Object get session;

  bool get isConnected;
  ValueListenable<UTDConnectionState> get connectionState;
  Future<bool> rejoin();

  int seatIndexOf(String userId);
  Future<bool> moveSeat(String userId, int index);
  Future<bool> takeSeat(int index, String userId);

  bool get isRequestMode;
  Future<bool> requestToSpeak();

  /// The kit's last seat error says the microphone was refused (`mic_permission_denied`).
  bool get micDenied;

  /// True once the user left this room or the tapping context is gone.
  bool get isAbandoned;

  /// Called when the tap has to wait for the connection (show "Connecting...").
  void showConnecting();
}

final Set<Object> _busySessions = <Object>{};

/// The seat tap.
///
/// The kit refuses every seat mutation locally unless its connection is
/// `connected` at that instant, and the seat grid is tappable before that, so
/// an early tap WAITS (bounded by [wait]) for the connection instead of failing.
///
///  * A second tap while one is being served is ignored: two would otherwise
///    both call takeSeat, and the second one's "refused" would land after the
///    first one's success (or send a second speaker request).
///  * No connection within [wait]: [SeatTakeOutcome.notConnected], no attempt.
///  * The user leaving the room during a wait returns at once.
///  * A refusal while connected is final: never retried. Only a connection that
///    dropped between the wait and the call earns one more wait and one retry.
Future<SeatTakeOutcome> runSeatTake(
  SeatTakePort port, {
  required int index,
  required String userId,
  Duration wait = kSeatConnectWait,
}) async {
  if (!_busySessions.add(port.session)) return SeatTakeOutcome.ignored;
  try {
    Future<bool> waitConnected() async {
      port.showConnecting();
      return awaitConnectionForSeat(
        state: port.connectionState,
        rejoin: port.rejoin,
        timeout: wait,
      );
    }

    if (!port.isConnected) {
      final up = await waitConnected();
      if (port.isAbandoned) return SeatTakeOutcome.abandoned;
      if (!up) return SeatTakeOutcome.notConnected;
    }

    final seated = port.seatIndexOf(userId) >= 0;
    Future<bool> attempt() =>
        seated ? port.moveSeat(userId, index) : port.takeSeat(index, userId);

    var ok = await attempt();
    if (port.isAbandoned) return SeatTakeOutcome.abandoned;

    if (!ok && !port.isConnected) {
      final up = await waitConnected();
      if (port.isAbandoned) return SeatTakeOutcome.abandoned;
      if (!up) return SeatTakeOutcome.notConnected;
      ok = await attempt();
      if (port.isAbandoned) return SeatTakeOutcome.abandoned;
    }

    if (ok) return SeatTakeOutcome.seated;
    if (port.micDenied) return SeatTakeOutcome.micDenied;
    if (port.isRequestMode) {
      return await port.requestToSpeak()
          ? SeatTakeOutcome.requestSent
          : SeatTakeOutcome.requestFailed;
    }
    return SeatTakeOutcome.refused;
  } finally {
    _busySessions.remove(port.session);
  }
}
