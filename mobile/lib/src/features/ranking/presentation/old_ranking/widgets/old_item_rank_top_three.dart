part of '../old_rank_screen.dart';

class OldItemRankTopThree extends StatelessWidget {
  final UserTopEntity? userTopEntity;
  final String frameImage;
  final bool isUpper;
  final bool? isCharm;
  final bool? isWealth;
  final bool? isNeedSmallIcon;

  /// The board's own colour: the plate the name and the figure are written on, and what their ink is computed from.
  final Color plate;
  final bool? isCp;
  final void Function()? onTapImage;
  final bool isPhoto;
  final String? assetImage;

  const OldItemRankTopThree({
    this.userTopEntity,
    required this.frameImage,
    required this.isPhoto,
    required this.assetImage,
    required this.plate,
    this.isUpper = false,
    this.isCharm,
    this.isNeedSmallIcon = true,
    this.isWealth,
    this.isCp,
    this.onTapImage,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    return Stack(
      alignment: AlignmentDirectional.center,
      children: [
        GestureDetector(
          onTap:
              onTapImage ??
              () {
                if (userTopEntity != null && userTopEntity!.userId != 0) {
                  Methods().userProfileNavigator(
                    context: context,
                    userId: '${userTopEntity?.userId}',
                  );
                }
              },
          child: Stack(
            alignment: AlignmentDirectional.center,
            children: [
              UserImage(
                image: userTopEntity?.avatar ?? '',
                displayName: userTopEntity?.name ?? '',
                imageSize: isUpper ? 75.h : 65.h,
                overlaySize: 110.w,
                isAsset: true,
                boxFit: BoxFit.cover,
              ),
              AnimatedAsset(
                kind: _kSvgaPlayer,
                request: AnimatedAssetRequest(
                  assetPath: frameImage,
                  height: isUpper ? OldPodiumArt.firstPlacePicture.h : OldPodiumArt.otherPlacePicture,
                  width: isUpper ? 380.w : 200.w,
                  fit: BoxFit.fill,
                  isPhoto: isPhoto,
                  pngImg: assetImage,
                ),
              ),
            ],
          ),
        ),
        Container(
          width: 150.w,
          margin: context.paddingSymmetric(horizontal: OldPodiumArt.plateMargin),
          clipBehavior: Clip.none,
          child: Column(
            mainAxisAlignment: MainAxisAlignment.start,
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              isUpper ? OldPodiumArt.firstPlaceAboveName.hBox : OldPodiumArt.otherPlaceAboveName.hBox,
              SizedBox(
                width: 270.w,
                child: OldPodiumName(
                  userTopEntity: userTopEntity,
                  plate: plate,
                  isCharm: isCharm,
                  isWealth: isWealth,
                  isCp: isCp,
                  isNeedSmallIcon: isNeedSmallIcon,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// The name, the badges and the figure of one place of the previous skin's podium, written on a plate of the board's own colour ([plate]):
/// opaque under the text and soft at its edge, the glow the names used to sit on, now sized to the names. The ink is computed from that
/// colour, so the text reads on whatever picture is behind it and in whichever identity sets the colour (a glow did not cover the text,
/// and white on it was 1.4:1 in yellow). A place nobody holds has nothing to write, so it has no plate.
class OldPodiumName extends StatelessWidget {
  final UserTopEntity? userTopEntity;
  final Color plate;
  final bool? isWealth;
  final bool? isCharm;
  final bool? isCp;
  final bool? isNeedSmallIcon;

  const OldPodiumName({
    super.key,
    required this.userTopEntity,
    required this.plate,
    this.isWealth,
    this.isCharm,
    this.isCp,
    this.isNeedSmallIcon = true,
  });

  @override
  Widget build(BuildContext context) {
    final ink = ColorManager.inkOn(plate);
    // A VIP's own name colour stays while it reads on the plate; it is only overruled when it would hide the name.
    final nameInk = ColorManager.readableInk(
      Methods.safeHexColor(userTopEntity?.colorName) ?? ink,
      [plate],
    );
    final details = Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.center,
      children: [
        GradientNameText(
          shimmer: (userTopEntity?.colorName ?? '').isNotEmpty,
          width: 130.w,
          text: userTopEntity?.name ?? '',
          color: nameInk,
          mainAxisAlignment: MainAxisAlignment.center,
          textAlign: TextAlign.center,
          textStyle: AppText.body(context).colorExt(nameInk),
        ),
        GestureDetector(
          behavior: HitTestBehavior.opaque,
          onHorizontalDragStart: (_) {},
          onHorizontalDragUpdate: (_) {},
          onHorizontalDragEnd: (_) {},
          child: SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                PlaceView(
                  'levels.badge',
                  args: {'image': userTopEntity?.receiverImage},
                ),
                OldPodiumArt.nameGap.wBox,
                PlaceView(
                  'levels.badge',
                  args: {'image': userTopEntity?.senderImage},
                ),
                // المسافتين دول كانوا بره الشرط، فكانت بتتعرض فراغات
                // لما شارة الـVIP أو الإنجازات مش موجودة. اتنقلوا
                // جوّه الشرط زي ما هما في النسخة الجديدة.
                if (userTopEntity?.extras.text('vip_level_img') != null &&
                    userTopEntity?.extras.text('vip_level_img') != '' &&
                    isCp != true) ...[
                  OldPodiumArt.nameGap.wBox,
                  PlaceView(
                    'vip.badge',
                    args: rankVipBadgeArgs(userTopEntity?.extras, 25.h),
                  ),
                ],
                if ((userTopEntity?.dataAchievement ?? []).isNotEmpty) ...[
                  OldPodiumArt.valueGap.wBox,
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: List.generate(
                      (userTopEntity?.dataAchievement ?? []).length,
                      (index) {
                        return Padding(
                          padding: context.paddingSymmetric(horizontal: OldPodiumArt.badgeInset),
                          child:
                              (userTopEntity?.dataAchievement?[index].image ??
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
              ],
            ),
          ),
        ),
        RankStandingWidget(
          standing: userTopEntity?.standing ?? const RankStanding(),
          centered: true,
          color: ink,
          textStyle: context.bodyMedium.w500,
          unitIcon:
              isNeedSmallIcon != true
                  ? null
                  : isWealth == true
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
      ],
    );
    if ((userTopEntity?.userId ?? 0) <= 0) return details;
    return Center(
      child: DecoratedBox(
        key: const ValueKey('old_podium_plate'),
        decoration: BoxDecoration(
          color: plate,
          borderRadius: OldPodiumArt.plateRadius.radius,
          boxShadow: [
            BoxShadow(
              color: plate.withValues(alpha: 0.6),
              blurRadius: 15,
              spreadRadius: 4,
            ),
          ],
        ),
        child: Padding(
          // The name is up to 130 wide and the slot is 144: 6 on each side keeps a long name inside the plate.
          padding: context.paddingSymmetric(horizontal: OldPodiumArt.plateInsetX, vertical: OldPodiumArt.plateInsetY),
          child: details,
        ),
      ),
    );
  }
}
