import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/shared/palette_home_colors.dart';
import 'package:general/src/features/room/presentation/home_rooms/enter_audio_room.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_badges.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_widgets.dart';
import 'package:general/src/features/room/room_assets.dart';

/// The room row of the Naddy Star home: a card of the palette's tile colour, a square picture of 80 dp at the start, the name with the country flag, the owner's line, the room's own
/// badges, and the viewers in a capsule at the corner. Whether a badge shows is the other cards' rule ([RoomCardRules] through the shared widgets); only placement and shape are the Naddy Star theme's. The tap is the
/// other cards': the audio room.
class NuoRoomRow extends StatelessWidget {
  const NuoRoomRow({super.key, required this.roomEntity, this.onTap, this.rank});

  final RoomEntity roomEntity;
  final VoidCallback? onTap;

  /// 1, 2 or 3: the room wears the gold, blue or bronze frame of the Naddy Star theme's files around its picture; null for the others.
  final int? rank;

  static const double picture = 80;
  static const double radius = 12;

  /// The air between the row and the screen's edges.
  static const double side = HomeLooksSpace.ten;

  static String _frame(int rank) => switch (rank) { 1 => RoomAssets.naddyFrame1, 2 => RoomAssets.naddyFrame2, _ => RoomAssets.naddyFrame3 };

  @override
  Widget build(BuildContext context) {
    final c = paletteHomeColors();
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: side.w, vertical: HomeLooksSpace.four.h),
      child: MultiTapCard(
        onTap: onTap ?? () => enterAudioRoom(context, roomEntity),
        child: Container(
          key: const ValueKey('nuo_row'),
          padding: EdgeInsets.all(HomeLooksSpace.eight.w),
          decoration: BoxDecoration(color: c.row, borderRadius: BorderRadius.circular(radius.r)),
          child: Row(
            children: [
              Stack(
                clipBehavior: Clip.none,
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(HomeLooksRadius.ten.r),
                    child: SizedBox.square(
                      dimension: picture.w,
                      child: ImageViewWidget(
                        url: (roomEntity.cover ?? '').isNotEmpty ? roomEntity.cover! : roomEntity.ownerImage ?? '',
                        boxFit: BoxFit.cover,
                        width: picture.w,
                        displayName: roomEntity.name ?? '',
                      ),
                    ),
                  ),
                  if (rank != null)
                    Positioned.fill(
                      child: IgnorePointer(
                        child: Image.asset(key: ValueKey('nuo_frame_$rank'), _frame(rank!), fit: BoxFit.fill, errorBuilder: (_, __, ___) => const SizedBox.shrink()),
                      ),
                    ),
                ],
              ),
              SizedBox(width: HomeLooksSpace.ten.w),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Row(
                      children: [
                        PlaceView('user.flag', args: {...roomEntity.countryFlagArgs, 'width': 18.0, 'height': 14.0, 'padEnd': 4.w}),
                        Flexible(
                          child: Text(roomEntity.name ?? '', key: const ValueKey('nuo_name'), maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.ink, fontSize: HomeLooksFont.fifteen.sp, fontWeight: FontWeight.w700)),
                        ),
                      ],
                    ),
                    SizedBox(height: HomeLooksSpace.four.h),
                    Text(roomEntity.ownerName ?? '', key: const ValueKey('nuo_owner'), maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.inkMuted, fontSize: HomeLooksFont.twelve.sp)),
                    SizedBox(height: HomeLooksSpace.six.h),
                    Row(
                      children: [
                        if (RoomCardRules.showOwnerAvatar(roomEntity)) ...[RoomOwnerAvatar(room: roomEntity, size: 20.w), SizedBox(width: HomeLooksSpace.four.w)],
                        RoomCardBadges(isPassword: roomEntity.passwordStatus ?? false, badges: roomEntity.badges),
                      ],
                    ),
                  ],
                ),
              ),
              SizedBox(width: HomeLooksSpace.six.w),
              Container(
                key: const ValueKey('nuo_viewers'),
                padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.eight.w, vertical: HomeLooksSpace.three.h),
                decoration: BoxDecoration(color: c.card, borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r)),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(Icons.bar_chart_rounded, color: c.link, size: 14.sp),
                    SizedBox(width: HomeLooksSpace.three.w),
                    Text('${roomEntity.visitorsCount ?? 0}', style: TextStyle(color: c.ink, fontSize: HomeLooksFont.twelve.sp, fontWeight: FontWeight.w700)),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
