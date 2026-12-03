import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/model/gift_supporter.dart';

import 'supporter_podium_card.dart';
import 'package:general/src/components/board_standing/standing_assets.dart';

class SupporterTopThree extends StatelessWidget {
  final List<GiftSupporter> usersEntity;

  const SupporterTopThree({
    super.key,
    this.usersEntity = const [],
  });

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 210.h,
      child: Stack(
        alignment: Alignment.topCenter,
        children: [
          Positioned(
            top: 0,
            child: SupporterPodiumCard(
              userTopEntity: usersEntity.isNotEmpty ? usersEntity[0] : null,
              frameImage: StandingAssets.podiumFirst,
              isUpper: true,
            ),
          ),
          Positioned(
            top: 65.h,
            left: 0,
            right: 0,
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                SupporterPodiumCard(
                  userTopEntity: usersEntity.length > 1 ? usersEntity[1] : null,
                  frameImage: StandingAssets.podiumSecond,
                  isUpper: false,
                ),
                SupporterPodiumCard(
                  userTopEntity: usersEntity.length > 2 ? usersEntity[2] : null,
                  frameImage: StandingAssets.podiumThird,
                  isUpper: false,
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
