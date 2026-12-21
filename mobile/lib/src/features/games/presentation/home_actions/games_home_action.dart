import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/constants/extensions.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';
import 'package:general/src/core/ui/app_feature_icon.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/games/games_access.dart';
import 'package:general/src/features/games/games_assets.dart';
import 'package:general/src/features/games/games_routes.dart';

/// The floating games button of the home page, drawn as the games icon ([gamesIconKey]) with no frame and no tint. It
/// listens to `game_available`, which can change during a session, so its visibility is never decided once at first
/// build.
const String gamesActionId = 'games';

/// The button's side: 60 on the design screen, never under [gamesHomeButtonMinSide], because the whole square is the
/// touch target.
double get gamesHomeButtonSize => 60.r < gamesHomeButtonMinSide ? gamesHomeButtonMinSide : 60.r;

const double gamesHomeButtonMinSide = 48;

final HomeAction gamesHomeAction = HomeAction(
  id: gamesActionId,
  order: 10,
  feature: 'games',
  iconKey: gamesIconKey,
  placement: HomeActionPlacement.floating,
  builder: (context) {
    return BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
      bloc: di<FetchUserDataBloc>(),
      buildWhen: (prev, curr) =>
          prev.userEntity?.extras.flag('game_available') != curr.userEntity?.extras.flag('game_available'),
      builder: (context, state) {
        if (!GamesAccess.allowed(state.userEntity?.extras.flag('game_available'))) {
          return const SizedBox.shrink();
        }
        return GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: () => context.pushNamedRoute(GamesRoutes.gamesPage),
          child: GamesIcon(size: gamesHomeButtonSize),
        );
      },
    );
  },
);

/// The games icon: the panel's upload of [gamesIconKey], else the bundled picture, in full colour.
class GamesIcon extends StatelessWidget {
  const GamesIcon({super.key, required this.size});

  /// The width and height of the square.
  final double size;

  @override
  Widget build(BuildContext context) => AppFeatureIcon(
        iconKey: gamesIconKey,
        fallbackAsset: GamesAssets.tab,
        size: size,
      );
}
