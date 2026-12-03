import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/components/utd_stream/room_user_fields.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_avatar_widget.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/profile/profile_reads.dart';

/// What the owner sees of their own entry before the network answers: their entrance effect and their own face on seat 0.
/// Both are drawing from local data; none of it waits for the connection, the join messages or `takeSeat`.
/// A visitor is not touched: [begin] does nothing for anyone but the room's owner.
class OwnerJoinLocal {
  OwnerJoinLocal._();

  /// True from the screen coming up until `takeSeat` has answered (or failed): seat 0 shows the owner meanwhile.
  static final ValueNotifier<bool> pendingSeat = ValueNotifier<bool>(false);

  static bool _played = false;
  static int _entry = 0;
  static Timer? _settle;

  /// How long seat 0 keeps showing the owner after `takeSeat` answered, when the kit has not drawn them yet (an older engine answers without a
  /// seat `state`; the `_seat_update` broadcast follows). Short, so a seat that never fills does not stay painted.
  static const Duration settleWindow = Duration(seconds: 3);

  static bool isOwner() =>
      MyDataModel.getInstance().id?.toString() ==
      RoomData.instance.room.ownerId?.toString();

  /// The entrance the owner broadcasts and plays for themself.
  static Map<String, dynamic> ownEntroData() => {
        "message": "userEntro",
        "userId": MyDataModel.getInstance().id.toString(),
        "wabbleId": MyDataModel.getInstance().extras.integer('wabble_id', -1) ?? -1,
        "entroImg": MyDataModel.getInstance().intro,
        "entroImgId": MyDataModel.getInstance().introId,
        "entroType": MyDataModel.getInstance().introType,
        'userName': MyDataModel.getInstance().name,
        'userVip': ProfileNameLook.of(MyDataModel.getInstance().extras).grade,
        'userImge': MyDataModel.getInstance().profile?.image,
        'vip':
            ((ProfileNameLook.of(MyDataModel.getInstance().extras).grade) > 0) ? true : false,
      };

  /// Called when the room screen is created. [restoring] = the room is still connected (minimize / PiP restore): nothing to show again.
  static void begin({required bool isOwner, required bool restoring}) {
    _played = false;
    _clearPending();
    if (!isOwner || restoring) return;
    pendingSeat.value = true;
    if (!MyDataModel.getInstance().isAnonymous) {
      _played = true;
      final mine = ++_entry;
      // After the first frame: the effect draws into the overlay, which is not there while the screen is still being built.
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mine == _entry && pendingSeat.value) playOwnEntranceEffect(ownEntroData());
      });
      WidgetsBinding.instance.ensureVisualUpdate();
    }
  }

  /// Whether the entrance already played on screen start; asking forgets it, so it plays at most once per entry.
  static bool takePlayed() {
    final p = _played;
    _played = false;
    return p;
  }

  /// The room screen is gone.
  static void end() {
    _entry++;
    _played = false;
    _clearPending();
  }

  /// The connection to the engine failed for good: no seat is coming, so seat 0 stops showing the owner.
  static void connectFailed() => _clearPending();

  /// The kit drew [userId] on a seat: if that is the owner, its own avatar replaces the placeholder from now on.
  static void seatSeen(String userId) {
    if (!pendingSeat.value || userId != MyDataModel.getInstance().id?.toString()) return;
    final mine = _entry;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mine == _entry) _clearPending();
    });
    WidgetsBinding.instance.ensureVisualUpdate();
  }

  /// Runs the owner's `takeSeat`. A refusal or an error clears the placeholder at once. An accepted take keeps it for [settleWindow], or until
  /// the kit draws the owner ([seatSeen]), so the seat does not blink empty between the answer and the seat update.
  static Future<bool> takeSeat(Future<bool> Function() take, {Duration settle = settleWindow}) async {
    final mine = _entry;
    var ok = false;
    try {
      ok = await take();
      return ok;
    } finally {
      if (mine == _entry) {
        if (ok) {
          _settle?.cancel();
          _settle = Timer(settle, () {
            if (mine == _entry) pendingSeat.value = false;
          });
        } else {
          _clearPending();
        }
      }
    }
  }

  /// The owner's seat, then their microphone. A seat that was not taken (the kit says false when the user refused the microphone) gets no
  /// `enableMic`: it would ask for the permission the user just refused.
  static Future<bool> takeSeatThenMic(
    Future<bool> Function() take,
    Future<void> Function() enableMic, {
    Duration micDelay = const Duration(milliseconds: 500),
  }) async {
    final ok = await takeSeat(take);
    if (ok) Future<void>.delayed(micDelay, enableMic);
    return ok;
  }

  static void _clearPending() {
    _settle?.cancel();
    _settle = null;
    pendingSeat.value = false;
  }
}

/// Seat 0's empty slot while the owner's own seat is still being taken: the owner's face, frame and name from local data, so it is
/// there from the first frame. When the kit seats them its avatar builder replaces it with the real data.
class OwnerSeatPlaceholder extends StatelessWidget {
  const OwnerSeatPlaceholder({
    super.key,
    required this.index,
    required this.size,
    required this.attributes,
    required this.fallback,
    this.pending,
  });

  final int index;
  final double size;
  final Map<String, String> attributes;
  final Widget Function() fallback;

  /// Defaults to [OwnerJoinLocal.pendingSeat].
  final ValueListenable<bool>? pending;

  @override
  Widget build(BuildContext context) {
    if (index != 0) return fallback();
    return ValueListenableBuilder<bool>(
      valueListenable: pending ?? OwnerJoinLocal.pendingSeat,
      builder: (context, isPending, _) => isPending
          ? SeatAvatarWidget(
              userId: MyDataModel.getInstance().id.toString(),
              attributes: attributes,
              size: size,
            )
          : fallback(),
    );
  }
}
