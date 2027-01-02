part of '../family_rank_page.dart';

class _FamilyTabBar extends StatelessWidget {
  final TabController controller;

  const _FamilyTabBar({required this.controller});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: AppSpace.xl),
      child: AppTabBar(
        kind: AppTabKind.pill,
        controller: controller,
        labels: [
          FamilyStrings.daily.tr(),
          FamilyStrings.weekly.tr(),
          FamilyStrings.monthly.tr(),
        ],
      ),
    );
  }
}
