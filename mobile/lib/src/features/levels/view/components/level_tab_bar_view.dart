part of '../level_page.dart';

class LevelTabBarView extends StatelessWidget {
  final List<LevelBadgesEntity> senderBadges;
  final List<LevelBadgesEntity> reciverBadges;
  final List<InternalSlot<LevelTab>> extraTabs;
  final BadgesEntity badges;

  final TabController controller;

  const LevelTabBarView({
    required this.controller,
    super.key,
    required this.senderBadges,
    required this.reciverBadges,
    this.extraTabs = const [],
    this.badges = const BadgesEntity(),
  });

  @override
  Widget build(BuildContext context) {
    return AppTabPages(
      controller: controller,
      children: [
        LevelLadderView(
          type: 'sender',
          titleKey: LevelsStrings.wealthCardTitle,
          descriptionKey: LevelsStrings.wealthDescription,
          body: LevelsStrings.wealthDescriptionBody.tr(),
          rows: levelRangeRows(senderBadges),
        ),
        LevelLadderView(
          type: 'reciever',
          titleKey: LevelsStrings.charmCardTitle,
          descriptionKey: LevelsStrings.charmDescription,
          body: LevelsStrings.charmDescriptionBody.tr(),
          rows: levelRangeRows(reciverBadges),
        ),
        for (final tab in extraTabs) tab.builder.build(context, badges),
      ],
    );
  }
}
