part of '../old_rank_screen.dart';

class OldRankContainerWidget extends StatelessWidget {
  final RankingEntity? usersRank;
  final bool? isCp;
  final bool? isWealth;
  final bool? isCharm;
  final Color? bgColor;

  const OldRankContainerWidget({
    required this.usersRank,
    super.key,
    this.bgColor,
    this.isWealth,
    this.isCharm,
    this.isCp,
  });

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Container(
          width: MediaQuery.sizeOf(context).width,
          height:
              (usersRank?.otherUsersEntity ?? []).isEmpty ||
                      (usersRank?.otherUsersEntity ?? []).length <= 3
                  ? 280.h
                  : null,
          decoration: BoxDecoration(
            color: AppRole.onDark,
            border: Border.all(color: AppRole.onDark),
            borderRadius: BorderRadius.only(
              topLeft: AppRadius.lg.radiusCircular,
              topRight: AppRadius.lg.radiusCircular,
            ),
          ),
          child:
              usersRank?.otherUsersEntity.isEmpty ?? false
                  ? AppEmptyState(
                    art: Icon(Icons.inbox_outlined, size: 90.h, color: RankingColors.oldRowNumber),
                    title: RankingStrings.noData,
                    titleStyle: context.bodyLarge.w600.colorExt(RankingColors.oldStandingStep),
                  )
                  : ListView.builder(
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    padding: context.paddingOnly(
                      bottom: AppSpace.sm.h,
                      top: 0,
                      start: AppSpace.sm,
                      end: AppSpace.sm,
                    ),
                    itemBuilder: (context, index) {
                      return OldUserInfoRankWidget(
                        index: index + 4,
                        userTopEntity: usersRank?.otherUsersEntity[index],
                        isWealth: isWealth,
                        isCharm: isCharm,
                      );
                    },
                    itemCount: usersRank?.otherUsersEntity.length ?? 0,
                  ),
        ),
      ],
    );
  }
}
