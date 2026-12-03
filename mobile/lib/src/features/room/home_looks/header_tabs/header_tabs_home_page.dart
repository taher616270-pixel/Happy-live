import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/shared/themed_home_page.dart';
import 'package:general/src/features/room/home_looks/header_looks.dart';
import 'package:general/src/features/room/home_looks/header_tabs/widgets/header_tabs_trending_body.dart';
import 'package:general/src/features/room/home_looks/header_tabs/widgets/header_tabs_discover_body.dart';
import 'package:general/src/features/room/home_looks/header_tabs/widgets/header_tabs_related_body.dart';
import 'package:general/src/features/room/home_looks/header_tabs/widgets/header_tabs_lives_body.dart';

/// asri's home: the shared [ThemedHomePage] wearing asri's header (which
/// carries its own TabBar), its solid-primary games button, its four bodies and
/// the admin-driven background image. The page itself lives once in the shell.
class HeaderTabsHomePage extends StatelessWidget {
  const HeaderTabsHomePage({super.key});

  @override
  Widget build(BuildContext context) => ThemedHomePage(
        wrap: (child) => BackgroundImgWidget(headerMode: HeaderMode.main, child: child),
        header: barGamesHeader,
        buildRelated: (bloc) => HeaderTabsRelatedBody(bloc: bloc),
        buildTrending: (bloc) => HeaderTabsTrendingBody(bloc: bloc),
        buildOtherTab: (tab) => HeaderTabsLivesBody(tabId: tab.id),
        buildDiscover: (bloc) => HeaderTabsDiscoverBody(bloc: bloc),
      );
}
