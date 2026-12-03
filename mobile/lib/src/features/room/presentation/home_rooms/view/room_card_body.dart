import 'package:general/src/features/animated_media/animated_kind.dart';
import 'package:general/src/components/value_format/value_format.dart';
import 'package:general/src/components/utd_stream/room_cover_placeholder.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_widgets.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/features/auth/auth.dart';
import 'dart:async';
import 'dart:io';

import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/home_actions_row.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_badges.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/presentation/room_card/visitors_count.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/user_search/user_search.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/new_room_card_widget.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/room_card_body.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/top_three_room_body.dart';

// NEW THEME
/// Default-theme room card. Public so the cross-theme parity test can mount
/// the same card the home page mounts.
class RoomCardBody extends StatelessWidget {
  const RoomCardBody({
    super.key,
    required this.data,
    this.isLoading = false,
    this.isShowSVGA = false,
    this.rank,
  });

  final RoomEntity data;
  final bool isLoading;
  final bool isShowSVGA;

  /// 1-based podium position. Null, or anything past third, wears no frame.
  final int? rank;

  @override
  Widget build(BuildContext context) {
    // Cache dimension calculations
    final topPosition = isShowSVGA ? 20.h : 5.h;
    final sidePosition = isShowSVGA ? 12.w : 5.w;
    final startPadding = isShowSVGA ? 12.5 : 7.5;

    return Stack(
      clipBehavior: Clip.none,
      children: [
        MultiTapCard(
          onTap: () {
            if (isLoading) {
              Places.call('room.enter', {'context': context, 'room': data, 'isLive': false});
            }
          },
          child: ClipRRect(
            borderRadius: 8.radius,
            child: Stack(
              alignment: AlignmentDirectional.bottomCenter,
              clipBehavior: Clip.none,
              children: [
                Positioned.fill(
                  child: ImageViewWidget(
                    url: data.cover ?? "",
                    boxFit: BoxFit.cover,
                    displayName: data.name ?? '',
                    fallbackBuilder: RoomCoverPlaceholder.fallback,
                  ),
                ),
                PositionedDirectional(
                  top: topPosition,
                  end: 5.w,
                  child: RoomCardBadges(
                    isPassword: data.passwordStatus ?? false,
                    badges: data.badges,
                  ),
                ),
                PositionedDirectional(
                  top: isShowSVGA ? 20.h : 10.h,
                  start: sidePosition,
                  // Stacked, not side by side: the lock / PK / lucky-box row
                  // owns the opposite corner of the same line.
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      // The country flag, the host and the agency: at the top, so the strip at the bottom keeps the name and the count
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          if (RoomCardRules.showFlag(rank: rank, isShowSVGA: isShowSVGA)) PlaceView('user.flag', args: {...data.countryFlagArgs, 'width': 25.0, 'height': 18.0, 'padEnd': 5.0}),
                          RoomOwnerAvatar(room: data, size: 24.h),
                          if (RoomCardRules.showAgency(data)) ...[
                            AppSpace.xs.wBox,
                            RoomAgencyBadge(room: data, maxWidth: 55.w),
                          ],
                        ],
                      ),
                      AppSpace.xs.hBox,
                      RoomLevelBadge(
                        levelImage: data.roomLevelImage,
                        width: 30.w,
                        height: 30.h,
                      ),
                      if (RoomCardRules.hasLevelImage(data)) AppSpace.xs.hBox,
                      RoomStreamTypeBadge(room: data),
                    ],
                  ),
                ),
                Align(
                  alignment: AlignmentDirectional.bottomCenter,
                  child: SizedBox(
                    width: double.infinity,
                    child: RoomCardScrim(
                    padding: context.paddingOnly(start: startPadding, end: 3.5, bottom: 4),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: TextWidget(
                                key: const ValueKey('room_card_name'),
                                capitalizeFirstLetter(
                                  data.name ?? "",
                                ),
                                style: context.bodyMedium.colorExt(
                                  ColorManager.onDark,
                                ),
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                            AppSpace.xs.wBox,
                            VisitorsCount(
                              key: const ValueKey('room_card_people'),
                              count: (data.visitorsCount ?? 0).toString(),
                              isTop: true,
                              icon: RoomAssets.icHomeItemAudio,
                            ),
                          ],
                        ),
                        RoomDescriptionText(
                          room: data,
                          style: context.bodySmall.colorExt(
                            ColorManager.onDark,
                          ),
                        ),
                      ],
                    ),
                  ),
                  ),
                ),
              ],
            ),
          ),
        ),
        // Same overhang as [RoomCardSvgaRing]; kept inline here because this
        // file is a `part` of home_page.dart and that library still owns the
        // show_svga import.
        if (isShowSVGA)
          Positioned(
            top: -15.h,
            right: -10.w,
            left: -10.w,
            bottom: -15.h,
            child: RepaintBoundary(
              child: SizedBox(
                height: ScreenUtil().screenWidth,
                width: ScreenUtil().screenWidth,
                // The second copy of the same defect: this one hardcoded
                // grid1, so the default home's first grid put the first-place
                // frame on every card in it. Same rank rule as
                // [RoomCardSvgaRing], read from the one place that owns it.
                child: AnimatedAsset(kind: AnimatedKind.svgaPlayer, request: AnimatedAssetRequest(
                  assetPath: RoomCardSvgaRing.assetForPlace(rank) ??
                      RoomAssets.grid1,
                  fit: BoxFit.fill,
                  pauseWhenHidden: true,
                )),
              ),
            ),
          ),
      ],
    );
  }
}
