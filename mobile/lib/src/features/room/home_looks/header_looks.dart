import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/chip_filters/widgets/chip_filters_strip.dart';
import 'package:general/src/features/room/home_looks/chip_filters/widgets/slim_header_bar.dart';
import 'package:general/src/features/room/home_looks/header_tabs/widgets/bar_games_header_bar.dart';
import 'package:general/src/features/room/home_looks/mico/mico_header_bar.dart';
import 'package:general/src/features/room/home_looks/shared/header_look.dart';
import 'package:general/src/features/room/home_looks/shared/themed_home_page.dart';
import 'package:general/src/features/room/home_looks/nuo/nuo_home_page.dart';
import 'package:general/src/features/room/home_looks/snapy/snapy_home_page.dart';

/// The header of the rooms home. The rooms own the point and every way of drawing it; `Modules/VoiceRooms/feature.json`
/// declares the same text with the ways it can look (slot `theme_looks`), and the themes feature only picks one of them by name.
/// `classic` is the default: the header as it is, and in a home that draws its own header (header_tabs,
/// chip_filters) that home's own header.
const String roomsHeaderPoint = 'voice_rooms.header';

/// The ids the server declares for [roomsHeaderPoint] besides `classic`.
const String roomsHeaderBarGames = 'bar_games';
const String roomsHeaderSlim = 'slim';
const String roomsHeaderMico = 'mico';
const String roomsHeaderSnapy = 'snapy';
const String roomsHeaderNuo = 'nuo';

/// The bar with its own tab strip.
final RoomsHeaderLook barGamesHeader = RoomsHeaderLook(
  buildChrome: (controller, bloc) => [BarGamesHeaderBar(controller: controller, bloc: bloc)],
);

/// The slim bar over a strip of filter chips.
final RoomsHeaderLook slimHeader = RoomsHeaderLook(
  buildChrome: (controller, bloc) => [
    const SlimHeaderBar(),
    10.hBox,
    ChipFiltersStrip(controller: controller, labels: ThemedHomePage.tabLabels),
    10.hBox,
  ],
);

/// The mico bar: the tab words with a short bar under the active one, the registered header actions and search; no colour of its own.
final RoomsHeaderLook micoHeader = RoomsHeaderLook(
  buildChrome: (controller, bloc) => [MicoHeaderBar(controller: controller)],
  buildTabs: micoPageTabs,
);

/// The place other features draw the header's tab row from (the broadcast page). The args are controller, labels, actions and trailing (see [RoomsHeaderLook.buildTabs]) and fallback, the row the page
/// draws itself when the look chosen has no such row (the default look, the bar and the chips). The words and the ink are the look's, so the page wears the same tabs as the party page of the theme.
const String roomsPageTabsPlace = 'home.page_tabs';

PlaceEntry roomsPageTabsEntry() => PlaceEntry(id: 'rooms', feature: 'voice_rooms', data: {
      'builder': (BuildContext context, Map<String, Object?> args) => RoomsHeaderLooked(
            builder: (context, look) {
              final build = look?.buildTabs;
              if (build == null) return args['fallback']! as Widget;
              return build(
                args['controller']! as TabController,
                args['labels']! as List<String>,
                actions: args['actions'] as Widget Function(Color)?,
                trailing: args['trailing'] as Widget Function(Color)?,
              );
            },
          ),
    });

/// Puts the rooms' own looks of the header into the base's look registry. Idempotent: a logout re-registers the modules.
void registerRoomsHeaderLooks() {
  lookRegistry
    ..register(LookRegistration<RoomsHeaderLook>(point: roomsHeaderPoint, look: roomsHeaderBarGames, value: barGamesHeader))
    ..register(LookRegistration<RoomsHeaderLook>(point: roomsHeaderPoint, look: roomsHeaderSlim, value: slimHeader))
    ..register(LookRegistration<RoomsHeaderLook>(point: roomsHeaderPoint, look: roomsHeaderMico, value: micoHeader))
    ..register(LookRegistration<RoomsHeaderLook>(point: roomsHeaderPoint, look: roomsHeaderSnapy, value: snapyHeader))
    ..register(LookRegistration<RoomsHeaderLook>(point: roomsHeaderPoint, look: roomsHeaderNuo, value: nuoHeader));
}

/// The header look chosen now, or null (the page draws its default). Read where the widget builds.
class RoomsHeaderLooked extends StatelessWidget {
  const RoomsHeaderLooked({super.key, required this.builder});

  final Widget Function(BuildContext context, RoomsHeaderLook? look) builder;

  @override
  Widget build(BuildContext context) => LookBuilder<RoomsHeaderLook>(point: roomsHeaderPoint, builder: builder);
}
