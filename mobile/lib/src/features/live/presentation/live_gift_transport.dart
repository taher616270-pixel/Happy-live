import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;

/// The live (video) broadcast as a gift destination.
///
/// Same paid endpoint and same server-published frame as the audio room — the
/// live room joins the engine under the same room id, so the backend's
/// `showGifts` frame reaches it on the same channel. The one thing the frame
/// does not carry is the gift LINE in the live comments, which is an ordinary
/// chat message; this transport still writes that.
class LiveGiftTransport {
  final String placeId;

  final String ownerId;

  const LiveGiftTransport({required this.placeId, required this.ownerId});

  /// The host's name for the gift banner. The kit answers the id (or nothing) when the host tile has no name yet: then the name the server
  /// sent with the stream is the one, and with none the name is empty, never the id («to 25»).
  static String hostName({required String? kitName, required String ownerId, required String? serverName}) {
    final kit = kitName?.trim() ?? '';
    if (kit.isNotEmpty && kit != ownerId) return kit;
    return serverName?.trim() ?? '';
  }

  /// The live stage seats the host and the invited guests, so lucky gifts fly.
  bool get supportsLuckyGifts => true;

  /// The sender picks who on the mics receives.
  bool get hasFixedRecipient => false;

  /// The gift feature reads the lucky-win threshold from the stream's extras (see [PlaceGiftTransport]); the stream names no
  /// gift key.
  int? get luckyWinAnnounceThreshold => null;

  /// What the server put on the stream's answer besides the stream: every feature reads its own keys from it.
  Map<String, dynamic>? get streamExtras => LiveRoomData.instance.roomOrNull?.extras;

  Listenable? get recipientsListenable =>
      LiveRoomData.instance.liveController?.seatController.seats;

  /// The host first — a full-bleed video tile, so it is not always in the seat
  /// list — then the occupied guest seats. Deduped by id.
  List<Map<String, Object?>> currentRecipients() {
    final controller = LiveRoomData.instance.liveController;
    final out = <Map<String, Object?>>[];
    final seen = <String>{};

    if (ownerId.isNotEmpty && ownerId != '0') {
      final hostAvatar = controller?.avatarUrlFor(ownerId);
      out.add({
        'id': ownerId,
        'name': hostName(kitName: controller?.displayNameFor(ownerId), ownerId: ownerId, serverName: LiveRoomData.instance.roomOrNull?.ownerName),
        'avatar': hostAvatar,
      });
      seen.add(ownerId);
    }

    final seats =
        controller?.seatController.seats.value ?? const <live.SeatState>[];
    for (final s in seats) {
      final id = s.occupantUserId;
      if (id == null || id.isEmpty || !seen.add(id)) continue;
      out.add({
        'id': id,
        'name': s.attributes['name'] ?? '',
        'avatar': s.attributes['avatar'],
      });
    }
    return out;
  }

  /// The live stage is a video tile, not a numbered seat grid.
  int? seatNumberFor(String userId) => null;

  Future<Map<String, Object?>> Function(Map<String, Object?>)? get customSend => null;

  bool get serverPublishesGiftFrame => true;

  void creditLocalSend(Map<String, Object?> request) {
    // The per-stage guest counter (المسّات) used to be credited here for the
    // sender, because its own broadcast never came back to it. It now arrives
    // on the backend's frame like everybody else's, so crediting it here too
    // would count every gift the local user sends twice.

    // Gift line in the live comments — the same canonical wire the audio chat
    // views localize/parse, so it lands in the الكل/هدية tabs styled as a gift.
    final names = (request['recipientNames'] as List).join(' , ');
    final me = MyDataModel.getInstance();
    LiveRoomData.instance.chatController?.sendMessage(
      '${request['count']} x ارسل هدية قيمتها ${request['totalCost']} الى $names',
      userData: {
        "img": me.profile?.image ?? "",
        "bu": me.extras.text('bubble') ?? "",
        "buId": me.extras.integer('bubble_id').toString(),
        "sender_level_img": UserTiers.of(me.extras).senderPlate ?? "",
        "receiver_level_img": UserTiers.of(me.extras).receiverPlate ?? "",
        "plate": UserLook.of(me.extras).emblem,
        "name_color": UserLook.of(me.extras).nameColor,
        "giftImage": request['giftImage'] ?? "",
        "giftName": request['giftName'] ?? "",
        'type': 'message',
      },
    );
  }

  /// What the gift feature is handed under `gift.open` (keys: see `PlaceGiftTransport` in the gift feature).
  Map<String, Object?> get values => {
        'placeId': placeId,
        'ownerId': ownerId,
        'target': 'stream',
        'supportsLuckyGifts': supportsLuckyGifts,
        'hasFixedRecipient': hasFixedRecipient,
        'serverPublishesGiftFrame': serverPublishesGiftFrame,
        'luckyWinAnnounceThreshold': () => luckyWinAnnounceThreshold,
        'extras': () => streamExtras,
        'recipientsListenable': () => recipientsListenable,
        'currentRecipients': currentRecipients,
        'seatOf': seatNumberFor,
        'customSend': customSend,
        'creditLocalSend': creditLocalSend,
      };
}
