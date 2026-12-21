/// The set of participants the server has banned from writing, read from ROOM metadata.
///
/// The backend writes `{"_chat_bans": {"<identity>": "<ISO-8601 end>" | null}}` into the
/// room's metadata and clears an entry on lift. Room metadata is written by the engine only (the
/// server key never leaves it; a participant token can update its OWN participant metadata, not
/// the room's), so a banned user cannot clear his own entry — which is why the ban is NOT kept in
/// participant metadata: every joiner may rewrite that for himself.
///
/// The SFU cannot filter a data-channel chat message and `canPublishData` also carries other app messages and
/// reactions, so the ban is enforced where the message lands: every receiver drops chat whose
/// SENDER (the transport's authenticated identity, never a field the client writes) is listed.
///
/// An entry with an end in the past is over even if the server has not removed it yet; an
/// entry with no end holds until lifted. An end date that cannot be read is a ban without an end (it
/// fails closed); a list that cannot be read at all leaves the list as it was.
class UTDChatBanList {
  Map<String, DateTime?> _entries = const {};

  /// Replace the list from the room metadata value of `_chat_bans`. Returns true when it changed.
  ///
  /// * `null` (the key is gone) clears the list: that is how the server lifts the last ban.
  /// * A map replaces it. Within it nothing fails open: an end date that cannot be read (garbage, a
  ///   number) is a ban with no end, held until the server removes the entry, never a pardon.
  /// * Anything that is not a map is unreadable, and unreadable is not "nobody is banned": the list
  ///   already held stays as it was.
  bool apply(Object? raw) {
    if (raw != null && raw is! Map) return false;

    final next = <String, DateTime?>{};
    if (raw is Map) {
      raw.forEach((key, value) {
        final id = key.toString();
        if (id.isEmpty) return;
        next[id] = value is String ? DateTime.tryParse(value) : null;
      });
    }

    final changed = !_sameEntries(_entries, next);
    _entries = next;
    return changed;
  }
  bool isBanned(String? identity, {DateTime? now}) {
    if (identity == null || !_entries.containsKey(identity)) return false;
    final end = _entries[identity];
    return end == null || end.isAfter(now ?? DateTime.now());
  }

  static bool _sameEntries(Map<String, DateTime?> a, Map<String, DateTime?> b) {
    if (a.length != b.length) return false;
    for (final e in a.entries) {
      if (!b.containsKey(e.key) || b[e.key] != e.value) return false;
    }
    return true;
  }
}

/// Whether chat from a sender is shown: the comment-lock rule (locked rooms show host/admin
/// only) AND the writing ban. The ban always wins, even for a host: a banned host is silent too.
bool mayReceiveChat({
  required bool commentsLocked,
  required bool senderPrivileged,
  required bool senderBanned,
}) =>
    (!commentsLocked || senderPrivileged) && !senderBanned;
