import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/header_looks.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_explore_body.dart';
import 'package:general/src/features/room/home_looks/mico/mico_lives_body.dart';
import 'package:general/src/features/room/home_looks/mico/mico_related_body.dart';
import 'package:general/src/features/room/home_looks/mico/mico_trending_body.dart';
import 'package:general/src/features/room/home_looks/shared/header_look.dart';
import 'package:general/src/features/room/home_looks/shared/themed_home_page.dart';
import 'package:general/src/features/room/home_looks/snapy/snapy_backdrop.dart';
import 'package:general/src/features/room/home_looks/snapy/snapy_header_bar.dart';
import 'package:general/src/features/room/home_looks/snapy/snapy_room_card.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';

/// The header of the Snapy home: the tab words, the region and the actions on the wash, and the search capsule under them.
final RoomsHeaderLook snapyHeader = RoomsHeaderLook(buildChrome: (controller, bloc) => [SnapyHeaderBar(controller: controller, bloc: bloc)], buildTabs: snapyPageTabs);

/// The Snapy home (`voice_rooms.home` = `snapy`, DESIGN.md 2.2): the shared [ThemedHomePage] wearing the Snapy chrome: the wash of the palette behind it, the header above, the two-column
/// square-cover grid with the admin's banner between its rows (after the second row), and no strip of ranking cards. Everything that decides behaviour (the tabs, the first one, the
/// per-tab fetches, the games gate) stays in [ThemedHomePage]; the Follow and Explore tabs and the live slices are the ones the mico home draws, in the page's colours.
class SnapyHomePage extends StatelessWidget {
  const SnapyHomePage({super.key});

  /// The banner sits after the second row of the two-column grid.
  static const int roomsBeforeBanner = 4;

  /// The strip is Following / Party / Explore, as the owner's reference has it (2026-11-27): no Live tab, the live streams are the bottom bar's own icon.
  static const Set<String> hide = {'live'};

  static List<String> tabLabels() => ThemedHomePage.labelsFor(
        related: HomeLooksStrings.snapyFollowing,
        trending: HomeLooksStrings.snapyForYou,
        discover: HomeLooksStrings.micoExplore,
        hide: hide,
      );

  /// The rooms, always: the live streams have their tab of their own ([MicoLivesBody] by `buildOtherTab`) and never take this one (references: Naddy Star's Party tab and V-One's voice rooms are the rooms; V-One keeps its live in a tab apart).
  static Widget buildTrend(HomeBloc bloc) =>
      MicoTrendingBody(
        bloc: bloc,
        grid: true,
        bannerAfterRooms: roomsBeforeBanner,
        banner: const SnapyBanner(),
        gridDelegate: SnapyGrid.delegate,
        gridPadding: SnapyGrid.sidePadding,
      );

  @override
  Widget build(BuildContext context) => ThemedHomePage(
        wrap: (child) => SnapyBackdrop(child: child),
        backgroundColor: ColorManager.transparent,
        labels: tabLabels,
        hide: hide,
        header: snapyHeader,
        buildRelated: (bloc) => MicoRelatedBody(bloc: bloc),
        buildTrending: buildTrend,
        buildOtherTab: (tab) => MicoLivesBody(tabId: tab.id),
        buildDiscover: (bloc) => const MicoExploreBody(),
      );
}

/// The banner between the rows: as wide as the grid, about 90 dp tall, 10 dp corners; the strip collapses when none is sold, and the gap around it goes with it.
class SnapyBanner extends StatelessWidget {
  const SnapyBanner({super.key});

  static const double height = 90;

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.symmetric(horizontal: SnapyGrid.side.w),
        child: ClipRRect(
          key: const ValueKey('snapy_banner'),
          borderRadius: BorderRadius.circular(SnapyGrid.radius.r),
          child: const PlaceView('banners.strip', args: {'place': 'rooms_list', 'height': height}),
        ),
      );
}
