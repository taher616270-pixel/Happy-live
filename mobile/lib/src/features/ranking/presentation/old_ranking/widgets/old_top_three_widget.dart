part of '../old_rank_screen.dart';

class OldTopThreeWidget extends StatelessWidget {
  final List<UserTopEntity> usersEntity;
  final String imageRank;
  final bool? isCharm;
  final bool? isWealth;
  final bool? isCp;
  final bool? isNeedSmallIcon;
  final void Function()? onTapImage;

  /// The board's own colour, which the names of the podium are written on (see [OldPodiumName]).
  final Color plate;
  final bool isPhoto;

  const OldTopThreeWidget({
    super.key,
    this.usersEntity = const [],
    required this.imageRank,
    required this.isPhoto,
    required this.plate,
    this.isNeedSmallIcon = true,
    this.isCharm,
    this.isWealth,
    this.isCp,
    this.onTapImage,
  });

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 420.h,
      child: Stack(
        clipBehavior: Clip.none,
        alignment: AlignmentDirectional.center,
        children: [
          Positioned(
            top: -15.h,
            child: OldItemRankTopThree(
              userTopEntity: usersEntity.isNotEmpty ? usersEntity[0] : null,
              frameImage:
                  isCharm == true
                      ? RankingAssets.charmRank1Frame
                      : isWealth == true
                      ? RankingAssets.wealthRank1Frame
                      : RankingAssets.gameRank1Frame,
              assetImage:
                  isCharm == true
                      ? RankingAssets.rankCharmFrame1
                      : isWealth == true
                      ? RankingAssets.rankWealthFrame1
                      : RankingAssets.rankGamesFrame1,
              isUpper: true,
              isCharm: isCharm,
              isCp: isCp,
              isWealth: isWealth,
              isNeedSmallIcon: isNeedSmallIcon,
              onTapImage: onTapImage,
              plate: plate,
              isPhoto: isPhoto,
            ),
          ),
          Positioned(
            bottom: 0.h,
            child: SizedBox(
              width: ScreenUtil().screenWidth,
              child: Stack(
                alignment: AlignmentDirectional.center,
                children: [
                  Align(
                    alignment: AlignmentDirectional.topStart,
                    child: OldItemRankTopThree(
                      userTopEntity:
                          usersEntity.length > 1 ? usersEntity[1] : null,
                      frameImage:
                          isCharm == true
                              ? RankingAssets.charmRank2Frame
                              : isWealth == true
                              ? RankingAssets.wealthRank2Frame
                              : RankingAssets.gameRank2Frame,
                      assetImage:
                          isCharm == true
                              ? RankingAssets.rankCharmFrame2
                              : isWealth == true
                              ? RankingAssets.rankWealthFrame2
                              : RankingAssets.rankGamesFrame2,
                      isCharm: isCharm,
                      isCp: isCp,
                      isWealth: isWealth,
                      isNeedSmallIcon: isNeedSmallIcon,
                      onTapImage: onTapImage,
                      plate: plate,
                      isPhoto: isPhoto,
                    ),
                  ),
                  Align(
                    alignment: AlignmentDirectional.topEnd,
                    child: OldItemRankTopThree(
                      userTopEntity:
                          usersEntity.length > 2 ? usersEntity[2] : null,
                      frameImage:
                          isCharm == true
                              ? RankingAssets.charmRank3Frame
                              : isWealth == true
                              ? RankingAssets.wealthRank3Frame
                              : RankingAssets.gameRank3Frame,
                      assetImage:
                          isCharm == true
                              ? RankingAssets.rankCharmFrame3
                              : isWealth == true
                              ? RankingAssets.rankWealthFrame3
                              : RankingAssets.rankGamesFrame3,
                      isCharm: isCharm,
                      isCp: isCp,
                      isWealth: isWealth,
                      isNeedSmallIcon: isNeedSmallIcon,
                      onTapImage: onTapImage,
                      plate: plate,
                      isPhoto: isPhoto,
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
