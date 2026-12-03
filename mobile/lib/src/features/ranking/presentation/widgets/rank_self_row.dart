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
class RankSelfRow extends StatelessWidget {
  /// The board's `user` card. Null / empty until the board has loaded.
  final UserTopEntity? self;

  /// Board index from the rank screen: 1 wealth, 2 charm, 3 games, 5 lucky.
  final int index;

  const RankSelfRow({super.key, required this.self, required this.index});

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
    final ink = AppRole.textPrimary;
    final bottom = MediaQuery.viewPaddingOf(context).bottom;

    return Container(
      key: const ValueKey('rank_self_row'),
      constraints: BoxConstraints(minHeight: 72 + bottom),
      padding: EdgeInsetsDirectional.only(
        start: AppSpace.lg.w,
        end: AppSpace.lg.w,
        top: AppSpace.md.h,
        bottom: AppSpace.md.h + bottom,
      ),
      decoration: BoxDecoration(
        // One colour on every board: a tint of the buyer's accent over the sheet, with its own edge on top.
        color: Color.alphaBlend(AppRole.accentSoft, AppRole.surface),
        border: Border(top: BorderSide(color: AppRole.accentEdge)),
        borderRadius: BorderRadius.vertical(
          top: AppRadius.sheet.radiusCircular,
        ),
      ),
      child: Row(
        children: [
          SizedBox(
            width: 28,
            child: Center(
              child: TextWidget(
                standing.isRanked ? '${standing.rank}' : '—',
                isTranslate: false,
                style: context.bodyMedium.bold.size(15).colorExt(ink),
              ),
            ),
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
          // The figures are laid out first at their own size; the name and the chip take what is left and shrink to it (a larger text size or a long name never pushes the row over its edge).
          Expanded(
            child: FittedBox(
              fit: BoxFit.scaleDown,
              alignment: AlignmentDirectional.centerStart,
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 140),
                    child: TextWidget(
                      entity.name ?? '',
                      isTranslate: false,
                      style: context.bodyMedium.bold.size(15).colorExt(ink),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  AppSpace.sm.wBox,
                  _youBadge(context),
                ],
              ),
            ),
          ),
          AppSpace.sm.wBox,
          ConstrainedBox(
            constraints: BoxConstraints(
              maxWidth: MediaQuery.sizeOf(context).width * 0.6,
            ),
            child: RankStandingWidget(
              standing: standing,
              color: ink,
              textStyle: context.bodySmall.size(13),
              unitIcon: unitIconFor(index),
              iconSize: 18,
            ),
          ),
        ],
      ),
    );
  }

  /// The "You" chip: the buyer's accent fill with the ink made for it.
  Widget _youBadge(BuildContext context) => Container(
    height: 22,
    alignment: Alignment.center,
    padding: context.paddingSymmetric(horizontal: AppSpace.sm),
    decoration: BoxDecoration(
      color: AppRole.accent,
      borderRadius: AppRadius.full.radius,
    ),
    child: TextWidget(
      RankingStrings.youLabel,
      style: context.bodySmall.bold.size(12).colorExt(AppRole.onAccent),
    ),
  );

  /// The unit mark every figure of a board is read in (the self row, the podium and the rows use this one map): wealth, charm, lucky, and the game pad for the rest. A board is told apart by this and by nothing else.
  static Widget unitIconFor(int index) =>
      index == 1
          ? ImageWidget(
            height: 18,
            width: 18,
            image: RankingAssets.rankWealthIcon,
          )
          : index == 2
          ? ImageWidget(
            height: 18,
            width: 16,
            image: RankingAssets.rankHeartIcon,
          )
          : index == 5
          ? ImageWidget(
            height: 18,
            width: 18,
            image: RankingAssets.rankLuckyIcon,
          )
          : RankGamesMark(height: 18, width: 16);
}
