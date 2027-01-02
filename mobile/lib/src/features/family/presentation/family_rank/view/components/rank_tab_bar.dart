part of '../family_rank_page.dart';

class RankTabBar extends StatelessWidget {
  final TabController controller;

  const RankTabBar({super.key, required this.controller});

  @override
  Widget build(BuildContext context) {
    return AppTabBar(
      controller: controller,
      tabs: [
        FittedBox(child: Text(FamilyStrings.ranking.tr())),
        FittedBox(child: Text(FamilyStrings.families.tr())),
      ],
    );
  }
}
