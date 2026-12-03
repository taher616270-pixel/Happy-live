import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/presentation/widgets/rank_tab_bar.dart';
import 'package:general/src/features/ranking/ranking_assets.dart';
import 'package:general/src/features/ranking/ranking_colors.dart';
import 'package:general/src/features/ranking/ranking_strings.dart';

/// The top of the Naddy Star ranking page, the way the reference app draws it: the back arrow at the start, the boards as one light row of words (the open one under a short bar),
/// and the prizes gift at the end. No title and no band: the page's picture shows through; a soft veil keeps the words readable over a picture the panel uploaded.
class NaddyTopBar extends StatelessWidget {
  final TabController controller;
  final List<String> titleKeys;

  /// The prizes button (the gift); it draws nothing for a board with no prizes.
  final Widget prizes;

  const NaddyTopBar({super.key, required this.controller, required this.titleKeys, required this.prizes});

  @override
  Widget build(BuildContext context) {
    final rtl = Directionality.of(context) == TextDirection.rtl;
    return Stack(
      children: [
        Positioned.fill(
          child: IgnorePointer(
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [AppRole.shadow(0.55), AppRole.shadow(0)],
                ),
              ),
            ),
          ),
        ),
        Padding(
          padding: EdgeInsets.only(top: MediaQuery.paddingOf(context).top),
          child: SizedBox(
            height: 52,
            child: Row(
              children: [
                AppIconButton(
                  key: const ValueKey('naddy_rank_back'),
                  icon: rtl ? Icons.chevron_right_rounded : Icons.chevron_left_rounded,
                  color: RankingColors.headerInk,
                  size: 30,
                  semanticLabel: MaterialLocalizations.of(context).backButtonTooltip,
                  onPressed: () => Navigator.maybePop(context),
                ),
                Expanded(child: TopTabBar(controller: controller, titleKeys: titleKeys)),
                SizedBox(width: 48, child: Center(child: prizes)),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

/// The periods of a board as one gold-edged capsule, the open one filled gold (the reference app's day / week / month). Three words for the three periods the look shows; a
/// board that brings four (an hour first) gets four.
class NaddyPeriodCapsule extends StatelessWidget {
  final TabController controller;

  const NaddyPeriodCapsule({super.key, required this.controller});

  List<String> get _labels => [
    if (controller.length == 4) RankingStrings.hourly,
    RankingStrings.daily,
    RankingStrings.weekly,
    RankingStrings.monthly,
  ];

  @override
  Widget build(BuildContext context) {
    final labels = _labels;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 14),
      child: SizedBox(
        key: const ValueKey('naddy_period_capsule'),
        height: 44,
        child: Stack(
          children: [
            Positioned.fill(child: Image.asset(RankingAssets.naddyCapsule, fit: BoxFit.fill, filterQuality: FilterQuality.medium)),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 4),
              child: AnimatedBuilder(
                animation: controller.animation ?? controller,
                builder: (context, _) {
                  final at = (controller.animation?.value ?? controller.index.toDouble());
                  return LayoutBuilder(
                    builder: (context, box) {
                      final cell = box.maxWidth / labels.length;
                      return Stack(
                        children: [
                          PositionedDirectional(
                            start: at * cell,
                            width: cell,
                            top: 0,
                            bottom: 0,
                            child: Image.asset(RankingAssets.naddyPill, fit: BoxFit.fill, filterQuality: FilterQuality.medium, key: const ValueKey('naddy_period_pill')),
                          ),
                          Row(
                            children: [
                              for (var i = 0; i < labels.length; i++)
                                Expanded(
                                  child: InkWell(
                                    onTap: () => controller.animateTo(i),
                                    child: Center(
                                      child: TextWidget(
                                        labels[i],
                                        style: context.bodyMedium.bold
                                            .size(14)
                                            .colorExt((at - i).abs() < 0.5 ? RankingColors.naddyOnGold : RankingColors.naddyGold),
                                      ),
                                    ),
                                  ),
                                ),
                            ],
                          ),
                        ],
                      );
                    },
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}
