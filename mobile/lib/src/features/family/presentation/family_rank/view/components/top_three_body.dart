part of '../family_rank_page.dart';

class TopThreeFamiliesBody extends StatelessWidget {
  final List<FamilyRankEntity> families;

  const TopThreeFamiliesBody({required this.families, super.key});

  FamilyRankEntity? _at(int i) => families.length > i ? families[i] : null;

  Widget _podium(TopLayer layer) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        TopUserItem(
          familyRankEntity: _at(0),
          frameImage: FamilyAssets.charmRank1Frame,
          isUpper: true,
          rank: 1,
          layer: layer,
        ),
        SizedBox(height: AppSpace.xxl.h),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisAlignment: MainAxisAlignment.spaceEvenly,
          children: [
            TopUserItem(
              familyRankEntity: _at(1),
              frameImage: FamilyAssets.charmRank2Frame,
              rank: 2,
              layer: layer,
            ),
            Padding(
              padding: EdgeInsets.only(top: AppSpace.xxl.h),
              child: TopUserItem(
                familyRankEntity: _at(2),
                frameImage: FamilyAssets.charmRank3Frame,
                rank: 3,
                layer: layer,
              ),
            ),
          ],
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    if (families.isEmpty) {
      return const AppEmptyState();
    }
    // frames of all three places first, the name plates of all three over them
    return Padding(
      padding: EdgeInsets.symmetric(vertical: AppSpace.xxl.h),
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          _podium(TopLayer.art),
          _podium(TopLayer.plate),
        ],
      ),
    );
  }
}
