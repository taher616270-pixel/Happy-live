import 'dart:async';

/// Waits for the profile to carry the user's own agency, then calls
/// [onArrived] once. The agency screen opens before the profile always has it
/// (loaded before the agency was granted); it asks nobody about another agency
/// meanwhile (#1248). It holds a subscription on a long-lived stream, so
/// [dispose] must run when the screen closes.
class OwnAgencyWatcher {
  OwnAgencyWatcher({
    required this.stream,
    required this.ownAgencyId,
    required this.onArrived,
    required this.isAlive,
  });

  final Stream<dynamic> stream;
  final String? Function() ownAgencyId;
  final void Function() onArrived;
  final bool Function() isAlive;

  StreamSubscription<dynamic>? _sub;

  bool get isWaiting => _sub != null;

  /// Does nothing when the agency is already there.
  void start() {
    if (ownAgencyId() != null || _sub != null) return;
    _sub = stream.listen((_) {
      if (ownAgencyId() == null || !isAlive()) return;
      _stop();
      onArrived();
    });
  }

  void dispose() => _stop();

  void _stop() {
    _sub?.cancel();
    _sub = null;
  }
}
