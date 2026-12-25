import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_lives_body.dart';
import 'package:general/src/features/room/home_looks/mico/mico_related_body.dart';
import 'package:general/src/features/room/home_looks/nuo/nuo_backdrop.dart';
import 'package:general/src/features/room/home_looks/nuo/nuo_country_tab.dart';
import 'package:general/src/features/room/home_looks/nuo/nuo_header_bar.dart';
import 'package:general/src/features/room/home_looks/nuo/nuo_party_tab.dart';
import 'package:general/src/features/room/home_looks/shared/header_look.dart';
import 'package:general/src/features/room/home_looks/shared/themed_home_page.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';

/// The header of the Naddy Star theme's home: the tab words, the search glass and the actions on the purple.
final RoomsHeaderLook nuoHeader = RoomsHeaderLook(buildChrome: (controller, bloc) => [NuoHeaderBar(controller: controller)], buildTabs: nuoPageTabs);

/// The Naddy Star home, a look of `voice_rooms.home`: the shared [ThemedHomePage] wearing the Naddy Star chrome: the header picture and the purple wash of the palette behind it, the header above,
/// the banner under it, and the rooms as rows of 80 dp pictures. The tabs are Mine, Party, the registered ones (Events) and Country (the strip of the countries with open rooms, carried even with the Discover feature closed). Everything that decides behaviour (the tabs, the first one,
/// the per-tab fetches, the games gate) stays in [ThemedHomePage]; the Follow and Country tabs and the live slices are the ones the mico home draws, in the page's colours.
class NuoHomePage extends StatelessWidget {
  const NuoHomePage({super.key});

  static List<String> tabLabels() => ThemedHomePage.labelsFor(
        related: HomeLooksStrings.nuoMine,
        trending: HomeLooksStrings.nuoParty,
        discover: HomeLooksStrings.nuoCountry,
        ownDiscover: true,
      );

  /// The rooms, always: the live streams have their tab of their own ([MicoLivesBody] by `buildOtherTab`) and never take this one (references: the Naddy Star theme's Party tab and the V-One theme's voice rooms are the rooms; V-One theme keeps its live in a tab apart).
  static Widget buildTrend(HomeBloc bloc) => NuoPartyTab(bloc: bloc);

  @override
  Widget build(BuildContext context) => ThemedHomePage(
        wrap: (child) => NuoBackdrop(child: child),
        backgroundColor: ColorManager.transparent,
        labels: tabLabels,
        header: nuoHeader,
        buildRelated: (bloc) => MicoRelatedBody(bloc: bloc),
        buildTrending: buildTrend,
        buildOtherTab: (tab) => MicoLivesBody(tabId: tab.id),
        ownDiscover: true,
        buildDiscover: (bloc) => const NuoCountryTab(),
      );
}
