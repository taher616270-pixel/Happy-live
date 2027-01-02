
part of '../family_rank_page.dart';

class RankContainerWidgetFamily extends StatelessWidget {
  final List<FamilyRankEntity> familiesRank;

  const RankContainerWidgetFamily({super.key,
    required this.familiesRank,
  });

  @override
  Widget build(BuildContext context) {
    if (familiesRank.isEmpty) {
      // nobody below the podium: a short empty state, not 280 empty pixels of white card
      return Container(
        key: const ValueKey('family_no_other_families'),
        width: MediaQuery.of(context).size.width,
        padding: context.paddingSymmetric(vertical: AppSpace.xxl),
        decoration: BoxDecoration(
          color: AppRole.surface,
          borderRadius: BorderRadius.only(
            topLeft: Radius.circular(AppRadius.lg.r),
            topRight: Radius.circular(AppRadius.lg.r),
          ),
        ),
        child: const AppEmptyState(
          title: FamilyStrings.noOtherFamilies,
          icon: Icons.groups_rounded,
        ),
      );
    }
    return Column(
      children: [
        Container(
          width: MediaQuery.of(context).size.width,
          height: familiesRank.length <= 4 ? 280.h : null,
          decoration: BoxDecoration(
              color: AppRole.surface,
              border: Border.all(color: AppRole.surface),
              borderRadius: BorderRadius.only(
                topLeft: Radius.circular(AppRadius.lg.r),
                topRight: Radius.circular(AppRadius.lg.r),
              )),
          child: ListView.builder(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            padding: context.paddingOnly(bottom: 100.h, start: AppSpace.sm, end: AppSpace.sm),
            itemBuilder: (context, index) {
              return UserInfoRankWidget(
                index: index + 4,
                familyRankEntity: familiesRank[index],
              );
            },
            itemCount: familiesRank.length,
          ),
        ),
      ],
    );
  }
}

class UserInfoRankWidget extends StatelessWidget {
  final FamilyRankEntity? familyRankEntity;
  final void Function()? onTap;
  final int index;

  const UserInfoRankWidget({
    this.onTap,
    required this.familyRankEntity,
    super.key,
    required this.index,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      borderRadius: BorderRadius.circular(AppRadius.sm.r),
      onTap: onTap ??
          () {
            if (familyRankEntity != null && familyRankEntity!.id != 0) {
              Navigator.pushNamed(
                context,
                FamilyRoutes.familyScreen,
                arguments: familyRankEntity!.id.toString(),
              );
            }
          },
      child: Container(
        padding: EdgeInsets.all(AppSpace.md.r),
        margin: EdgeInsets.only(bottom: AppSpace.sm.h),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(AppRadius.sm.r),
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.center,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            TextWidget(
              '${familyRankEntity?.standing.rank ?? index}',
              style: context.bodyMedium.w700.colorExt(ColorManager.secondaryText),
            ),
            AppSpace.md.wBox,
            UserImage(
              boxFit: BoxFit.cover,
              image: familyRankEntity?.img ?? "",
              displayName: familyRankEntity?.name ?? '',
              imageSize: 55,
            ),
            AppSpace.lg.wBox,
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  IntrinsicHeight(
                    child: Row(
                      children: [
                        Expanded(
                          child: TextWidget(
                            familyRankEntity?.name ?? "",
                            style: context.bodyMedium.bold,
                            overflow: TextOverflow.ellipsis,
                            maxLines: 1,
                          ),
                        ),
                      ],
                    ),
                  ),

                ],
              ),
            ),
            AppSpace.xs.wBox,
            // This slot printed `rank`, which despite the name was the
            // family's coin total. Only the reader's own family gets a figure
            // now, and only they get the gap.
            FamilyStandingLabel(
              standing: familyRankEntity?.standing ?? const FamilyStanding(),
              color: AppRole.textPrimary,
              unitIcon: ImageWidget(
                  height: 20.h, width: 17.w, image: FamilyAssets.rankHeartIcon),
            ),
          ],
        ),
      ),
    );
  }
}
