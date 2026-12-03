import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/ranking/presentation/old_ranking/old_rank_screen.dart';
import 'package:general/src/features/ranking/presentation/rank_screen.dart';

/// The one page of the ranking that draws more than one way, named as `feature.json` declares it under `slots.theme_looks`.
const String kRankingBoardPoint = 'ranking.board';

/// Draws the ranking page opened on the board [initialIndex].
typedef RankBoardBuilder = Widget Function(int initialIndex);

/// `classic`: the first design (boards over pictures, three plates on the podium, a white sheet), the page's own default.
Widget classicRankBoard(int initialIndex) => OldRankScreen(initialIndex: initialIndex);

/// `unified`: one design for every board (podium under the art, sheet to the foot).
Widget unifiedRankBoard(int initialIndex) => RankScreen(initialIndex: initialIndex);

/// `naddy`: the Naddy Star page (a light row of boards, a gold period capsule, the first place under a wide frame, the second and third on two cards, dark rows, the reader's gold bar).
Widget naddyRankBoard(int initialIndex) => RankScreen(initialIndex: initialIndex, naddy: true);

/// Registers every look of the page; the default (no look chosen, an unknown one) is [classicRankBoard].
void registerRankingLooks() {
  lookRegistry
    ..register(const LookRegistration<RankBoardBuilder>(point: kRankingBoardPoint, look: 'classic', value: classicRankBoard))
    ..register(const LookRegistration<RankBoardBuilder>(point: kRankingBoardPoint, look: 'unified', value: unifiedRankBoard))
    ..register(const LookRegistration<RankBoardBuilder>(point: kRankingBoardPoint, look: 'naddy', value: naddyRankBoard));
}

/// The ranking page with the chosen look, again when the active theme changes.
class RankBoardLookBuilder extends StatelessWidget {
  const RankBoardLookBuilder({super.key, required this.initialIndex});

  final int initialIndex;

  @override
  Widget build(BuildContext context) => LookBuilder<RankBoardBuilder>(
        point: kRankingBoardPoint,
        builder: (context, look) => (look ?? classicRankBoard)(initialIndex),
      );
}
