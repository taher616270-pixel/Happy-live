import 'package:general/src/components/idempotency_key/idempotency_key.dart';
import 'package:equatable/equatable.dart';

class GiftParameter extends Equatable {
  final String placeId;
  final String id;
  final String toUid;
  final String num;
  final bool broadcast;
  final String? count;
  final String? giftType;

  /// What [placeId] names for the server when the place has its own word for it (null: the server's default place).
  final String? destination;

  /// The kind of a place the server's general send knows (`gifts/v2/send`: `place` + `place_id`). Null: the place's own send route.
  final String? place;

  /// a#91 (Maryam's 2nd review) - one key per tap/flush, generated here when
  /// the caller doesn't supply one (LuckyGiftService.sendGift mints its own
  /// per combo flush and passes it in; a plain gift send leaves this null and
  /// gets a fresh one every time). Gifts are sent repeatedly ON PURPOSE
  /// (spamming the same gift is normal use), so this must NEVER be derived
  /// from placeId/id/toUid/count - that would make two deliberate, distinct
  /// sends collide into a single one.
  final String? nonce;

  GiftParameter(
      {required this.placeId,
      required this.broadcast,
      required this.id,
      required this.toUid,
      required this.num,
      this.giftType,
      this.count,
      this.destination,
      this.place,
      String? nonce})
      : nonce = nonce ?? IdempotencyKey.generate();

  @override
  List<Object?> get props =>
      [placeId, id, toUid, num, broadcast, count, giftType, destination, place, nonce];
}
