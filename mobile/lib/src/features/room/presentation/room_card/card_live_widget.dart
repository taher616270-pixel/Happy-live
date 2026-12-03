import 'package:general/src/components/id_look/decorated_id_view.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/widgets/public_id/public_id_view.dart';
import 'package:general/src/components/utd_stream/reversible_auto_scroll_list_widget.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_badges.dart';
import 'package:general/src/features/room/presentation/room_card/visitors_count.dart';

import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';

class CardLiveWidget extends StatelessWidget {
  final RoomEntity roomEntity;
  final int? index;
  final bool isGame, isFamily, isRoomSearch;
  final UserEntity? user;

  const CardLiveWidget({
    this.index,
    required this.roomEntity,
    this.isGame = false,
    this.isFamily = false,
    this.isRoomSearch = false,
    this.user,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: isFamily ? null : context.paddingSymmetric(horizontal: 10),
      padding: context.paddingSymmetric(horizontal: 5, vertical: 5),
      decoration: BoxDecoration(
        color: ColorManager.transparent,
        borderRadius: 5.radius,
      ),
      child: Row(
        children: [
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: ImageViewWidget(
              // Cover â†’ host avatar â†’ name initials; never the logo placeholder.
              url: (roomEntity.cover ?? '').isNotEmpty
                  ? roomEntity.cover!
                  : roomEntity.ownerImage ?? '',
              boxFit: BoxFit.cover,
              width: 80.w,
              height: 80.h,
              radius: 8.r,
              displayName: roomEntity.name ?? '',
            ),
          ),
          AppSpace.md.wBox,
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisAlignment: MainAxisAlignment.spaceAround,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: TextWidget(
                        roomEntity.name ?? '',
                        style: context.bodyLarge.w500
                            .colorExt(ColorManager.textPrimary),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                    AppSpace.md.wBox,
                    VisitorsCount(
                      color: ColorManager.textPrimary,
                      count: (roomEntity.visitorsCount ?? 0).toString(),
                      fontSize: AppText.minSize.sp,
                    ),
                  ],
                ),
                AppSpace.md.hBox,
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    ConstrainedBox(
                      constraints: BoxConstraints(
                        maxWidth: 220.w,
                        minWidth: 1.0.w,
                      ),
                      child: TextWidget(
                        roomEntity.roomDescription ?? '',
                        maxLines: 2,
                        style: context.bodyMedium
                            .colorExt(ColorManager.secondaryText),
                        overflow: TextOverflow.ellipsis,
                        textAlign: TextAlign.start,
                      ),
                    ),
                    if (roomEntity.roomLevelImage != "")
                      ImageViewWidget(
                        url: roomEntity.roomLevelImage ?? '',
                        boxFit: BoxFit.cover,
                        width: 40.w,
                        height: 40.h,
                      ),
                  ],
                ),
                AppSpace.xs.hBox,
                Row(
                  children: [
                    DecoratedIdView(animate: false, 
                      copyable: false,
                      color: isRoomSearch
                          ? user?.imageColorEntity?.color
                          : roomEntity.ownerImageColor?.color,
                      animation: isRoomSearch
                          ? user?.imageColorEntity?.animation
                          : roomEntity.ownerImageColor?.animation,
                      textStyle: context.bodyMedium.bold
                          .colorExt(
                            (isRoomSearch
                                    ? Methods.safeHexColor(
                                        user?.imageColorEntity?.color)
                                    : Methods.safeHexColor(
                                        roomEntity.ownerImageColor?.color)) ??
                                ColorManager.greyColor,
                          )
                          .copyWith(height: 0.1, fontSize: AppText.minSize.sp),
                      value: roomEntity.uidOwnerRoom ?? '',
                    ),
                    AppSpace.xs.wBox,
                    PlaceView('user.flag', args: {...roomEntity.countryFlagArgs, 'width': 25.w, 'height': 22.w, 'radius': 0.0}),
                    AppSpace.xs.wBox,
                    if ((roomEntity.achievementImages ?? []).isNotEmpty)
                      Expanded(
                        child: ConstrainedBox(
                          constraints: BoxConstraints(
                            minWidth: 1.0.w,
                            maxHeight: 25.h,
                            minHeight: 20.h,
                          ),
                          child: ReversibleAutoScrollListWidget(
                            items: roomEntity.achievementImages ?? [],
                          ),
                        ),
                      ),
                    AppSpace.xs.wBox,
                    const Spacer(),
                    RoomCardBadges(
                      isPassword: roomEntity.passwordStatus ?? false,
                      badges: roomEntity.badges,
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
