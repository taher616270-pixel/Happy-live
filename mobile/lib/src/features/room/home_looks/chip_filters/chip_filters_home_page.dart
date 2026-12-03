import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/shared/themed_home_page.dart';
import 'package:general/src/features/room/home_looks/header_looks.dart';
import 'package:general/src/features/room/home_looks/chip_filters/widgets/chip_filters_related_body.dart';
import 'package:general/src/features/room/home_looks/chip_filters/widgets/chip_filters_trending_body.dart';
import 'package:general/src/features/room/home_looks/chip_filters/widgets/chip_filters_lives_body.dart';
import 'package:general/src/features/room/home_looks/chip_filters/widgets/chip_filters_discover_body.dart';

/// zujaji (NEXO)'s home: the shared [ThemedHomePage] wearing the NEXO header
/// and its horizontally scrollable filter chips instead of a TabBar, the pink
/// gradient games button, and the NEXO bodies on the flat NEXO background.
class ChipFiltersHomePage extends StatelessWidget {
  const ChipFiltersHomePage({super.key});

  @override
  Widget build(BuildContext context) => ThemedHomePage(
        // NEXO paints nothing of its OWN behind the scaffold — but a top bar
        // the buyer picked is his, not the skin's, so a chosen
        // `brand_header_bg` gets the same band every other shell puts it in.
        wrap: (child) => BackgroundImgWidget.headerBandIfChosen(child, mode: HeaderMode.main),
        backgroundColor: ColorManager.background,
        header: slimHeader,
        buildRelated: (bloc) => ChipFiltersRelatedBody(bloc: bloc),
        buildTrending: (bloc) => ChipFiltersTrendingBody(bloc: bloc),
        buildOtherTab: (tab) => ChipFiltersLivesBody(tabId: tab.id),
        buildDiscover: (bloc) => ChipFiltersDiscoverBody(bloc: bloc),
      );
}
