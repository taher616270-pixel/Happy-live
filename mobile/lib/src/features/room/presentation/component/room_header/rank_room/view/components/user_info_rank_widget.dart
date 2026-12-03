part of '../rank_room_page.dart';

class UserInfoRankWidget extends StatelessWidget {
  final RoomTopUser? userTopEntity;
  final void Function()? onTap;
  final int index;
  final bool? isSender;
  final bool? isWealth;
  final bool? isCharm;
  final bool? isRoom;

  const UserInfoRankWidget({
    this.onTap,
    required this.userTopEntity,
    super.key,
    required this.index,
    required this.isSender,
    required this.isRoom,
    this.isWealth,
    this.isCharm,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      borderRadius: 5.radius,
      onTap: onTap ??
          () {
            Methods().userProfileNavigator(
              context: context,
              userId: '${userTopEntity?.userId}',
            );
          },
      child: Container(
        padding: context.paddingSymmetric(horizontal: 5, vertical: 5),
        margin: context.paddingOnly(
          bottom: 6.0,
        ),
        decoration: BoxDecoration(
            //color: ColorManager.white.withValues(alpha:0.15),
            borderRadius: 5.radius),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.center,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            TextWidget(
              '${userTopEntity?.standing.rank ?? index}',
              textAlign: TextAlign.center,
              style: context.bodyMedium.w700.colorExt(PinnedColors.textPrimary),
            ),

            AppSpace.sm.wBox,
            UserImage(
              boxFit: BoxFit.cover,
              image: userTopEntity?.avatar ?? "",
              displayName: userTopEntity?.name ?? "",
              imageSize: 44,
              borderRadius: isRoom == true ? 50.radius : null,
            ),
            AppSpace.lg.wBox,
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  GradientNameText(
                    shimmer: (userTopEntity?.colorName ?? '').isNotEmpty,
                    width: 150.w,
                    text: '${userTopEntity?.name}',
                    // كان ناقص: int.parse خام على لون اسم الـVIP —
                    // FormatException بيكسر قائمة ترتيب الغرفة. النسخة الشقيقة
                    // في games/presentation/ranking اتصلحت بالفعل بـsafeHexColor.
                    color: Methods.safeHexColor(userTopEntity?.colorName) ??
                        ColorManager.white,
                    mainAxisAlignment: MainAxisAlignment.center,
                    textAlign: TextAlign.center,
                    textStyle: TextStyle(
                      fontWeight: FontWeight.bold,
                      overflow: TextOverflow.ellipsis,
                      color: Methods.safeHexColor(userTopEntity?.colorName) ??
                          ColorManager.white,
                      fontSize: AppText.preview(context).fontSize!,
                    ),
                  ),
                  // IntrinsicHeight(
                  //   child: Row(
                  //     children: [
                  //       SizedBox(
                  //         width: 150.w,
                  //         child: TextWidget(
                  //           userTopEntity?.name ?? "",
                  //           style: context.bodyMedium.bold,
                  //           overflow: TextOverflow.ellipsis,
                  //           maxLines: 1,
                  //         ),
                  //       ),
                  //       // GenderWidget(age: userTopEntity.,
                  //       //     gender: userTopEntity?.gender??''=='female'??0:1)
                  //     ],
                  //   ),
                  // ),
                  AppSpace.xs.hBox,
                  if (isRoom != true)
                    SingleChildScrollView(
                      scrollDirection: Axis.horizontal,
                      child: Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          // if ((userTopEntity?.flag ?? '') != '')
                          //   CountryIcon(country: userTopEntity!.flag!),
                          // 5.wBox,
                          PlateImage(
                            //level: userTopEntity?.senderLevel ?? 0,
                            image: userTopEntity?.receiverImage,
                            isComment: true,
                            // height: 13.h,
                            // width: 30.w,
                          ),
                          AppSpace.xs.wBox,
                          PlateImage(
                            //level: userTopEntity?.senderLevel ?? 0,
                            image: userTopEntity?.senderImage,
                            isComment: true,
                            // height: 12.h,
                            // width: 30.w,
                          ),
                          AppSpace.xs.wBox,
                          if (userTopEntity?.extras.text('vip_level_img') != null &&
                              userTopEntity?.extras.text('vip_level_img') != '')
                            // the plate the server sent, fitted by its shape (`vip_aspect`, width / height) and never stretched; no shape = the badge's own 3:1
                            PlaceView('vip.badge', args: roomRankVipBadgeArgs(userTopEntity?.extras, 25.h)),
                          AppSpace.xs.wBox,
                          if ((userTopEntity?.dataAchievement ?? []).isNotEmpty)
                            Row(
                              mainAxisAlignment: MainAxisAlignment.center,
                              children: List.generate(
                                  (userTopEntity?.dataAchievement ?? []).length,
                                  (index) {
                                return Padding(
                                  padding:
                                      context.paddingSymmetric(horizontal: 2),
                                  child: (userTopEntity?.dataAchievement?[index]
                                                  .image ??
                                              '')
                                          .contains('.svga')
                                      ? AnimatedAsset.auto(
                                          url: userTopEntity
                                                  ?.dataAchievement?[index]
                                                  .image ??
                                              '',
                                          height: 25.h,
                                          width: 25.w,
                                          muted: true,
                                        )
                                      : ImageViewWidget(
                                          //level: userTopEntity?.senderLevel ?? 0,
                                          url: userTopEntity
                                                  ?.dataAchievement?[index]
                                                  .image ??
                                              '',
                                          height: 25.h,
                                          width: 25.w,
                                        ),
                                );
                              }),
                            ),
                        ],
                      ),
                    ),
                ],
              ),
            ),
            AppSpace.xs.wBox,
            // The flame decorated a number that told everyone in the room what
            // everyone else had spent. Both are gone; what stays is the one
            // line the reader can act on, and it carries an upward arrow.
            RoomTopStandingLabel(
              standing: userTopEntity?.standing ?? const RoomTopStanding(),
              color: isRoom == true
                  ? ColorManager.amberAccent
                  : isWealth == true
                      ? ColorManager.amberAccent
                      : ColorManager.redIcons,
              unitIcon: isWealth == true
                  ? PlaceWidget('wallet.coin_icon', args: {'height': 15.h, 'width': 15.w, 'fallbackAsset': RoomAssets.coinIcon})
                  : PlaceWidget('wallet.coin_icon', args: {'kind': 'diamondIcon', 'height': 15.h, 'width': 15.w}),
            ),
          ],
        ),
      ),
    );
  }
}
