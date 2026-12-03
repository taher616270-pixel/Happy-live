import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/components/utd_stream/users_cache.dart';
import 'package:general/src/features/room/engine/users_directory.dart';

/// Who sent a room chat message, decided from what the TRANSPORT proved.
///
/// A chat payload carries `senderUserId` and `senderName` that the sender
/// writes himself, so either can be forged (a forged id reaches the app
/// unchanged, proven on a device). The kits also expose `senderIdentity`: the
/// identity the room authenticated for the publishing participant, which the
/// sender cannot choose. In this app the room identity is the plain user id.
/// Every decision about "who is this" uses the identity when it exists and
/// falls back to the written id only for a message the kit did not receive from
/// a participant (the app's own lines, which carry no identity).
///
/// Takes plain strings so the audio kit's and the live kit's message types (same
/// shape, different classes) share one rule.
class ChatSender {
  const ChatSender._();

  /// The id to act on (open a profile, mention): identity first.
  static String idOf({required String senderUserId, String? senderIdentity}) {
    final identity = senderIdentity?.trim();
    return identity == null || identity.isEmpty ? senderUserId : identity;
  }

  /// True when the sender wrote an id that is not the one the room proved:
  /// everything else he wrote about himself (name) is then untrustworthy too.
  static bool isForged({
    required String senderUserId,
    String? senderIdentity,
  }) {
    final identity = senderIdentity?.trim();
    return identity != null && identity.isNotEmpty && identity != senderUserId;
  }

  static final Set<int> _warming = {};

  /// The name to show. When the id the sender wrote matches the proven identity
  /// (or there is no identity) his own `senderName` is shown as before. When it
  /// does not, the sender is not who his message says: the name comes from the
  /// real user's cached profile, and while that is unknown only the id is shown
  /// (and the profile is fetched so the next rebuild has it).
  static String nameOf({
    required String senderUserId,
    required String senderName,
    String? senderIdentity,
    String? Function(int id)? cachedName,
    void Function(int id)? warm,
  }) {
    if (!isForged(senderUserId: senderUserId, senderIdentity: senderIdentity)) {
      return senderName;
    }
    final identity = senderIdentity!.trim();
    final id = int.tryParse(identity);
    if (id != null) {
      final name = (cachedName ?? _cachedName)(id);
      if (name != null && name.trim().isNotEmpty) return name;
      (warm ?? _warm)(id);
    }
    return '#$identity';
  }

  static String? _cachedName(int id) => UsersCache().getUser(id)?.name;

  static void _warm(int id) {
    if (!_warming.add(id)) return;
    getUsersByIds([id])
        .catchError((_) => <int, UserInRoomModel>{})
        .whenComplete(() => _warming.remove(id));
  }
}
