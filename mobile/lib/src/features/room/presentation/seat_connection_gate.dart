import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart'
    show UTDConnectionState;

/// How long a seat tap waits for the room's media connection before giving up.
///
/// A join on a long, lossy path (a phone in Pakistan dialing a media node) is
/// a token round trip to our backend plus DNS, TLS and ICE to the node: several
/// seconds, during which the seat grid is already on screen and tappable.
const Duration kSeatConnectWait = Duration(seconds: 12);

/// The kit refuses every seat mutation locally unless its connection is
/// `connected` at the instant of the call (`UTDSeatController.takeSeat` returns
/// false with no request sent). The grid renders from token receipt, BEFORE the
/// connection resolves, so a tap in that window used to end in "Could not take
/// the seat" for a user whose connection was simply a second or two away.
///
/// This turns that window into a wait instead of a refusal:
///  * `connected`                  -> true now, nothing waited for;
///  * `connecting`/`reconnecting`  -> wait (bounded) for `connected`;
///  * `disconnected`/`error`       -> ask the kit to re-establish ([rejoin] is
///    the kit's own, de-duplicated against its automatic recovery, so it never
///    opens a second session on the same identity), then wait the same way.
///
/// Returns false only when the connection did not come up within [timeout].
Future<bool> awaitConnectionForSeat({
  required ValueListenable<UTDConnectionState> state,
  required Future<bool> Function() rejoin,
  Duration timeout = kSeatConnectWait,
}) {
  if (state.value == UTDConnectionState.connected) return Future.value(true);

  final done = Completer<bool>();
  Timer? timer;
  late VoidCallback listener;

  void finish(bool connected) {
    if (done.isCompleted) return;
    timer?.cancel();
    state.removeListener(listener);
    done.complete(connected);
  }

  listener = () {
    if (state.value == UTDConnectionState.connected) finish(true);
  };
  state.addListener(listener);
  timer = Timer(timeout, () => finish(false));

  if (state.value == UTDConnectionState.disconnected ||
      state.value == UTDConnectionState.error) {
    unawaited(rejoin().then((_) {}, onError: (Object _) {}));
  }

  return done.future;
}
