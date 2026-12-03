import 'package:general/src/components/board_standing/app_standing_label.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/domain/rank_standing.dart';

/// The trailing slot of a ranking row: the kit's [AppStandingLabel] fed from a
/// [RankStanding].
class RankStandingWidget extends StatelessWidget {
  final RankStanding standing;
  final Widget? unitIcon;
  final Color color;
  final Color? gapColor;
  final TextStyle? textStyle;
  final CrossAxisAlignment align;
  final double iconSize;
  final bool centered;

  const RankStandingWidget({
    super.key,
    required this.standing,
    required this.color,
    this.unitIcon,
    this.gapColor,
    this.textStyle,
    this.align = CrossAxisAlignment.end,
    this.iconSize = 14,
    this.centered = false,
  });

  @override
  Widget build(BuildContext context) => AppStandingLabel(
        position: standing.rank,
        isMe: standing.isMe,
        scoreText: standing.scoreText,
        gapText: standing.hasGap ? standing.gapToAboveText : null,
        color: color,
        unitIcon: unitIcon,
        gapColor: gapColor,
        textStyle: textStyle,
        align: align,
        iconSize: iconSize,
        centered: centered,
      );
}
