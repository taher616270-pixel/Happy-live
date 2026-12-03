import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/user_fields.dart';

/// The two ranks a user wears next to the name (what they send, what they
/// receive): the number, the picture and the experience text. Values are null
/// when the user's answer does not carry them. The feature that owns the
/// object fills [userTiersPlace] and says where it lives in the extras.
class UserTiers {
  const UserTiers({
    this.senderTier,
    this.senderPlate,
    this.senderExp,
    this.receiverTier,
    this.receiverPlate,
    this.receiverExp,
  });

  static const UserTiers none = UserTiers();

  final int? senderTier;
  final String? senderPlate;
  final String? senderExp;
  final int? receiverTier;
  final String? receiverPlate;
  final String? receiverExp;

  static UserTiers of(UserExtras? extras) {
    if (extras == null) return none;
    for (final entry in Places.entries(userTiersPlace)) {
      final key = entry.get<String>('key');
      final read = entry.get<UserTiers Function(Map<String, dynamic>)>('read');
      final object = key == null ? null : extras.object(key);
      if (read != null && object != null) return read(object);
    }
    return none;
  }
}

/// Data `key` is the extras key of the object, `read` turns it into [UserTiers].
const String userTiersPlace = 'user.tiers';
