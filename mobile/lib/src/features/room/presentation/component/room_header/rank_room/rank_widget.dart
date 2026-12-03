import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/room_rank.dart';
import 'package:flutter/foundation.dart';

class RankWidget extends StatelessWidget {
  final EnterRoomModel roomEntity;

  const RankWidget({
    super.key,
    required this.roomEntity,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () {
        showAppBottomSheet(context, bare: true, height: MediaQuery.sizeOf(context).height / 1.25,
          child: RankRoomPage(
            roomEntity: roomEntity,
          ),
        );
      },
      child: Container(
              padding: context.paddingSymmetric(vertical: 4.0, horizontal: 8.0),
              decoration: BoxDecoration(
                color: ColorManager.black.withValues(alpha: (0.25)),
                borderRadius: BorderRadius.circular(AppRadius.lg.r),
              ),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.center,
                children: [
                  Image.asset(
                    RoomAssets.reward,
                    height: 16.h,
                    fit: BoxFit.contain,
                  ),
                  AppSpace.xs.wBox,
                  RoomRankText(
                    enteredWith: roomEntity.giftPrice,
                    size: 12,
                    color: ColorManager.white,
                  ),
                ],
              ),
            ),
    );
  }
}

/// Room Rank as the header shows it: the figure the room keeps in [roomRank] (the one it was entered with, then
/// the one every gift frame brings), the room's own figure until it has one, `0.0` without either.
@visibleForTesting
String roomRankLabel(String? rank, String? enteredWith) {
  String normalize(String? value) {
    final v = (value ?? '').trim().toLowerCase();
    return (v.isEmpty || v == 'null') ? '' : v;
  }

  final safeRank = normalize(rank);
  final safeEntered = normalize(enteredWith);
  return safeRank.isNotEmpty
      ? safeRank
      : safeEntered.isNotEmpty
          ? safeEntered
          : '0.0';
}

@visibleForTesting
class RoomRankText extends StatelessWidget {
  const RoomRankText({
    super.key,
    required this.enteredWith,
    required this.size,
    required this.color,
  });

  final String? enteredWith;
  final double size;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String?>(
      valueListenable: roomRank,
      builder: (context, rank, _) => Text(
        ' ${roomRankLabel(rank, enteredWith)}',
        style: context.bodyMedium.size(size).colorExt(color),
      ),
    );
  }
}
