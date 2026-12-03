import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/model/my_data_model.dart';
import 'package:general/src/features/room/api.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/components/utd_stream/user_avatars.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';
import 'package:general/src/features/room/room_rank.dart';
import 'package:general/src/features/room/presentation/room_screen.dart';

/// What the room gives the base ports. Each one reads the live room state on
/// every call, so one registration at module start is enough: with no room
/// open they answer empty / null (the same as the null-object the base ships).

/// Mic seats of the room on screen (avatar keys, occupants, grid).
class RoomSeatMapImpl implements RoomSeatMap {
  const RoomSeatMapImpl();

  /// The owner's seat avatar, only while it is on screen (an unmounted key has
  /// no context to measure).
  @override
  GlobalKey? get hostAvatarKey {
    final ownerId = RoomData.instance.roomOrNull?.ownerId?.toString();
    if (ownerId == null) return null;
    final key = RoomScreenState.seatAvatarKeys[ownerId];
    return key?.currentContext == null ? null : key;
  }

  /// An audio room draws no visitors bar; the live room has its own.
  @override
  GlobalKey? get visitorsBarKey => null;

  @override
  GlobalKey? avatarKey(String userId) =>
      RoomScreenState.seatAvatarKeys[userId];

  @override
  List<({int index, String occupant})> occupiedSeats() {
    final seats = RoomData.instance.utdController?.seatController.seats.value;
    if (seats == null) return const [];
    return [
      for (final s in seats)
        if (s.occupantUserId != null && s.occupantUserId!.isNotEmpty)
          (index: s.index, occupant: s.occupantUserId!),
    ];
  }

  @override
  ({List<List<int>> rows, double seatSize})? gridFor(double screenWidth) {
    final controller = RoomData.instance.utdController;
    if (controller == null) return null;
    final mode = controller.currentMode.value;
    return (rows: mode.rows, seatSize: mode.computeSeatSize(screenWidth));
  }
}

/// The coins the server tells the room about (on entering, after a lucky send, after a refresh) are the server's own figure for
/// the viewer: the wallet's balance takes them as confirmed.
void shareRoomCoins() {
  RoomData.instance.myCoins.removeListener(acceptRoomCoins);
  RoomData.instance.myCoins.addListener(acceptRoomCoins);
}

void acceptRoomCoins() =>
    Places.call('wallet.balance', {'op': 'accept', 'coins': RoomData.instance.myCoins.value});

/// What a sent gift changes in the room: the PK bars it scores for and the
/// sender's balance it carries. The gifts announce it in the `gift.sent` place
/// (`receiverIds`, `value`, `myCoins`); the room fills it and the gifts know
/// nothing of it.
void onGiftSent(PlaceContext context) {
  // A gift sent in the viewer's own room moves the room's level.
  if (Places.read<String Function()>('room.stage', 'currentRoomOwnerId')?.call() == MyDataModel.getInstance().id.toString()) {
    Places.call('levels.refresh', {'what': 'page'});
  }
  final value = context.get<int>('value') ?? 0;
  final receiverIds = context.get<List<String>>('receiverIds') ?? const <String>[];
  for (final e in roomGiftScorerSlot.visible()) {
    e.builder.credit(receiverIds, value);
  }
  final rank = context.get<Map<String, dynamic>>('frame')?['room_rank']?.toString() ?? '';
  if (rank.isNotEmpty) roomRank.value = rank;
  final coins = context.get<String>('myCoins');
  if (coins != null) {
    RoomData.instance.myCoins.value = coins;
    // The server's own figure for the sender: the balance everybody reads takes it as confirmed.
    Places.call('wallet.balance', {'op': 'accept', 'coins': coins});
  }
}

final PlaceEntry roomGiftSentEntry = PlaceEntry(
  id: 'room',
  feature: 'voice_rooms',
  data: {'handle': onGiftSent},
);

/// Avatars from the room's users cache. Temporary home: the users feature
/// takes this port over when it ships its own provider.
class RoomUserAvatars implements UserAvatars {
  const RoomUserAvatars();

  @override
  String? cachedImage(int userId) =>
      (UsersCache().getUser(userId) ?? RoomData.instance.users[userId])?.image;

  @override
  Future<Map<int, String>> imagesByIds(List<int> userIds) async {
    final fetched = await getUsersByIds(userIds);
    return {for (final e in fetched.entries) e.key: e.value.image ?? ''};
  }
}
