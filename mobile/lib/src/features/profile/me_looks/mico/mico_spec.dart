import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/profile/me_looks/me_page.dart';
import 'package:general/src/features/profile/me_looks/mico/mico_actions.dart';
import 'package:general/src/features/profile/me_looks/mico/mico_header.dart';
import 'package:general/src/features/profile/me_looks/mico/mico_tile_grid.dart';

/// The mico look of the "me" tab: the gradient header (avatar, ID, four counters), the two balance buttons, the VIP banner and the
/// three-column tile grid. The screen itself (the user fetch, the refresh, the retry chrome, the scroll and the gaps) is [MePage]; this file is
/// only the order of the sections. A getter, as the other specs: the colours are the panel's and are read on every build.
MePageSpec get micoMeSpec => MePageSpec(
      buildSlices: _buildSlices,
      // The header paints its own wash and bleeds to the edges: the page under it is the card the tiles sit on.
      scaffoldBackgroundColor: AppRole.surface,
      // the wash starts at the top of the screen, under the status bar
      headerBleeds: true,
      // the look paints its whole page: the panel's header band is not laid behind it (it showed as a grey step and a pink strip under the wash)
      paintsOwnPage: true,
    );

List<Widget> _buildSlices(BuildContext context, MyDataEntity data) => [
      MicoHeader(data: data),
      const MicoBigButtons(),
      const MicoBanner(),
      MicoTileGrid(data: data),
    ];
