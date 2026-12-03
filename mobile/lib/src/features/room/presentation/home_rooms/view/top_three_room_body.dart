import 'package:general/src/features/animated_media/animated_kind.dart';
import 'package:general/src/components/utd_stream/room_cover_placeholder.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_badges.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_rules.dart';
import 'package:general/src/features/room/room_slots.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_medals.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_scrim.dart';
import 'package:general/src/features/room/presentation/room_card/visitors_count.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

class TopThreeRoomBody extends StatelessWidget {
  const TopThreeRoomBody({super.key, required this.rooms});

  final List<RoomEntity> rooms;

  @override
  Widget build(BuildContext context) {
    final screenHeight = ScreenUtil().screenHeight;

    // Early return if no rooms
    if (rooms.isEmpty) {
      return SizedBox(height: screenHeight * 0.320);
    }

    return BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
      bloc: di<FetchUserDataBloc>(),
      buildWhen: (previous, current) => previous.reqState != current.reqState,
      builder: (context, state) {
        return TopThreeLayout(rooms: rooms, isLoaded: state.reqState == RequestState.loaded);
      },
    );
  }
}

/// The three rooms at the top: the first big, the second and third stacked beside it.
class TopThreeLayout extends StatelessWidget {
  const TopThreeLayout({super.key, required this.rooms, required this.isLoaded});

  final List<RoomEntity> rooms;
  final bool isLoaded;

  @override
  Widget build(BuildContext context) {
    final screenHeight = ScreenUtil().screenHeight;
    final screenWidth = ScreenUtil().screenWidth;
    final room1 = rooms.length > 1 ? rooms[1] : null;
    final room2 = rooms.length > 2 ? rooms[2] : null;

    return Container(
      height: screenHeight * 0.320,
      padding: context.paddingSymmetric(horizontal: 5),
      child: Row(
        children: [
          Expanded(
            child: TopThreeRoomCard(room: rooms[0], place: 1, isLoaded: isLoaded),
          ),
          SizedBox(
            height: screenHeight * 0.300,
            width: screenWidth * 0.33,
            child: Column(
              children: [
                if (room1 != null) Expanded(child: TopThreeRoomCard(room: room1, place: 2, isLoaded: isLoaded)),
                room2 != null ? Expanded(child: TopThreeRoomCard(room: room2, place: 3, isLoaded: isLoaded)) : 120.hBox,
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// One of the three rooms at the top of the home: the big first place, or the second or third beside it. Over the picture, from the bottom:
/// the name and how many are in the room on a small strip of scrim one line tall (so they read on a pale picture), and from the top, under
/// the frame's TOP ribbon, the room's level and the lock / PK badges (no country flag on a podium card); none of them sits on another.
class TopThreeRoomCard extends StatelessWidget {
  const TopThreeRoomCard({super.key, required this.room, required this.place, required this.isLoaded});

  final RoomEntity room;

  /// 1, 2 or 3: which picture and which frame.
  final int place;
  final bool isLoaded;

  bool get _big => place == 1;

  bool get _hasBadges => RoomCardRules.showLockPk(room);

  /// The first line under the ribbon of the frame the place wears.
  double get _ribbon => _big ? 44.h : 36.h;

  String get _ring => switch (place) {
        1 => RoomAssets.grid1,
        2 => RoomAssets.grid2,
        _ => RoomAssets.grid3,
      };

  @override
  Widget build(BuildContext context) {
    final screenWidth = ScreenUtil().screenWidth;
    final inset = _big ? 22.w : 12.w;
    final achievements = room.achievementImages;

    return RepaintBoundary(
      child: MultiTapCard(
        onTap: () {
          if (isLoaded) {
            Places.call('room.enter', {'context': context, 'room': room, 'isLive': room.streamType == "live"});
          }
        },
        child: Stack(
          alignment: AlignmentDirectional.center,
          children: [
            ImageViewWidget(
              url: room.cover ?? '',
              boxFit: BoxFit.fill,
              width: screenWidth * (_big ? 0.570 : 0.30),
              height: screenWidth * (_big ? 0.580 : 0.28),
              displayName: room.name ?? '',
              fallbackBuilder: RoomCoverPlaceholder.fallback,
            ),
            PositionedDirectional(
              start: inset,
              end: inset,
              bottom: _big ? 22.h : 10.h,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  // The medals: their own row right above the name, on no background, so the dark strip below is as tall as it is without them.
                  if (achievements?.isNotEmpty == true)
                    Padding(
                      padding: EdgeInsetsDirectional.only(start: AppSpace.sm.w, end: AppSpace.sm.w),
                      child: RoomCardMedals(items: achievements!),
                    ),
                  RoomCardScrim(
                    padding: EdgeInsetsDirectional.only(start: AppSpace.sm.w, end: AppSpace.sm.w, bottom: AppSpace.xs.h),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: TextWidget(
                                room.name ?? '',
                                key: ValueKey('top_three_name_$place'),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: _big
                                    ? context.bodyLarge.colorExt(ColorManager.onDark)
                                    : context.bodyLarge.size(12.5).colorExt(ColorManager.onDark),
                              ),
                            ),
                            AppSpace.xs.wBox,
                            VisitorsCount(
                              key: ValueKey('top_three_people_$place'),
                              count: room.visitorsCount.toString(),
                              isTop: true,
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            RepaintBoundary(
              child: SizedBox(
                height: screenWidth,
                width: screenWidth,
                child: AnimatedAsset(kind: AnimatedKind.svgaPlayer, request: AnimatedAssetRequest(
                  assetPath: _ring,
                  fit: BoxFit.fill,
                  pauseWhenHidden: true,
                )),
              ),
            ),
            // Under the frame's TOP ribbon, one column: the room's level, then the lock / PK / lucky-box
            // badges under them. One column, so nothing in it can sit on another whatever the badges are.
            PositionedDirectional(
              top: _ribbon,
              end: _big ? 25.w : 14.w,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  if ((room.roomLevelImage ?? '') != '')
                    ImageViewWidget(
                      url: room.roomLevelImage ?? '',
                      boxFit: BoxFit.cover,
                      width: _big ? 30.w : 22.w,
                      height: _big ? 30.h : 22.h,
                    ),
                  if (_hasBadges) ...[
                    if ((room.roomLevelImage ?? '') != '') AppSpace.xs.hBox,
                    RoomCardBadges(
                      key: ValueKey('top_three_badges_$place'),
                      isPassword: room.passwordStatus ?? false,
                      badges: room.badges,
                    ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
