import 'dart:async';
import 'dart:math';

import 'log.dart';
import 'participant_registry.dart';

/// Asks the engine who is host and who is admin (`GET participants/by-role`), and only when a participant's metadata CLAIMS one of the two.
///
/// The role of a participant is never read from his own metadata (he can write it), but the metadata is a good reason to ask: a host or an
/// admin who joined carries the role the engine put in his token. What keeps that from being a way to load the engine:
///  * one question for a burst of claims, and only for the roles that are claimed (a room with a host and no admin asks for the host list);
///  * a claim the engine denied is not asked again until the engine says something about that participant (`_role_change`) or he leaves
///    (see [UTDParticipantRegistry.settleClaims]): a participant who rewrites his metadata every second costs ONE question, not one per second;
///  * at most [budget] questions in [budgetWindow], and at least [claimMinGap] between two, whoever claims (a crowd of fake identities is
///    still bounded per device);
///  * a random delay before every question, so the devices of one room do not ask together;
///  * a question that fails (the engine busy, the network) is asked again after 1, 3, 8, 20 and 45 seconds (a little randomised), and
///    until it is answered the claimant has no role at all (`null`, not `audience`), never a believed one.
class UTDRoleSeeder {
  UTDRoleSeeder({
    required this.registry,
    required this.isDisposed,
    required this.onChanged,
    this.localIdentity,
    Random? random,
    DateTime Function()? now,
  })  : _random = random ?? Random(),
        _now = now ?? DateTime.now {
    registry.onRoleClaim = (identity, role) => _wake();
  }

  final UTDParticipantRegistry registry;
  final bool Function() isDisposed;

  /// The identity of the local user (null before the room is joined). His own claim is asked again when the answer does not confirm it (see below).
  final String? Function()? localIdentity;

  /// A role changed in the registry (the badges and the lists are to be rebuilt).
  final void Function() onChanged;

  /// Asks the engine for the lists of these roles; null when it could not be asked. Set by the controller.
  Future<Map<String, String>?> Function(Set<String> roles)? fetch;

  final Random _random;
  final DateTime Function() _now;

  /// The delay before a question, and the largest random addition to it.
  Duration baseDelay = const Duration(milliseconds: 800);
  Duration jitterMax = const Duration(seconds: 3);

  /// The least time between two questions, and how many a device asks in a window.
  Duration claimMinGap = const Duration(seconds: 20);
  int budget = 6;
  Duration budgetWindow = const Duration(minutes: 10);

  /// The waits after a failed question (the first retry after 1 s, ...); after the last one the device stops until the next claim.
  List<Duration> retryDelays = const [
    Duration(seconds: 1),
    Duration(seconds: 3),
    Duration(seconds: 8),
    Duration(seconds: 20),
    Duration(seconds: 45),
  ];

  /// How many times the local user's own unconfirmed claim is asked again, and after how long: the engine may answer from a cache a few seconds old.
  int localRechecks = 2;
  Duration localRecheckDelay = const Duration(seconds: 4);

  Timer? _timer;
  bool _running = false;
  int _failures = 0;
  int _rechecked = 0;
  DateTime? _lastAskedAt;
  final List<DateTime> _asked = <DateTime>[];

  /// How many questions went to the engine (a failed one and its retries count one each).
  int questions = 0;

  Duration _jitter() => Duration(milliseconds: (_random.nextDouble() * jitterMax.inMilliseconds).round());

  void _wake() {
    if (isDisposed() || _timer != null || _running || fetch == null) return;
    final me = localIdentity?.call();
    // The local user's own claim is outside the budget and the gap: a crowd of fake identities that used the budget up must not leave the real host
    // unknown. It cannot be abused: it is one identity, it is denied after its rechecks, and a denied claim is not asked again.
    if (me != null && registry.hasPendingClaim(me)) {
      _timer = Timer(baseDelay + _jitter(), () => _ask(retry: true));
      return;
    }
    final now = _now();
    _asked.removeWhere((t) => now.difference(t) > budgetWindow);
    if (_asked.length >= budget) return;
    var wait = baseDelay;
    final last = _lastAskedAt;
    if (last != null) {
      final gap = claimMinGap - now.difference(last);
      if (gap > wait) wait = gap;
    }
    _timer = Timer(wait + _jitter(), () => _ask(retry: false));
  }

  Future<void> _ask({required bool retry}) async {
    _timer = null;
    final ask = fetch;
    if (isDisposed() || ask == null) return;
    final roles = registry.pendingClaimRoles;
    if (roles.isEmpty) return;
    _running = true;
    final now = _now();
    _lastAskedAt = now;
    if (!retry) _asked.add(now);
    questions++;
    final sinceEvent = registry.roleEventSeq;
    Map<String, String>? answer;
    try {
      answer = await ask(roles);
    } catch (e) {
      utdLog(() => '[UTDRoleSeeder] the role list could not be read: $e');
    }
    _running = false;
    if (isDisposed()) return;
    if (answer == null) {
      if (_failures < retryDelays.length) {
        final base = retryDelays[_failures++];
        final wait = Duration(milliseconds: (base.inMilliseconds * (0.75 + _random.nextDouble() * 0.5)).round());
        _timer = Timer(wait, () => _ask(retry: true));
      } else {
        _failures = 0;
      }
      return;
    }
    _failures = 0;
    final me = localIdentity?.call();
    final held = registry.settleClaims(answer, roles, keepPending: (me != null && _rechecked < localRechecks) ? me : null, sinceEvent: sinceEvent);
    onChanged();
    if (held) {
      // his own claim was not confirmed: the answer may be older than his join: once more in a few seconds (not counted in the budget)
      _rechecked++;
      final wait = Duration(milliseconds: (localRecheckDelay.inMilliseconds * (0.75 + _random.nextDouble() * 0.5)).round());
      _timer = Timer(wait, () => _ask(retry: true));
      return;
    }
    _rechecked = 0;
    if (registry.pendingClaimRoles.isNotEmpty) _wake();
  }

  /// Stops asking (the room is left or the controller is disposed).
  void stop() {
    _timer?.cancel();
    _timer = null;
    _failures = 0;
    _rechecked = 0;
  }
}
