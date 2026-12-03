import 'package:general/src/features/room/presentation/room_card/room_card_widgets.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_badges.dart';
import 'package:general/src/features/room/presentation/home_rooms/enter_audio_room.dart';

/// Zujaji (NEXO) room card — full-bleed cover photo, rounded-xl, room-level
/// badge top-start, viewers chip top-end, live/party badge bottom-start, host
/// avatar + agency chip bottom-end, name + country flag underneath. Navigation
/// and tap-guard logic are byte-equivalent to [FlatRoomCard] — visuals only.
class GlassRoomCard extends StatelessWidget {
  final RoomEntity roomEntity;

  /// Opt-in decorative animated frame (the podium overhang).
  final bool isShowSVGA;

  /// 1-based position in the grid. Only the first three wear a frame, each
  /// its own; see [RoomCardSvgaRing].
  final int? rank;

  /// Overrides the default tap behaviour. When null, falls back to the
  /// audio-only default (ignores live rooms, enters audio rooms). The Live tab
  /// passes its own handler here to enter the live room.
  final VoidCallback? onTap;

  const GlassRoomCard({
    required this.roomEntity,
    this.onTap,
    this.isShowSVGA = false,
    this.rank,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    // 2-col grid: 10.w padding each side + 10.w crossAxisSpacing between columns.
    // Logical tile width drives the cover's ResizeImage decode target so the
    // cover decodes at ~tile size instead of full network resolution.
    final coverDecodeWidth = (ScreenUtil().screenWidth - 30.w) / 2;
    return MultiTapCard(
      onTap: () {
        if (onTap != null) {
          onTap!();
          return;
        }
        enterAudioRoom(context, roomEntity);
      },
      child: _wrapWithFrame(
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // Room Cover Image
            Expanded(
              child: ClipRRect(
                borderRadius: 16.radius,
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    // Cover — falls back to the host's avatar when the room has
                    // no cover, and to name initials as the last resort. Never
                    // the black app-logo placeholder.
                    ImageViewWidget(
                      url:
                          (roomEntity.cover ?? '').isNotEmpty
                              ? roomEntity.cover!
                              : roomEntity.ownerImage ?? '',
                      boxFit: BoxFit.cover,
                      width: coverDecodeWidth,
                      displayName: roomEntity.name ?? '',
                    ),

                    // Top-start: ROOM LEVEL badge (owner decision 2026-08-08).
                    // This corner used to hold the country-flag chip, which
                    // rendered as a grey person placeholder whenever the flag
                    // image failed — the owner wants the room's level here
                    // instead, matching FlatRoomCard's top-start level badge.
                    // Level 0 / missing / failed badge → default first-level
                    // pill, NEVER a grey placeholder.
                    PositionedDirectional(
                      top: 8.h,
                      start: 8.w,
                      child: RoomLevelBadge(
                        levelImage: roomEntity.roomLevelImage,
                        width: 34.w,
                        height: 22.h,
                        boxFit: BoxFit.contain,
                        fallback: const _DefaultLevelPill(),
                      ),
                    ),

                    // Top-end: viewers chip
                    PositionedDirectional(
                      top: 8.h,
                      end: 8.w,
                      child: Container(
                        padding: EdgeInsets.symmetric(
                          horizontal: 7.w,
                          vertical: 3.h,
                        ),
                        decoration: BoxDecoration(
                          color: ColorManager.black.withValues(alpha: 0.45),
                          borderRadius: 12.radius,
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(
                              Icons.remove_red_eye_outlined,
                              color: ColorManager.white,
                              size: 12.sp,
                            ),
                            3.wBox,
                            Text(
                              '${roomEntity.visitorsCount ?? 0}',
                              // Sits on a FIXED dark cover overlay — stays light
                              // regardless of the admin text palette.
                              style: TextStyle(
                                color: ColorManager.white,
                                fontSize: 11.sp,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),

                    // Lock/PK icons
                    PositionedDirectional(
                      top: 34.h,
                      end: 8.w,
                      child: RoomCardBadges(
                        isPassword: roomEntity.passwordStatus ?? false,
                        badges: roomEntity.badges,
                      ),
                    ),

                    // Bottom gradient (keeps the type badge legible)
                    Positioned(
                      bottom: 0,
                      left: 0,
                      right: 0,
                      child: Container(
                        height: 44.h,
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.only(
                            bottomLeft: Radius.circular(AppRadius.lg.r),
                            bottomRight: Radius.circular(AppRadius.lg.r),
                          ),
                          gradient: LinearGradient(
                            begin: Alignment.bottomCenter,
                            end: Alignment.topCenter,
                            colors: [
                              ColorManager.black.withValues(alpha: 0.55),
                              ColorManager.transparent,
                            ],
                          ),
                        ),
                      ),
                    ),

                    // Bottom-start: type badge pill
                    PositionedDirectional(
                      bottom: 8.h,
                      start: 8.w,
                      child: RoomStreamTypeBadge(
                        room: roomEntity,
                        gradientColors: HomeLooksColors.ctaRamp(),
                        fontSize: 10.sp,
                        iconSize: 11.sp,
                      ),
                    ),
                    // Bottom-end: host avatar + agency chip
                    PositionedDirectional(
                      bottom: 8.h,
                      end: 8.w,
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          if (RoomCardRules.showAgency(roomEntity)) ...[
                            RoomAgencyBadge(
                              room: roomEntity,
                              // Narrow on purpose: this row shares the bottom of
                              // a ~180pt tile with the live/party pill.
                              maxWidth: 36.w,
                              iconSize: 12.w,
                            ),
                            4.wBox,
                          ],
                          RoomOwnerAvatar(room: roomEntity, size: 22.w),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),

            6.hBox,

            // Room name + country flag
            Padding(
              padding: EdgeInsetsDirectional.only(start: HomeLooksSpace.two.w, end: HomeLooksSpace.two.w),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      roomEntity.name ?? '',
                      style: TextStyle(
                        color: ColorManager.textPrimary,
                        fontSize: 12.sp,
                        fontWeight: FontWeight.w600,
                      ),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  PlaceView('user.flag', args: {...roomEntity.countryFlagArgs, 'width': 18.0, 'height': 18.0, 'padStart': 4.w}),
                ],
              ),
            ),

            // Room intro / description
            if (RoomCardRules.showDescription(roomEntity))
              Padding(
                padding: EdgeInsetsDirectional.only(start: HomeLooksSpace.two.w, end: HomeLooksSpace.two.w),
                child: RoomDescriptionText(
                  room: roomEntity,
                  style: TextStyle(
                    color: ColorManager.secondaryText,
                    fontSize: 10.sp,
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// The decorative animated frame is an opt-in per call site; when it is off
  /// this adds no Stack at all.
  Widget _wrapWithFrame(Widget card) {
    if (!isShowSVGA) return card;
    return Stack(
      clipBehavior: Clip.none,
      children: [card, RoomCardSvgaRing(place: rank)],
    );
  }
}

/// Zujaji's empty state for the room-level badge: a level-0 room, a missing
/// badge or a failed download all land here — never a grey person placeholder.
/// The other three themes render nothing instead; [RoomLevelBadge] owns the
/// shared rule that a FAILED image is treated exactly like a missing one.
class _DefaultLevelPill extends StatelessWidget {
  const _DefaultLevelPill();

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.seven.w, vertical: HomeLooksSpace.three.h),
      decoration: BoxDecoration(
        gradient: LinearGradient(colors: HomeLooksColors.ctaRamp()),
        borderRadius: 12.radius,
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(
            Icons.workspace_premium_rounded,
            color: ColorManager.white,
            size: 11.sp,
          ),
          2.wBox,
          Text(
            HomeLooksStrings.lv1Label.tr(),
            // Sits on the FIXED pink CTA gradient — stays light regardless of
            // the admin text palette.
            style: TextStyle(
              color: ColorManager.white,
              fontSize: 10.sp,
              fontWeight: FontWeight.w700,
            ),
          ),
        ],
      ),
    );
  }
}
