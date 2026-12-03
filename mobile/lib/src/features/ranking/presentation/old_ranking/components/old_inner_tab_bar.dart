part of '../old_rank_screen.dart';

class OldInnerTabBar extends StatelessWidget {
  final TabController tabController;
  final Color color;
  final int index;

  const OldInnerTabBar({
    required this.tabController,
    required this.index,
    required this.color,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 40.h,
      margin: context.paddingSymmetric(horizontal: AppSpace.xl),
      child: AppTabBar(
        kind: AppTabKind.onMedia,
        controller: tabController,
        labels: [
          RankingStrings.hourly.tr(),
          RankingStrings.daily.tr(),
          RankingStrings.weekly.tr(),
          RankingStrings.monthly.tr(),
        ],
      ),
    );
  }
}
