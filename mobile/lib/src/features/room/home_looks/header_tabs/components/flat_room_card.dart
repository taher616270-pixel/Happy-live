import 'package:general/src/features/room/presentation/room_card/room_card_widgets.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_badges.dart';
import 'package:general/src/features/room/presentation/home_rooms/enter_audio_room.dart';

class FlatRoomCard extends StatelessWidget {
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

  const FlatRoomCard({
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
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            // Room Cover Image
            Expanded(
              child: ClipRRect(
                borderRadius: 10.radius,
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    // Cover — falls back to the host's avatar when the room has
                    // no cover (most lives: the broadcast row never had one set),
                    // and to name initials as the last resort. Never the black
                    // app-logo placeholder (owner report 2026-06-11).
                    ImageViewWidget(
                      url:
                          (roomEntity.cover ?? '').isNotEmpty
                              ? roomEntity.cover!
                              : roomEntity.ownerImage ?? '',
                      boxFit: BoxFit.cover,
                      width: coverDecodeWidth,
                      displayName: roomEntity.name ?? '',
                    ),

                    // Top-right: Visitors + Signal bars
                    PositionedDirectional(
                      top: 8.h,
                      end: 8.w,
                      child: Container(
                        padding: context.paddingSymmetric(
                          horizontal: 6,
                          vertical: 2,
                        ),
                        decoration: BoxDecoration(
                          color: ColorManager.black.withValues(alpha: 0.45),
                          borderRadius: 12.radius,
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              '${roomEntity.visitorsCount ?? 0}',
                              // Sits on a FIXED dark cover overlay — stays light so
                              // it never turns invisible under a light panel text
                              // palette (onDark is intentionally not admin-driven).
                              style: TextStyle(
                                color: ColorManager.onDark,
                                fontSize: 11.sp,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                            3.wBox,
                            // Signal bars icon
                            Icon(
                              Icons.signal_cellular_alt,
                              color: AppRole.signal,
                              size: 14.sp,
                            ),
                          ],
                        ),
                      ),
                    ),

                    // Top-start: Room level badge
                    PositionedDirectional(
                      top: 8.h,
                      start: 8.w,
                      child: RoomLevelBadge(
                        levelImage: roomEntity.roomLevelImage,
                        width: 28.w,
                        height: 28.h,
                      ),
                    ),

                    // Lock/PK icons
                    PositionedDirectional(
                      top: 35.h,
                      end: 8.w,
                      child: RoomCardBadges(
                        isPassword: roomEntity.passwordStatus ?? false,
                        badges: roomEntity.badges,
                      ),
                    ),

                    // Bottom-end: Live/Party badge
                    PositionedDirectional(
                      bottom: 8.h,
                      end: 8.w,
                      child: RoomStreamTypeBadge(
                        room: roomEntity,
                        background: ColorManager.primary,
                        useEmoji: true,
                        padding: context.paddingSymmetric(
                          horizontal: 8,
                          vertical: 3,
                        ),
                        fontSize: 10.sp,
                      ),
                    ),

                    // Bottom gradient
                    Positioned(
                      bottom: 0,
                      left: 0,
                      right: 0,
                      child: Container(
                        height: 40.h,
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.only(
                            bottomLeft: Radius.circular(HomeLooksRadius.ten.r),
                            bottomRight: Radius.circular(HomeLooksRadius.ten.r),
                          ),
                          gradient: LinearGradient(
                            begin: Alignment.bottomCenter,
                            end: Alignment.topCenter,
                            colors: [
                              ColorManager.black.withValues(alpha: 0.5),
                              ColorManager.transparent,
                            ],
                          ),
                        ),
                      ),
                    ),

                    // Bottom-start: host avatar + agency chip
                    PositionedDirectional(
                      bottom: 8.h,
                      start: 8.w,
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          RoomOwnerAvatar(room: roomEntity, size: 22.w),
                          if (RoomCardRules.showAgency(roomEntity)) ...[
                            4.wBox,
                            RoomAgencyBadge(
                              room: roomEntity,
                              // Narrow on purpose: this row shares the bottom of
                              // a ~180pt tile with the live/party pill.
                              maxWidth: 40.w,
                              iconSize: 12.w,
                            ),
                          ],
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
              padding: context.paddingSymmetric(horizontal: 2),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  Expanded(
                    child: Text(
                      roomEntity.name ?? '',
                      style: TextStyle(
                        color: ColorManager.textPrimary,
                        fontSize: 12.sp,
                        fontWeight: FontWeight.w500,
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
                padding: context.paddingSymmetric(horizontal: 2),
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
