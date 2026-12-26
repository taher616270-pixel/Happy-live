import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/engine/participant_avatar.dart';
import 'package:general/src/features/room/room.dart';

/// The audio room as a gift destination.
///
/// Charges through the room send endpoint and then gets out of the way: the
/// backend publishes the room's one `showGifts` frame, and this client renders
/// it like every other client in the room.
class RoomGiftTransport {
  final String placeId;

  final String ownerId;

  const RoomGiftTransport({required this.placeId, required this.ownerId});

  /// Audio rooms seat people, so lucky gifts have somewhere to fly.
  bool get supportsLuckyGifts => true;

  /// The sender picks who on the mics receives.
  bool get hasFixedRecipient => false;

  /// From the audio room's own enter-room response.
  int? get luckyWinAnnounceThreshold =>
      int.tryParse(RoomData.instance.room.luckyGiftCoins ?? '');

  Listenable? get recipientsListenable =>
      (AgoraConfig.isConfigured && AgoraRoomController.instance.isActive)
          ? AgoraRoomController.instance.seats
          : RoomData.instance.utdController?.seatController.seats;

  /// The occupied mic seats, in seat order. The kit's seat controller is the
  /// source of truth — not a participant snapshot passed down from the screen,
  /// which went stale the moment someone took or left a mic.
  List<Map<String, Object?>> currentRecipients() {
    if (AgoraConfig.isConfigured && AgoraRoomController.instance.isActive) {
      final occupied = AgoraRoomController.instance.seats.value
          .where((s) => s.isOccupied)
          .toList()
        ..sort((a, b) => a.index.compareTo(b.index));
      return occupied.map((s) {
        final avatar = (s.userImage ?? '').isNotEmpty
            ? s.userImage!
            : participantAvatar(const {}, s.userId!);
        return <String, Object?>{
          'id': s.userId!,
          'name': s.userName ??
              RoomData.instance.users[int.tryParse(s.userId!) ?? 0]?.name ??
              '',
          'avatar': avatar.isEmpty ? null : avatar,
        };
      }).toList();
    }
    final seats = RoomData.instance.utdController?.seatController.seats.value;
    if (seats == null) return const [];
    final occupied = seats.where((s) => s.isOccupied).toList()
      ..sort((a, b) => a.index.compareTo(b.index));
    return occupied.map((s) {
      final avatar = participantAvatar(s.attributes, s.occupantUserId!);
      return <String, Object?>{
        'id': s.occupantUserId!,
        'name': RoomData.instance.users[int.tryParse(s.occupantUserId!) ?? 0]?.name ?? '',
        // null (not '') when there is none: the recipient list then looks the picture up itself
        'avatar': avatar.isEmpty ? null : avatar,
      };
    }).toList();
  }

  /// The kit answers with a 0-based grid index, or `-1` for someone who is not
  /// on a mic; there is no controller at all when the sheet was opened from a
  /// profile outside a room. Both of those mean "no seat", and the interface
  /// says no seat is null — the old `(... ?? -1) + 1` turned them into seat 0,
  /// and the badge printed it under every listener in the audience.
  int? seatNumberFor(String userId) {
    if (AgoraConfig.isConfigured && AgoraRoomController.instance.isActive) {
      final index = AgoraRoomController.instance.seatIndexOf(userId);
      return index < 0 ? null : index + 1;
    }
    final index = RoomData.instance.utdController?.seatController
        .getSeatIndexByUserId(userId);
    if (index == null || index < 0) return null;
    return index + 1;
  }

  Future<Map<String, Object?>> Function(Map<String, Object?>)? get customSend => null;

  bool get serverPublishesGiftFrame => true;

  void creditLocalSend(Map<String, Object?> request) {
    // Nothing. The PK bars used to be credited here because the data channel
    // never echoed the sender's own broadcast back to it — but the sender no
    // longer broadcasts, and the backend's frame reaches the sender like
    // anybody else, carrying receiver_id and userGiftTP. Crediting here as well
    // would score every gift the local user sends twice.
  }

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
        'seatOf': seatNumberFor,
        'customSend': customSend,
        'creditLocalSend': creditLocalSend,
      };
}
