part of 'package:general/src/features/moment/presentation/view/moment_page.dart';

class _MomentTabBar extends StatelessWidget {
  const _MomentTabBar({required this.controller, required this.extraTabs});

  final TabController controller;
  final List<MomentPageTab> extraTabs;

  @override
  Widget build(BuildContext context) {
    return AppTabBar(
      controller: controller,
      labels: [
        MomentStrings.moment.tr(),
        for (final tab in extraTabs) tab.labelKey.tr(),
      ],
    );
  }
}
