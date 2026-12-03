import 'dart:async';

import 'package:general/src/components/idempotency_key/idempotency_key.dart';

/// One batch of taps that go to the server as ONE send: [units] gifts (what the sender picked, 1 / 9 / 99 / 999, times every tap), made of
/// [taps] taps, under one [nonce] (the `Idempotency-Key` of the request, and the key the sender's own local animation is known by).
class GiftComboBatch {
  const GiftComboBatch({required this.nonce, required this.units, required this.taps});

  final String nonce;
  final int units;
  final int taps;
}

/// The one combo of the gifts: the circle that counts x2, x3 and the 9 / 99 / 999 of the box are the same thing. Every tap adds what the
/// sender picked to [units] and one to [taps]; the batch leaves as one request when the window ([delay], the panel's `normal_delay_ms`)
/// passes without a new tap, and a new tap inside the window restarts it.
///
/// A delay of ZERO is a real setting and means no combo: each tap leaves on its own, at once. It is never read as a default.
///
/// Nothing is lost and nothing is counted twice: a batch is taken out of the session and the session is emptied in the same step, before
/// [onFlush] runs, so a tap during or after the flush starts a new batch with a new nonce.
class GiftComboSession {
  GiftComboSession({
    required this.delay,
    required this.onStart,
    required this.onFlush,
    String Function()? makeNonce,
  }) : _makeNonce = makeNonce ?? IdempotencyKey.generate;

  /// The window, read at every tap (the panel may change it between two taps).
  final Duration Function() delay;

  /// A batch has just begun (its first tap): the sender draws its own gift now, under [GiftComboBatch.nonce].
  final void Function(GiftComboBatch batch) onStart;

  /// The batch is complete: send it.
  final void Function(GiftComboBatch batch) onFlush;

  final String Function() _makeNonce;

  Timer? _timer;
  String? _nonce;
  int _units = 0;
  int _taps = 0;

  /// Taps in the open batch (what the circle shows); 0 when none is open.
  int get taps => _taps;

  /// Gifts in the open batch.
  int get units => _units;

  bool get isOpen => _taps > 0;

  /// One tap of [picked] gifts. Returns the open batch (after a zero delay it has already left and the session is empty again).
  void tap(int picked) {
    if (picked < 1) return;
    final first = _taps == 0;
    if (first) _nonce = _makeNonce();
    _units += picked;
    _taps += 1;
    if (first) onStart(GiftComboBatch(nonce: _nonce!, units: _units, taps: _taps));

    _timer?.cancel();
    final wait = delay();
    if (wait <= Duration.zero) {
      flush();
      return;
    }
    _timer = Timer(wait, flush);
  }

  /// Sends the open batch now (the window passed, or the sheet is closing).
  void flush() {
    _timer?.cancel();
    _timer = null;
    if (_taps == 0) return;
    final batch = GiftComboBatch(nonce: _nonce!, units: _units, taps: _taps);
    _nonce = null;
    _units = 0;
    _taps = 0;
    onFlush(batch);
  }

  /// The place is going away: whatever was tapped is sent, never dropped.
  void dispose() => flush();
}
