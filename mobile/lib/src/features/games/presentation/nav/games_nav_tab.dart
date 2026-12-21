import 'package:general/src/features/games/games_strings.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/features/games/presentation/home_actions/games_home_action.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/features/games/games_access.dart';
import 'package:general/src/core/widgets/nav_bar_icon.dart';
import 'package:general/src/features/games/presentation/games/view/games_page.dart';

const String gamesNavTabId = 'games';

/// The games tab of the bottom bar. It shares its place with reels (order 10): the bar shows reels when the panel
/// opens them, else games for a user who may play.
final NavTab gamesNavTab = NavTab(
  id: gamesNavTabId,
  order: 10,
  defaultScreenKey: 'game',
  feature: 'games',
  labelKey: GamesStrings.games,
  isAvailable: () => !PlaceActions.isOn('reels.tab') && GamesAccess.canPlay,
  pageBuilder: (_) => const GamesPage(),
  iconBuilder: (context, {required bool active}) => _GamesTabIcon(active: active),
);

/// The games icon in the bar: full strength and slightly larger when selected, dimmed and smaller when not (see
/// [NavBarIcon]).
class _GamesTabIcon extends StatelessWidget {
  const _GamesTabIcon({required this.active});

  final bool active;

  @override
  Widget build(BuildContext context) {
    final size = NavBarIconStyle.maybeOf(context)?.size ?? 28.5.h;
    return Opacity(
      opacity: active ? 1 : NavBarIcon.fixedUnselectedOpacity,
      child: Transform.scale(
        scale: active ? NavBarIcon.fixedSelectedScale : NavBarIcon.fixedUnselectedScale,
        child: GamesIcon(size: size),
      ),
    );
  }
}
