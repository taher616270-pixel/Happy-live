part of '../rank_room_page.dart';

class ItemRankTopThree extends StatelessWidget {
  final RoomTopUser? userEntity;
  final String frameImage;
  final bool isUpper;
  final bool? isRoom;
  final bool? isCharm;
  final bool? isWealth;
  final bool? isRoomRank;
  final bool? isCp;

  const ItemRankTopThree({
    this.userEntity,
    required this.frameImage,
    this.isUpper = false,
    this.isRoom,
    this.isCharm,
    this.isWealth,
    this.isRoomRank,
    this.isCp,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    // The whole column is the tap target: the name/standing under the
    // frame sit outside the picture stack, and tapping them did nothing.
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () {
        if (userEntity != null && userEntity?.userId != 0) {
          showRoomProfileCard(context, '${userEntity?.userId}');
        }
      },
      child: Stack(
      alignment: Alignment.topCenter,
      children: [
        GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: () {
            if (userEntity != null && userEntity?.userId != 0) {
              showRoomProfileCard(context, '${userEntity?.userId}');
            }
          },
          child: Stack(
            alignment: AlignmentDirectional.center,
            children: [
              UserImage(
                key: ValueKey('${userEntity?.userId}'),
                image: '${userEntity?.avatar}',
                displayName: userEntity?.name ?? '',
                imageSize: isUpper ? 65.h : 60.h,
                borderRadius: 30.radius,
                overlaySize: 110.w,
                isAsset: true,
                boxFit: BoxFit.cover,
              ),
              IgnorePointer(
                child: ShowSVGA(
                svgaAssetPath: frameImage,
                height: isUpper ? 160.h : 100,
                width: isUpper ? 320.w : 130.w,
                fit: BoxFit.fill,
                ),
              ),
            ],
          ),
        ),
        IgnorePointer(
          child: Container(
          width: 170.w,
          margin: context.paddingSymmetric(horizontal: 3),
          padding: context.paddingSymmetric(horizontal: 7),
          clipBehavior: Clip.none,
          child: Column(
            mainAxisAlignment: MainAxisAlignment.start,
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              isUpper ? 130.hBox : 105.hBox,
              SizedBox(
                width: 270.w,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [
                    GradientNameText(
                        shimmer: (userEntity?.colorName ?? '').isNotEmpty,
                        width: 130.w,
                        text: userEntity?.name ?? '',
                        // كان ناقص: int.parse خام على لون اسم الـVIP —
                        // FormatException بيكسر قائمة توب ٣ في الغرفة. النسخة
                        // الشقيقة في games/presentation/ranking اتصلحت بالفعل
                        // بـsafeHexColor (شوف user_info_rank_widget.dart:217).
                        color: Methods.safeHexColor(userEntity?.colorName) ??
                            ColorManager.black,
                        mainAxisAlignment: MainAxisAlignment.center,
                        textAlign: TextAlign.center,
                        textStyle: context.bodyMedium
                            .size(14)
                            .colorExt(
                                Methods.safeHexColor(userEntity?.colorName) ??
                                    ColorManager.white)
                            .w500),
                    RoomTopStandingLabel(
                      standing: userEntity?.standing ?? const RoomTopStanding(),
                      centered: true,
                      color: PinnedColors.textPrimary,
                      textStyle: context.bodyMedium.w500,
                      unitIcon: isWealth == true
                          ? PlaceWidget('wallet.coin_icon', args: {'height': 20.h, 'width': 20.w, 'fallbackAsset': RoomAssets.coinIcon})
                          : PlaceWidget('wallet.coin_icon', args: {'kind': 'diamondIcon', 'height': 20.h, 'width': 17.w}),
                    ),
                  ],
                ),
              ),
            ],
          ),
          ),
        ),
      ],
      ),
    );
  }
}
