part of '../level_page.dart';

/// The tabs of the levels page. They sit inside the page header (the `bottom` of [AppTopBar]) in the kit's header tab look: the header's own ink,
/// the theme's idle ink for the rest. No colour of the feature's own.
class LevelTabBar extends StatelessWidget implements PreferredSizeWidget {
  final TabController controller;
  final List<InternalSlot<LevelTab>> extraTabs;

  const LevelTabBar(
      {required this.controller, this.extraTabs = const [], super.key});

  @override
  Size get preferredSize => const Size.fromHeight(kTextTabBarHeight);

  @override
  Widget build(BuildContext context) {
    return AppTabBar(
      controller: controller,
      kind: AppTabKind.onHeader,
      labels: [
        LevelsStrings.wealth.tr(),
        LevelsStrings.charm.tr(),
        for (final tab in extraTabs) tab.builder.titleKey.tr(),
      ],
    );
  }
}
