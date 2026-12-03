import 'package:general/src/features/ranking/presentation/widgets/rank_games_mark.dart';
import 'package:general/src/features/ranking/presentation/widgets/rank_standing_widget.dart';
import 'package:general/src/features/ranking/ranking_strings.dart';
import 'package:general/src/features/ranking/ranking_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/domain/entities/user_top_entity.dart';

/// The reader's own place on a leaderboard, pinned to the bottom of the board.
///
/// This is the one row on the screen that carries two lines:
///
///     My total                  : 0 💎
///     To reach the person above : 0 💎
///
/// You are the only person entitled to your own figure, and the figure is what
/// gives the distance a size. Every other row on the board carries the second
/// line alone.
///
/// The distance is measured against the row immediately above, not against the
/// top of the board. "Pass #76" is a step someone can take tonight; "you are
/// 4.2M behind first" is a reason to close the app.
///
/// Pinned rather than appended to the list, for the same reason: at #77 the
/// answer must not be ten rows of scrolling away.
class OldRankSelfRow extends StatelessWidget {
  /// The board's `user` card. Null / empty until the board has loaded.
  final UserTopEntity? self;

  /// Board index from the rank screen: 1 wealth, 2 charm, 3 games, 5 lucky.
  final int index;

  /// The board's own surface colour, so the row reads as the foot of the
  /// list it belongs to instead of a floating panel.
  final Color boardColor;

  const OldRankSelfRow({
    super.key,
    required this.self,
    required this.index,
    required this.boardColor,
  });

  @override
  Widget build(BuildContext context) {
    final entity = self;
    // A board that has not loaded yet parses to a blank placeholder card. It
    // carries no id, and drawing it would put an empty avatar and a rank of
    // nothing in front of the user.
    if (entity == null || (entity.userId ?? 0) <= 0) {
      return const SizedBox.shrink();
    }

    final standing = entity.standing;
    final panel = Color.alphaBlend(
      AppRole.onDark.withValues(alpha: 0.16),
      boardColor,
    );
    final ink = ColorManager.inkOn(panel);

    return Container(
      padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.sm),
      decoration: BoxDecoration(
        // A lift of the board's own colour: unmistakably a different row,
        // without hard-coding a colour the panel cannot rebrand.
        color: panel,
        border: Border(top: BorderSide(color: ink.withValues(alpha: 0.5))),
        borderRadius: BorderRadius.vertical(top: AppRadius.lg.radiusCircular),
      ),
      child: Row(
        children: [
          if (standing.isRanked)
            TextWidget(
              '${standing.rank}',
              isTranslate: false,
              style: context.bodyMedium.w700.colorExt(ink),
            ),
          AppSpace.sm.wBox,
          UserImage(
            boxFit: BoxFit.cover,
            image: entity.avatar ?? '',
            displayName: entity.name ?? '',
            imageSize: 44,
            borderRadius: AppRadius.full.radius,
          ),
          AppSpace.sm.wBox,
          // One share to the name, two to the figures. The figure block is
          // two labelled lines now, and the label is a sentence in every one
          // of the six languages - splitting the row evenly put an ellipsis
          // through the owner's own wording.
          Flexible(
            child: TextWidget(
              entity.name ?? '',
              isTranslate: false,
              style: context.bodyMedium.bold.colorExt(ink),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
          AppSpace.sm.wBox,
          _youBadge(context, ink),
          AppSpace.sm.wBox,
          Expanded(
            flex: 2,
            child: Align(
              alignment: AlignmentDirectional.centerEnd,
              // Two lines here and only here: your own total, and under it the
              // step to the row above. Both in the row's own white - the step
              // used to be printed in the board's alarm pink, which turned a
              // target into a warning.
              child: RankStandingWidget(
                standing: standing,
                color: ink,
                textStyle: AppText.preview(context, color: ink),
                unitIcon: _unitIcon,
              ),
            ),
          ),
        ],
      ),
    );
  }

  /// The chip is a layer over the row laid AWAY from the ink (a light ink gets a dark layer, a dark ink a light one), so the text on it
  /// reads at least as well as on the row itself. A layer of the ink pulled the fill toward the text and cost it contrast (3.3:1 on
  /// some identities); this one can only add to it.
  Widget _youBadge(BuildContext context, Color ink) => Container(
    padding: context.paddingSymmetric(horizontal: AppSpace.sm, vertical: AppSpace.xs),
    decoration: BoxDecoration(
      color: ColorManager.inkOn(ink).withValues(alpha: 0.22),
      borderRadius: AppRadius.sm.radius,
    ),
    child: TextWidget(
      RankingStrings.youLabel,
      style: AppText.micro(context, color: ink).bold,
    ),
  );

  /// The same unit mark the rows above use, so the figure is read in the same
  /// currency as the board it sits under.
  Widget get _unitIcon =>
      index == 1
          ? ImageWidget(
            height: 20.h,
            width: 20.w,
            image: RankingAssets.rankWealthIcon,
          )
          : index == 2
          ? ImageWidget(
            height: 20.h,
            width: 17.w,
            image: RankingAssets.rankHeartIcon,
          )
          : RankGamesMark(height: 22.h, width: 19.w);
}
