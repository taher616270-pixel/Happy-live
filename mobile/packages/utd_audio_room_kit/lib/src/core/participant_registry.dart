import 'dart:convert';

import '../models/participant_model.dart';

/// The facts this kit needs from an RTC participant. A plain value type so the
/// room logic — and its tests — never touch the RTC SDK.
class UTDParticipantFacts {
  const UTDParticipantFacts({
    required this.identity,
    this.name = '',
    this.metadata,
    this.attributes = const <String, String>{},
    this.isMicEnabled = false,
    this.isSpeaking = false,
  });

  final String identity;
  final String name;
  final String? metadata;
  final Map<String, String> attributes;
  final bool isMicEnabled;
  final bool isSpeaking;
}

/// The room's participant index — the single place that answers "who is here",
/// "what is their role", "who is muted" and "give me this identity".
///
/// **Maintained incrementally.** The kit used to answer all four by rebuilding
/// everything from the live RTC list on every participant event: one join
/// re-`jsonDecode`d every participant's metadata, rebuilt every participant
/// object and re-copied every attribute map. Filling a room to 300 therefore
/// cost 1+2+…+300 ≈ 45,000 decodes — quadratic in room size, and paid in bursts
/// exactly while the room was filling. Here a join touches ONE entry, a leave
/// removes ONE, an attribute change rewrites ONE. Room size stops mattering.
///
/// Reads are cached and invalidated on write, so a burst of joins costs one
/// list build at the next read instead of one per join.
class UTDParticipantRegistry {
  final Map<String, UTDParticipantFacts> _byIdentity =
      <String, UTDParticipantFacts>{};

  /// The roles, from the engine only: `_role_change` data messages (server-sent) and the by-role list. Participant metadata is
  /// NOT a source (see [onRoleClaim]).
  final Map<String, String> _roleOverlay = <String, String>{};

  List<UTDParticipant>? _participantsCache;
  Map<String, String>? _rolesCache;

  /// Counts the work that used to scale with room size. Tests assert these do
  /// NOT grow with the number of participants — the guarantee this class exists
  /// to provide, and the one a future change could silently take away.
  int metadataDecodes = 0;
  int participantsBuilt = 0;

  /// Invalidated separately on purpose. [roles] feeds a ValueNotifier that the
  /// seat grid listens to: handing it a fresh map on every join would rebuild
  /// the whole grid because someone walked in, even though no role changed.
  /// Keeping the roles instance stable lets the notifier's equality check
  /// suppress that rebuild entirely.
  void _invalidateParticipants() => _participantsCache = null;

  void _invalidateRoles() => _rolesCache = null;

  void _invalidate() {
    _invalidateParticipants();
    _invalidateRoles();
  }

  /// Adds or updates one participant. Decodes metadata only when it actually
  /// changed — an attribute-only update (avatar, rank, frame) costs no decode.
  void upsert(UTDParticipantFacts facts) {
    final previous = _byIdentity[facts.identity];
    _byIdentity[facts.identity] = facts;

    if (previous == null || previous.metadata != facts.metadata) _decodeRole(facts);
    _invalidateParticipants();
  }

  void remove(String identity) {
    if (_byIdentity.remove(identity) == null) return;
    // The overlay is dropped too: a stale role must not outlive its owner.
    _claims.remove(identity);
    _denied.remove(identity);
    _lastRoleEvent.remove(identity);
    if (_roleOverlay.remove(identity) != null) _invalidateRoles();
    _invalidateParticipants();
  }

  /// Applies a `_role_change` overlay for one identity.
  void applyRoleOverlay(String identity, String role) {
    // the engine said something about him: what he claimed and what was denied him are settled
    _claims.remove(identity);
    _denied.remove(identity);
    _lastRoleEvent[identity] = ++roleEventSeq;
    if (_roleOverlay[identity] == role) return;
    _roleOverlay[identity] = role;
    _invalidateRoles();
  }

  void clear() {
    _byIdentity.clear();
    _roleOverlay.clear();
    _claims.clear();
    _denied.clear();
    _lastRoleEvent.clear();
    _invalidate();
  }

  /// The roles the kit asks the engine about: the two that carry privileges (host and admin). The others come from `_role_change`.
  static const listedRoles = <String>['host', 'admin'];

  /// Called when a participant's metadata CLAIMS a listed role the index does not hold and the engine has not already denied. The claim
  /// is only a reason to ask the engine (`GET participants/by-role`): it is never believed, because every participant can write his own
  /// metadata.
  void Function(String identity, String role)? onRoleClaim;

  /// Counts the things the engine said about a participant (`_role_change`, see [applyRoleOverlay]), and when it last did for each. A question to the
  /// engine remembers the count when it is sent: an answer that was made before a later `_role_change` must not undo what that message said (the
  /// engine answers from a cache up to a few seconds old).
  int roleEventSeq = 0;
  final Map<String, int> _lastRoleEvent = <String, int>{};

  /// Claims waiting for the engine's answer: identity to the role he claims.
  final Map<String, String> _claims = <String, String>{};

  /// Claims the engine denied: identity to the roles it did not give him. A denied claim is not asked again, whatever he writes in his
  /// metadata, until the engine says something about him (`_role_change`) or he leaves.
  final Map<String, Set<String>> _denied = <String, Set<String>>{};

  /// The roles of the claims waiting for an answer (what the next question asks for).
  Set<String> get pendingClaimRoles => _claims.values.toSet();

  /// Whether this participant claims a role the engine has not answered yet: his role is not known, which is not the same as `audience`.
  bool hasPendingClaim(String identity) => _claims.containsKey(identity);

  /// Metadata is read only for that claim. The role itself comes from the engine (the by-role list, `_role_change`), never from
  /// the participant's own metadata: he can set it to anything.
  void _decodeRole(UTDParticipantFacts f) {
    final raw = f.metadata;
    if (raw == null || raw.isEmpty) {
      _claims.remove(f.identity);
      return;
    }
    metadataDecodes++;
    String? role;
    try {
      final meta = jsonDecode(raw) as Map<String, dynamic>;
      final r = meta['role'];
      if (r is String) role = r;
    } catch (_) {
      // not JSON: no claim
    }
    if (role == null || !listedRoles.contains(role) || _roleOverlay[f.identity] == role || (_denied[f.identity]?.contains(role) ?? false)) {
      _claims.remove(f.identity);
      return;
    }
    if (_claims[f.identity] == role) return; // already waiting for the answer
    _claims[f.identity] = role;
    onRoleClaim?.call(f.identity, role);
  }

  /// The engine's answer for the roles in [asked]: [listed] (identity to role) is the whole truth for those roles. An identity that held
  /// one of them in the overlay and is not in the answer lost it; a claim the answer does not confirm is denied. Roles that were not
  /// asked about, and other roles the overlay holds (from `_role_change`), are left alone.
  ///
  /// The claim of [keepPending] (the local user) is not denied when the answer does not confirm it: the engine may answer from a cache a few
  /// seconds old, from before he joined. It stays pending (his role unknown) and the method answers true, so the caller asks again.
  ///
  /// [sinceEvent] is [roleEventSeq] at the moment the question was sent: for a participant the engine has said something about since (a
  /// `_role_change` that arrived while the question was on its way), the answer is older than that message and is not used for him at all.
  bool settleClaims(Map<String, String> listed, Set<String> asked, {String? keepPending, int? sinceEvent}) {
    bool older(String identity) => sinceEvent != null && (_lastRoleEvent[identity] ?? 0) > sinceEvent;
    var changed = false;
    var held = false;
    for (final e in _roleOverlay.entries.toList()) {
      if (older(e.key)) continue;
      if (asked.contains(e.value) && listed[e.key] != e.value) {
        _roleOverlay.remove(e.key);
        changed = true;
      }
    }
    listed.forEach((identity, role) {
      if (older(identity)) return;
      if (asked.contains(role) && _roleOverlay[identity] != role) {
        _roleOverlay[identity] = role;
        changed = true;
      }
    });
    for (final e in _claims.entries.toList()) {
      if (!asked.contains(e.value)) continue;
      if (older(e.key)) continue;
      if (listed[e.key] == e.value) {
        _claims.remove(e.key);
      } else if (e.key == keepPending) {
        held = true;
      } else {
        _claims.remove(e.key);
        (_denied[e.key] ??= <String>{}).add(e.value);
      }
    }
    if (changed) _invalidateRoles();
    return held;
  }

  /// O(1) lookup — replaces the linear scan the seat grid used to run over the
  /// whole remote list once per occupied seat (22 seats × 300 remotes).
  UTDParticipantFacts? byIdentity(String identity) => _byIdentity[identity];

  int get length => _byIdentity.length;

  /// The render-ready participant list. Built once per change, not per read.
  List<UTDParticipant> get participants {
    final cached = _participantsCache;
    if (cached != null) return cached;

    final out = <UTDParticipant>[];
    for (final f in _byIdentity.values) {
      participantsBuilt++;
      out.add(UTDParticipant(
        id: f.identity,
        name: f.name,
        isMicEnabled: f.isMicEnabled && !_micMutedByMessage.contains(f.identity),
        isSpeaking: f.isSpeaking,
        attributes: f.attributes,
      ));
    }
    return _participantsCache = List<UTDParticipant>.unmodifiable(out);
  }

  /// identity → role, from the engine only (see [applyRoleOverlay] and [settleClaims]).
  Map<String, String> get roles {
    final cached = _rolesCache;
    if (cached != null) return cached;

    final merged = <String, String>{};
    // Only identities still in the room; a departed user's role is already
    // dropped by [remove], this guards a race on the seed path.
    _roleOverlay.forEach((identity, role) {
      if (_byIdentity.containsKey(identity)) merged[identity] = role;
    });
    return _rolesCache = Map<String, String>.unmodifiable(merged);
  }

  /// The muted identities **among the ones asked for** — normally just the
  /// seated few. The old poll built this over every participant in the room,
  /// three times a second, although only seat tiles ever render a mute icon.
  Set<String> mutedAmong(Iterable<String> identities) {
    final muted = <String>{};
    for (final id in identities) {
      final f = _byIdentity[id];
      if (f != null && (!f.isMicEnabled || _micMutedByMessage.contains(id))) muted.add(id);
    }
    return muted;
  }

  /// Updates just the mic flag for one identity — the event-driven replacement
  /// for re-reading every participant's mic state on a timer.
  ///
  /// Returns true when the value actually changed, so callers can skip
  /// notifying listeners on a no-op event.
  // Identities whose owner said (message `utd.mic_state`) that the microphone is muted while the track is open for the server (a song is
  // being sent through it). They are shown as muted; the track flag stays what the server says. Never applied to the local participant:
  // the local state is the native flag, not a message.
  Set<String> _micMutedByMessage = const <String>{};

  /// Replaces the set of identities shown muted by their own message. Returns true when the list a screen draws changed.
  bool setMicMutedByMessage(Set<String> identities) {
    if (identities.length == _micMutedByMessage.length && identities.containsAll(_micMutedByMessage)) return false;
    _micMutedByMessage = Set<String>.unmodifiable(identities);
    _invalidateParticipants();
    return true;
  }

  bool isMicMutedByMessage(String identity) => _micMutedByMessage.contains(identity);

  bool setMicEnabled(String identity, bool enabled) {
    final f = _byIdentity[identity];
    if (f == null || f.isMicEnabled == enabled) return false;
    _byIdentity[identity] = UTDParticipantFacts(
      identity: f.identity,
      name: f.name,
      metadata: f.metadata,
      attributes: f.attributes,
      isMicEnabled: enabled,
      isSpeaking: f.isSpeaking,
    );
    _invalidateParticipants();
    return true;
  }

  /// Test hook: zero the work counters between phases of a benchmark.
  void resetCounters() {
    metadataDecodes = 0;
    participantsBuilt = 0;
  }
}

/// Should the mic-state recovery tick do any work right now?
///
/// A named predicate rather than an inline condition, because it encodes a rule
/// that is easy to lose in a refactor and expensive to lose in the field: the
/// old sweep ran regardless of state, re-reading the room three times a second
/// while the socket was down and while the app was in the background with
/// nothing on screen. Both are pure battery burn — nothing can change while
/// disconnected, and nothing is rendered while backgrounded.
bool shouldRunMicRecovery({
  required bool disposed,
  required bool connected,
  required bool backgrounded,
}) =>
    !disposed && connected && !backgrounded;
