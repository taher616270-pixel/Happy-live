part of 'package:general/src/features/room/presentation/component/room_header/rank_room/view/rank_room_page.dart';

/// The reader's own bar, pinned to the bottom of the room board.
///
/// It used to read "NO <your total> 🔥" — a figure with nothing to do. It now
/// reads as a position and, when there is someone to catch, how far: the one
/// number on this screen that answers "what do I do next".
class _UserProfileBody extends StatelessWidget {
  final RoomTopStanding standing;
  final int index;
  final int? userId;
  const _UserProfileBody(
      {required this.standing, required this.index, this.userId});

  @override
  Widget build(BuildContext context) {

    // Same profile card as every other row on this board; the bar had
    // no tap handler at all, so tapping yourself did nothing.
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () {
        final id = userId ?? MyDataModel.getInstance().id ?? 0;
        if (id > 0) showRoomProfileCard(context, '$id');
      },
      child: Container(
      height: 80.h,
      padding: context.paddingSymmetric(horizontal: 20),
      decoration:  BoxDecoration(
        borderRadius: BorderRadius.only(
          topRight: 20.radiusCircular,
          topLeft: 20.radiusCircular,
        ),
        color: RoomColors.userContainer
      ),
      child: Row(
        children: [
          TextWidget(
            RoomStrings.noLabel,
            style: context.bodyMedium.bold.colorExt(PinnedColors.textPrimary),
          ),
          AppSpace.xs.wBox,
          if (standing.isRanked)
            TextWidget(
              '${standing.rank}',
              isTranslate: false,
              style: context.bodyMedium.bold
                  .colorExt(PinnedColors.textPrimary),
            ),
          AppSpace.sm.wBox,
          UserImage(
            borderRadius: 20.radius,
            displayName: MyDataModel.getInstance().name ?? '',
            image: MyDataModel.getInstance().profile?.image ?? '',imageSize: 40,),
          AppSpace.md.wBox,
          ConstrainedBox(
            constraints: BoxConstraints(maxWidth: 140.w,minWidth: 5.w),
            child: TextWidget(
              MyDataModel.getInstance().name ?? '',
              style: context.bodyMedium.bold.copyWith(
                color: ColorManager.white
              ),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
          Expanded(
            child: Align(
              alignment: AlignmentDirectional.centerEnd,
              child: RoomTopStandingLabel(
                standing: standing,
                color: ColorManager.white,
                textStyle: context.bodyMedium,
                unitIcon: index == 0
                    ? PlaceWidget('wallet.coin_icon', args: {'height': 18.h, 'width': 18.w, 'fallbackAsset': RoomAssets.coinIcon})
                    : PlaceWidget('wallet.coin_icon', args: {'kind': 'diamondIcon', 'height': 18.h, 'width': 18.w}),
              ),
            ),
          ),
        ],
      ),
      ),
    );
  }
}
