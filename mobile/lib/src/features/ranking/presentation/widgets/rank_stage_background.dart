import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/ranking_assets.dart';
import 'package:general/src/features/ranking/ranking_frames.dart';

import 'rank_picture.dart';

/// The picture behind the tabs and the podium of the ranking page: the one stage the app ships, or the background the panel uploaded for the board that
/// is open (`ranking.background.<board>`, the same in every period). It follows the page being swiped to; a board with no upload (or none the panel can
/// swap) shows the stage, and the stage is also what stays under an upload until it has loaded.
class RankStageBackground extends StatelessWidget {
  /// The tab bar of the boards.
  final TabController controller;

  /// The style slot of each board, in tab order.
  final List<int> legacyIndexes;

  /// The picture drawn when the panel has uploaded none: each look's own default (the one stage by default).
  final String asset;

  const RankStageBackground({super.key, required this.controller, required this.legacyIndexes, this.asset = RankingAssets.stage});

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: controller.animation ?? controller,
      builder: (context, _) {
        final at = (controller.animation?.value ?? controller.index.toDouble()).round().clamp(0, legacyIndexes.length - 1);
        final key = legacyIndexes.isEmpty ? null : RankingFrames.backgroundKey(legacyIndexes[at]);
        return AnimatedSwitcher(
          duration: const Duration(milliseconds: 250),
          child: SizedBox.expand(
            key: ValueKey(key ?? 'stage'),
            child: RankPicture(
              iconKey: key,
              asset: asset,
              fit: BoxFit.cover,
              filterQuality: FilterQuality.low,
            ),
          ),
        );
      },
    );
  }
}
