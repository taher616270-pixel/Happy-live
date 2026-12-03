import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

/// The one-to-one conversation as a gift destination. The conversation is the place (`place_id` = its id), the other person is the one
/// receiver, and the gift is paid by the server's general send: this asks the gifts' `gift.send_at` place for it and imports nothing of
/// the gifts. The server writes the gift into the conversation as a card message, so nothing is drawn locally.
class ChatGiftTransport {
  const ChatGiftTransport({required this.roomId, required this.peerId});

  final String roomId;
  final String peerId;

  Future<Map<String, Object?>> send(Map<String, Object?> request) async {
    final sendAt = Places.read<Future<Map<String, Object?>> Function(Map<String, Object?>)>('gift.send_at', 'send');
    if (sendAt == null) return <String, Object?>{'failure': const NetworkExceptions()};
    return sendAt({
      'place': 'chat',
      'placeId': roomId,
      'giftId': request['giftId'],
      'count': request['count'],
      'toUid': peerId,
      'isBag': request['isBag'],
      'idempotencyKey': request['idempotencyKey'],
    });
  }

  /// What the gift feature is handed under `gift.open`: one fixed receiver, no lucky gifts (nowhere to draw a win), no frame from the
  /// server (the card in the conversation is the record).
  Map<String, Object?> get values => {
        'placeId': roomId,
        'ownerId': peerId,
        'supportsLuckyGifts': false,
        'hasFixedRecipient': true,
        'serverPublishesGiftFrame': false,
        'luckyWinAnnounceThreshold': () => null,
        'currentRecipients': () => const <Map<String, Object?>>[],
        'customSend': send,
        'creditLocalSend': (Map<String, Object?> request) {},
      };
}
