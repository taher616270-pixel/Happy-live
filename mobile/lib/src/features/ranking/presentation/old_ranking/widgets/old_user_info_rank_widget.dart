part of '../old_rank_screen.dart';

class OldUserInfoRankWidget extends StatelessWidget {
  final UserTopEntity? userTopEntity;
  final void Function()? onTap;
  final int index;
  final bool? isWealth;
  final bool? isCharm;

  const OldUserInfoRankWidget({
    this.onTap,
    required this.userTopEntity,
    super.key,
    required this.index,
    this.isWealth,
    this.isCharm,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      borderRadius: AppRadius.sm.radius,
      onTap:
          onTap ??
          () {
            Methods().userProfileNavigator(
              context: context,
              userId: '${userTopEntity?.userId}',
            );
          },
      child: Container(
        padding: context.paddingSymmetric(horizontal: AppSpace.sm, vertical: AppSpace.sm),
        margin: context.paddingOnly(bottom: AppSpace.sm),
        decoration: BoxDecoration(borderRadius: AppRadius.sm.radius),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.center,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            TextWidget(
              '${userTopEntity?.standing.rank ?? index}',
              style: context.bodyMedium.w700.colorExt(
                RankingColors.oldRowNumber,
              ),
            ),
            AppSpace.sm.wBox,
            UserImage(
              boxFit: BoxFit.cover,
              image: userTopEntity?.avatar ?? "",
              displayName: userTopEntity?.name ?? '',
              imageSize: 55,
            ),
            AppSpace.lg.wBox,
            // One share to the name and its badges, two to the figure. The
            // trailing slot carries a labelled sentence now, not a bare
            // number: at an even split the label came out as "...To reach the"
            // on a 390pt handset, and a label that ellipsizes is not a label.
            // The name can afford it - the avatar and the position identify
            // the row on their own.
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  GradientNameText(
                    shimmer: (userTopEntity?.colorName ?? '').isNotEmpty,
                    width: 150.w,
                    text: '${userTopEntity?.name}',
                    color: _getColor(userTopEntity?.colorName),
                    mainAxisAlignment: MainAxisAlignment.center,
                    textAlign: TextAlign.center,
                    textStyle: AppText.body(context).bold
                        .colorExt(_getColor(userTopEntity?.colorName))
                        .copyWith(overflow: TextOverflow.ellipsis),
                  ),
                  AppSpace.xs.hBox,
                  SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        PlaceView(
                          'levels.badge',
                          args: {'image': userTopEntity?.receiverImage},
                        ),
                        AppSpace.xs.wBox,
                        PlaceView(
                          'levels.badge',
                          args: {'image': userTopEntity?.senderImage},
                        ),
                        AppSpace.xs.wBox,
                        if (userTopEntity?.extras.text('vip_level_img') !=
                                null &&
                            userTopEntity?.extras.text('vip_level_img') != '')
                          PlaceView(
                            'vip.badge',
                            args: rankVipBadgeArgs(userTopEntity?.extras, 25.h),
                          ),
                        AppSpace.xs.wBox,
                        if ((userTopEntity?.dataAchievement ?? []).isNotEmpty)
                          Row(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: List.generate(
                              (userTopEntity?.dataAchievement ?? []).length,
                              (index) {
                                return Padding(
                                  padding: context.paddingSymmetric(
                                    horizontal: AppSpace.xs,
                                  ),
                                  child:
                                      (userTopEntity
                                                      ?.dataAchievement?[index]
                                                      .image ??
                                                  '')
                                              .contains('.svga')
                                          ? AnimatedAsset.auto(
                                            url:
                                                userTopEntity
                                                    ?.dataAchievement?[index]
                                                    .image ??
                                                '',
                                            height: 25.h,
                                            width: 25.w,
                                            muted: true,
                                          )
                                          : ImageViewWidget(
                                            url:
                                                userTopEntity
                                                    ?.dataAchievement?[index]
                                                    .image ??
                                                '',
                                            height: 25.h,
                                            width: 25.w,
                                          ),
                                );
                              },
                            ),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            AppSpace.xs.wBox,
            Expanded(
              flex: 2,
              child: Align(
                alignment: AlignmentDirectional.centerEnd,
                child: RankStandingWidget(
                  standing: userTopEntity?.standing ?? const RankStanding(),
                  // Same rule as the other skin: the step is not painted in the
                  // board's accent. The sheet is white, so the step is black on it.
                  gapColor: RankingColors.oldStandingStep,
                  color: RankingColors.oldStanding,
                  unitIcon:
                      isWealth == true
                          ? ImageWidget(
                            height: 20.h,
                            width: 20.w,
                            image: RankingAssets.rankWealthIcon,
                          )
                          : isCharm == true
                          ? ImageWidget(
                            height: 20.h,
                            width: 17.w,
                            image: RankingAssets.rankHeartIcon,
                          )
                          : RankGamesMark(height: 22.h, width: 19.w),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Color _getColor(String? colorName) {
    return Methods.safeHexColor(colorName) ?? AppRole.coverBlack;
  }
}
