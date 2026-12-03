/// Collapses duplicate gift frames arriving on a delivery channel.
///
/// The kit's data channel has no playback queue of its own, so it can hand the
/// same gift frame to us several times within a few dozen milliseconds
/// (observed 3× in 76 ms). Every copy animated, so one gift replayed two or
/// three times on every receiver's screen.
///
/// This is a patch over that missing queue, not a design choice: UTD Stream has
/// been asked to provide the queue on their side, and this stays until they do.
/// It lives in the gift core rather than in the place's message path so that any
/// transport delivering frames — the place, the place, whatever a
/// future place uses — gets the same protection without copying it.
class GiftFrameDedup {
  GiftFrameDedup({this.window = const Duration(milliseconds: 400), DateTime Function() clock = DateTime.now}) : _clock = clock;

  final DateTime Function() _clock;

  /// How long a frame's signature stays "already seen".
  final Duration window;

  final Map<String, DateTime> _seen = {};

  /// When the map was last cleaned: expired entries go once per third of the window, not on every frame (a sweep of the whole map per frame is
  /// O(n), and a busy place delivers dozens of frames a second). The map holds at most what arrives in a window and a third.
  DateTime? _swept;

  /// Whether [signature] was already delivered inside [window]. Callers drop
  /// the frame when this is true.
  ///
  /// The signature must describe the gift itself (sender, recipients, counts),
  /// so two genuinely different gifts still both animate while exact replays
  /// collapse into one.
  bool isDuplicate(String signature) {
    final now = _clock();
    final lastSeen = _seen[signature];
    if (lastSeen != null && now.difference(lastSeen) < window) return true;

    _seen[signature] = now;
    final swept = _swept;
    if (swept == null) {
      _swept = now;
    } else if (now.difference(swept) >= window ~/ 3) {
      _seen.removeWhere((_, seenAt) => now.difference(seenAt) >= window);
      _swept = now;
    }
    return false;
  }

  /// How many signatures are remembered (a test reads it to see the map stays bounded).
  int get remembered => _seen.length;

  void clear() => _seen.clear();
}
