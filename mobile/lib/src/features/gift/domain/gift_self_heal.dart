import 'dart:async';

/// The sender's safety net for a gift they have already paid for.
///
/// The place's gift animation is server-driven: the backend takes the coins,
/// commits, and publishes one `showGifts` frame that every client in the place
/// renders — the sender included. That is the whole point, because it is the
/// only ordering in which nobody can see a gift that was never charged.
///
/// It also creates a failure the old client-side broadcast did not have. The
/// frame is published from a queue worker over an HTTP call to the realtime
/// engine, and that call can fail: the engine can drop it, the circuit breaker
/// can be open, the worker can die. When that happens the coins are gone and
/// NOTHING appears — for the sender least of all, who is the one person who
/// knows they just paid. That is worse than the problem the server-driven path
/// was built to fix.
///
/// So the sender arms this the moment the backend confirms the charge:
///
///  * [arm] starts a timer against the frame id the backend just returned.
///  * If the frame arrives first, [claim] returns true, cancels the timer, and
///    the frame renders normally. Nothing else happens.
///  * If the timer expires first, the fallback draws the gift from what the
///    sender already knows, and the id is marked as spent — so a frame that
///    turns up late is still credited (PK, charisma, balance) but does NOT
///    animate a second time.
///
/// The window is deliberately several times the measured path (a frame lands
/// in well under 150 ms end to end). A fallback that fires early costs nothing
/// — the late frame is de-duplicated — while one that fires late leaves the
/// sender staring at a screen they paid for.
class GiftSelfHeal {
  GiftSelfHeal({this.window = const Duration(milliseconds: 700), DateTime Function()? now}) : _now = now ?? DateTime.now;

  final DateTime Function() _now;

  /// The one watchdog of the app. A test may put its own (with a clock it moves) here.
  static GiftSelfHeal instance = GiftSelfHeal();

  /// How long the sender waits for its own gift before drawing it itself.
  final Duration window;

  /// Frame ids waiting for their server frame, and the render to fall back to.
  final Map<String, Timer> _waiting = {};

  /// Frame ids that have already been drawn — either by a fallback that fired,
  /// or by the frame itself. Bounded by [_spentFor]: an id can only ever be
  /// claimed once, and an entry older than that can never match again.
  final Map<String, DateTime> _spent = {};

  /// How long a drawn frame id stays known. Long enough to cover a frame that
  /// arrives well after the fallback gave up on it; short enough that a busy
  /// place never accumulates more than a few dozen entries.
  static const Duration _spentFor = Duration(seconds: 30);

  /// Wait for the server frame [frameId]; draw [fallback] if it never comes.
  void arm(String frameId, void Function() fallback) {
    _prune();
    if (_spent.containsKey(frameId)) return;
    _waiting[frameId]?.cancel();
    _waiting[frameId] = Timer(window, () {
      _waiting.remove(frameId);
      // Marked BEFORE drawing: if the frame lands while the fallback is still
      // running, it must lose the race, not tie it.
      _spent[frameId] = _now();
      fallback();
    });
  }

  /// Whether the caller should ANIMATE the frame [frameId].
  ///
  /// False means the gift has already been drawn once — the sender's fallback
  /// beat the frame here, or the engine delivered the same frame twice. The
  /// caller must still apply everything else the frame carries (balance, PK,
  /// charisma): those were never credited by the fallback, and crediting them
  /// is not what animates.
  ///
  /// [clientNonce] is the `Idempotency-Key` the frame says it was made for (`client_nonce`). When the sender already drew that send itself
  /// the moment it tapped ([markDrawnLocally]) the frame is not drawn a second time.
  bool claim(String frameId, {String? clientNonce}) {
    _prune();
    _waiting.remove(frameId)?.cancel();
    if (_spent.containsKey(frameId)) return false;
    _spent[frameId] = _now();
    if (clientNonce != null && clientNonce.isNotEmpty && _spent.containsKey(clientNonce)) return false;
    return true;
  }

  /// The sender drew the gift of the send [nonce] itself, at the tap: its own frame (the one carrying this `client_nonce`) must not
  /// animate again, and a watchdog for it is pointless.
  void markDrawnLocally(String nonce) {
    _prune();
    _spent[nonce] = _now();
  }

  /// Whether the send [nonce] was drawn by the sender at the tap.
  bool drawnLocally(String nonce) {
    _prune();
    return _spent.containsKey(nonce);
  }

  /// Place teardown. A pending fallback must not fire into a place the sender
  /// has already left.
  void reset() {
    for (final timer in _waiting.values) {
      timer.cancel();
    }
    _waiting.clear();
    _spent.clear();
  }

  void _prune() {
    final now = _now();
    _spent.removeWhere((_, at) => now.difference(at) >= _spentFor);
  }
}
