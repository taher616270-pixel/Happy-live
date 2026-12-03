import 'package:general/src/features/moment/domain/entities/moment_requests.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/domain/usecases/send_gift_moment_us.dart';

/// Whether a gift can be sent at all: the gifts feature is there to open the sheet. Without it a moment shows nothing of gifts.
bool get momentHasGifts => Places.entries('gift.open').isNotEmpty;

/// A moment as a gift destination.
///
/// The first HTTP-only place: there is no data channel to push the sender's
/// copy onto, so [broadcast] does nothing — the backend fans the gift out to
/// everyone else looking at the moment. Reels will look exactly like this.
class MomentGiftTransport {
  final String placeId;

  final String ownerId;

  /// Called with the number of gifts of a send the server accepted (the card of the moment counts them without asking again).
  final void Function(int number)? onSent;

  const MomentGiftTransport({required this.placeId, required this.ownerId, this.onSent});

  /// A moment has no place for a lucky gift to fly to.
  bool get supportsLuckyGifts => false;

  /// A moment has one author and nothing to pick.
  bool get hasFixedRecipient => true;

  /// No lucky gifts here, so there is no win to announce.
  int? get luckyWinAnnounceThreshold => null;

  /// A moment's author is the only recipient, so the sheet never builds a
  /// picker and there is nothing to watch or number.
  Listenable? get recipientsListenable => null;

  List<Map<String, Object?>> currentRecipients() => const [];

  Future<Map<String, Object?>> Function(Map<String, Object?>)? get customSend => send;

  Future<Map<String, Object?>> send(Map<String, Object?> request) async {
    final result = await di<SendGiftMomentUsGiftUC>()(
      SendGiftMomentParameter(
        momentID: placeId,
        number: '${request['count']}',
        giftId: '${request['giftId']}',
        giftType: request['isBag'] == true ? 'bag' : null,
        idempotencyKey: request['idempotencyKey'] as String?,
      ),
    );

    return result.fold(
      (failure) => <String, Object?>{'failure': failure},
      (message) {
        onSent?.call(int.tryParse('${request['count']}') ?? 1);
        return <String, Object?>{'message': message};
      },
    );
  }

  /// A moment has no data channel: the backend publishes no gift
  /// frame for it, so the sender's own render is the only one there is.
  bool get serverPublishesGiftFrame => false;

  /// Nothing to credit: a moment keeps no local per-send counters.
  void creditLocalSend(Map<String, Object?> request) {}

  /// What the gift feature is handed under `gift.open` (keys: see `PlaceGiftTransport` in the gift feature).
  Map<String, Object?> get values => {
        'placeId': placeId,
        'ownerId': ownerId,
        'supportsLuckyGifts': supportsLuckyGifts,
        'hasFixedRecipient': hasFixedRecipient,
        'serverPublishesGiftFrame': serverPublishesGiftFrame,
        'luckyWinAnnounceThreshold': () => luckyWinAnnounceThreshold,
        'recipientsListenable': () => recipientsListenable,
        'currentRecipients': currentRecipients,
        'customSend': customSend,
        'creditLocalSend': creditLocalSend,
      };
}

/// Opens the gift sheet for [momentId]: the gift goes to its author and carries the moment (the send is the moment's own route, `moment/{id}/gift`).
/// [onSent] gets the number of gifts of an accepted send. Does nothing without the gifts feature.
Future<void> openMomentGiftSheet(
  BuildContext context, {
  required int momentId,
  required int ownerId,
  required String ownerName,
  required String ownerImage,
  void Function(int number)? onSent,
}) async {
  if (!momentHasGifts) return;
  await Places.call('gift.open', {
    'context': context,
    'target': {'userId': '$ownerId', 'userName': ownerName, 'userImage': ownerImage},
    'transport': MomentGiftTransport(placeId: '$momentId', ownerId: '$ownerId', onSent: onSent).values,
  });
}
