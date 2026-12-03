import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/presentation/home_rooms/enter_audio_room.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_badges.dart';
import 'package:general/src/features/room/presentation/room_card/room_stream_type_badge.dart';

/// The room grid of the Snapy home: two columns, a square tile with 10 dp corners, 8 dp between the tiles and at the edges (DESIGN.md 2.2).
abstract final class SnapyGrid {
  static const double side = 8;
  static const double gap = 8;
  static const double radius = 10;

  static SliverGridDelegateWithFixedCrossAxisCount get delegate => SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: 2,
        mainAxisSpacing: gap.h,
        crossAxisSpacing: gap.w,
        childAspectRatio: 1,
      );

  static EdgeInsets get sidePadding => EdgeInsets.symmetric(horizontal: side.w);
}

/// The Snapy room card (DESIGN.md 2.2): the whole tile is the cover; at the top-start a dark translucent capsule with the kind of the room (live or party), at the top-end the room's
/// lock and level badges; at the bottom, on a scrim, the name with the country flag at the start and the viewers (a bars mark and the number) at the end. The ink over a cover is the
/// cover ink of the panel's roles (a photo's brightness is unknowable) and the scrim is the one the other cards use, so the name holds its contrast on any photo.
/// Whether a badge shows is the other cards' rule ([RoomCardRules] through the shared widgets); only placement and shape are Snapy's. The tap is the other cards': the audio room.
class SnapyRoomCard extends StatelessWidget {
  const SnapyRoomCard({super.key, required this.roomEntity, this.onTap});

  final RoomEntity roomEntity;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final decodeWidth = (ScreenUtil().screenWidth - (2 * SnapyGrid.side + SnapyGrid.gap).w) / 2;
    final shadows = [Shadow(blurRadius: 3, color: AppRole.shadow(0.6))];
    return MultiTapCard(
      onTap: onTap ?? () => enterAudioRoom(context, roomEntity),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(SnapyGrid.radius.r),
        child: Stack(
          fit: StackFit.expand,
          children: [
            ImageViewWidget(
              url: (roomEntity.cover ?? '').isNotEmpty ? roomEntity.cover! : roomEntity.ownerImage ?? '',
              boxFit: BoxFit.cover,
              width: decodeWidth,
              displayName: roomEntity.name ?? '',
            ),
            Positioned(
              key: const ValueKey('snapy_scrim'),
              bottom: 0,
              left: 0,
              right: 0,
              child: Container(
                height: 56.h,
                decoration: BoxDecoration(gradient: LinearGradient(begin: Alignment.bottomCenter, end: Alignment.topCenter, colors: [AppRole.shadow(0.62), ColorManager.transparent])),
              ),
            ),
            PositionedDirectional(
              top: HomeLooksSpace.six.h,
              start: HomeLooksSpace.six.w,
              child: RoomStreamTypeBadge(
                key: const ValueKey('snapy_kind'),
                room: roomEntity,
                background: AppRole.coverScrim,
                ink: AppRole.onCover,
                fontSize: HomeLooksFont.eleven.sp,
                iconSize: 11.sp,
              ),
            ),
            PositionedDirectional(
              top: HomeLooksSpace.six.h,
              end: HomeLooksSpace.six.w,
              child: RoomCardBadges(isPassword: roomEntity.passwordStatus ?? false, badges: roomEntity.badges),
            ),
            PositionedDirectional(
              bottom: HomeLooksSpace.six.h,
              start: HomeLooksSpace.eight.w,
              end: HomeLooksSpace.eight.w,
              child: Row(
                children: [
                  PlaceView('user.flag', args: {...roomEntity.countryFlagArgs, 'width': 18.0, 'height': 14.0, 'padEnd': 4.w}),
                  Expanded(
                    child: Text(
                      roomEntity.name ?? '',
                      key: const ValueKey('snapy_name'),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(color: AppRole.onCover, fontSize: HomeLooksFont.thirteen.sp, fontWeight: FontWeight.w700, shadows: shadows),
                    ),
                  ),
                  SizedBox(width: HomeLooksSpace.four.w),
                  Icon(Icons.bar_chart_rounded, color: AppRole.onCover, size: 14.sp, shadows: shadows),
                  Text('${roomEntity.visitorsCount ?? 0}', key: const ValueKey('snapy_viewers'), style: TextStyle(color: AppRole.onCover, fontSize: HomeLooksFont.eleven.sp, fontWeight: FontWeight.w700, shadows: shadows)),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
