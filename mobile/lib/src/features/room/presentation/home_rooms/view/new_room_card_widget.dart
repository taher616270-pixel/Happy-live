import 'package:general/src/components/utd_stream/room_cover_placeholder.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_widgets.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_badges.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/presentation/room_card/visitors_count.dart';

class NewRoomCardWidget extends StatelessWidget {
  final RoomEntity roomEntity;
  final bool isShowSVGA;

  /// 1-based position in the grid. Only the first three wear a frame, each
  /// its own; see [RoomCardSvgaRing].
  final int? rank;

  // Cache static gradients and decorations
  static final _agencyBadgeColor = ColorManager.blackColor.withValues(
    alpha: 0.4,
  );
  static final _agencyBorderColor = ColorManager.white.withValues(alpha: 0.5);

  const NewRoomCardWidget({
    required this.roomEntity,
    required this.isShowSVGA,
    this.rank,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    // Cache dimension calculations
    final borderRadiusValue = isShowSVGA ? 10.r : 5.r;
    final topPadding = isShowSVGA ? 12.h : 5.h;
    final sidePadding = isShowSVGA ? 12.w : 5.w;

    return Container(
      decoration: ColorManager.cardDecoration(
        borderRadius: BorderRadius.circular(borderRadiusValue),
      ),
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          // Cover image
          ClipRRect(
            borderRadius: BorderRadius.circular(borderRadiusValue),
            child: ImageViewWidget(
              url: roomEntity.cover ?? '',
              boxFit: BoxFit.cover,
              width: double.infinity,
              // No cover → first letter of room name; isRoomCover only if nameless.
              displayName: roomEntity.name ?? '',
              fallbackBuilder: RoomCoverPlaceholder.fallback,
            ),
          ),
          // Top row with the agency
          Positioned(
            top: topPadding,
            left: sidePadding,
            right: sidePadding,
            child: _TopRowContent(
              roomEntity: roomEntity,
              agencyBadgeColor: _agencyBadgeColor,
              agencyBorderColor: _agencyBorderColor,
              showFlag: RoomCardRules.showFlag(rank: rank, isShowSVGA: isShowSVGA),
            ),
          ),
          // Room level badge + live/party badge
          PositionedDirectional(
            top: isShowSVGA ? 34.h : 26.h,
            start: sidePadding,
            // Stacked, not side by side: the lock / PK / lucky-box row owns
            // the opposite corner of the same line.
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                RoomLevelBadge(
                  levelImage: roomEntity.roomLevelImage,
                  width: 30.w,
                  height: 30.h,
                ),
                if (RoomCardRules.hasLevelImage(roomEntity)) AppSpace.xs.hBox,
                RoomStreamTypeBadge(room: roomEntity),
              ],
            ),
          ),
          // Lock / PK / lucky-box, under the agency chip on the end side
          PositionedDirectional(
            top: isShowSVGA ? 40.h : 33.h,
            end: sidePadding,
            child: RoomCardBadges(
              isPassword: roomEntity.passwordStatus ?? false,
              badges: roomEntity.badges,
            ),
          ),
          // Room info: name, how many are in, country, on the scrim that is as tall as they are
          Positioned(
            bottom: 0.h,
            left: 0.w,
            right: 0.w,
            child: RoomCardScrim(
              borderRadius: BorderRadius.vertical(bottom: Radius.circular(borderRadiusValue)),
              padding: EdgeInsetsDirectional.only(
                bottom: AppSpace.xs.h,
                start: sidePadding,
                end: sidePadding,
              ),
              child: _BottomRowContent(roomEntity: roomEntity),
            ),
          ),
          // SVGA overlay
          if (isShowSVGA) RoomCardSvgaRing(place: rank),
        ],
      ),
    );
  }
}

/// Extracted top row widget for better performance
class _TopRowContent extends StatelessWidget {
  final RoomEntity roomEntity;
  final Color agencyBadgeColor;
  final Color agencyBorderColor;
  final bool showFlag;

  const _TopRowContent({
    required this.roomEntity,
    required this.agencyBadgeColor,
    required this.agencyBorderColor,
    required this.showFlag,
  });

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(builder: (context, constraints) {
    final narrow = constraints.maxWidth < 100.w;
    return Row(
      mainAxisAlignment: MainAxisAlignment.end,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        // The country flag: at the top, on the start side, so the bottom strip keeps only the name and the count
        Expanded(
          child: Align(
            alignment: AlignmentDirectional.centerStart,
            // A narrow card gives the flag whatever is left of the row (the avatar and the agency chip keep theirs), down to nothing.
            child: FittedBox(
              fit: BoxFit.scaleDown,
              child: showFlag ? PlaceView('user.flag', args: {...roomEntity.countryFlagArgs, 'width': 22.w, 'height': 16.w}) : const SizedBox.shrink(),
            ),
          ),
        ),
        RoomOwnerAvatar(room: roomEntity, size: 24.w),
        AppSpace.xs.wBox,
        // Agency badge: absent for a room with no agency. Flexible so a long agency name gives way instead of
        // overflowing the tile (the chip's own text still ellipsises inside it).
        // A row too narrow for the chip's own width (a card narrower than about 110) keeps the avatar and the flag and leaves the chip out.
        if (!narrow)
          Flexible(
            child: RoomAgencyBadge(
              room: roomEntity,
              background: agencyBadgeColor,
              borderColor: agencyBorderColor,
              radius: 20.r,
              iconSize: 20.w,
              maxWidth: 80.w,
              padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
              textStyle: context.bodySmall
                  .colorExt(ColorManager.onDark)
                  .size(11.sp),
            ),
          ),
      ],
    );
    });
  }
}

/// The one line of the strip at the bottom: the name at one side, how many are in the room at the other; the description under it when
/// the room has one.
class _BottomRowContent extends StatelessWidget {
  final RoomEntity roomEntity;

  const _BottomRowContent({required this.roomEntity});

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.center,
          children: [
            Expanded(
              child: TextWidget(
                roomEntity.name ?? '',
                key: const ValueKey('room_card_name'),
                style: context.bodyMedium
                    .colorExt(ColorManager.onDark)
                    .size(13.sp)
                    .copyWith(fontWeight: FontWeight.w700),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
            ),
            AppSpace.xs.wBox,
            KeyedSubtree(
              key: const ValueKey('room_card_people'),
              child: VisitorsCount(
                count: '${roomEntity.visitorsCount ?? 0}',
                isTop: true,
              ),
            ),
          ],
        ),
        RoomDescriptionText(
          room: roomEntity,
          style: context.bodySmall
              .colorExt(ColorManager.onDark)
              .size(10.sp),
        ),
      ],
    );
  }
}
