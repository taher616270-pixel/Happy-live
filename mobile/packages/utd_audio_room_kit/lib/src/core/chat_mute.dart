/// The members a host or an admin muted in the chat of this room: they stay in the room and cannot write.
///
/// The engine holds it by identity and tells the room three ways (engine guide, "Chat mutes"): the room metadata key `_chat_mutes` (a list of
/// identities, read when a kit joins and when the metadata changes), the server frame `{"type":"_chat_mute","identity","muted","actor"}`
/// (the moment it changes) and, for the muted member, `chat_muted: true` in his token answer. The engine does not see chat messages (they go
/// from a device straight to the media server), so the mute is enforced where the message lands: every receiver drops chat whose SENDER
/// (the transport's authenticated identity, never a field the client writes) is in this list, and the muted member's own composer is closed.
class UTDChatMuteList {
  Set<String> _ids = const {};

  Set<String> get ids => _ids;

  bool isMuted(String? identity) => identity != null && _ids.contains(identity);

  /// Replace the list from the metadata value of `_chat_mutes`. Returns true when it changed.
  ///
  /// * `null` (the key is gone) clears the list: that is how the server lifts the last mute.
  /// * A list replaces it; an entry that is not a non-empty string is ignored.
  /// * Anything else is unreadable, and unreadable is not "nobody is muted": the list already held stays as it was.
  bool apply(Object? raw) {
    if (raw != null && raw is! List) return false;
    final next = <String>{
      if (raw is List)
        for (final v in raw)
          if (v is String && v.isNotEmpty) v,
    };
    final changed = next.length != _ids.length || !next.containsAll(_ids);
    _ids = next;
    return changed;
  }

  /// One change told by the `_chat_mute` frame. Returns true when it changed.
  bool set(String identity, bool muted) {
    if (identity.isEmpty || _ids.contains(identity) == muted) return false;
    _ids = muted ? {..._ids, identity} : ({..._ids}..remove(identity));
    return true;
  }
}
