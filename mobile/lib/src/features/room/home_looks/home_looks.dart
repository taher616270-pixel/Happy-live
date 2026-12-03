import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/room/home_looks/chip_filters/chip_filters_home_page.dart';
import 'package:general/src/features/room/home_looks/header_tabs/header_tabs_home_page.dart';
import 'package:general/src/features/room/home_looks/mico/mico_backdrop.dart';
import 'package:general/src/features/room/home_looks/mico/mico_home_page.dart';
import 'package:general/src/features/room/home_looks/nuo/nuo_home_page.dart';
import 'package:general/src/features/room/home_looks/snapy/snapy_home_page.dart';
import 'package:general/src/features/room/presentation/home/view/home_page.dart';

/// The page the rooms tab draws. The rooms own the point and every way of drawing it; `Modules/VoiceRooms/feature.json` declares the
/// same text with the ways it can look (slot `theme_looks`), and the themes feature only picks one of them by name. `classic` is the
/// default (the rooms' own [HomePage]) and is never registered.
const String roomsHomePoint = 'voice_rooms.home';

/// How a look draws the page: a builder, called where the page is built.
typedef RoomsHomeLook = Widget Function();

/// The ids the server declares for [roomsHomePoint] besides `classic`.
const String roomsHomeStickyTabs = 'sticky_tabs';
const String roomsHomeHeaderTabs = 'header_tabs';
const String roomsHomeChipFilters = 'chip_filters';
const String roomsHomeMico = 'mico';
const String roomsHomeSnapy = 'snapy';
const String roomsHomeNuo = 'nuo';

/// Puts the rooms' own looks of the home into the base's look registry. Idempotent: a logout re-registers the modules.
void registerRoomsHomeLooks() {
  lookRegistry
    ..register(const LookRegistration<RoomsHomeLook>(point: roomsHomePoint, look: roomsHomeStickyTabs, value: _stickyTabs))
    ..register(const LookRegistration<RoomsHomeLook>(point: roomsHomePoint, look: roomsHomeHeaderTabs, value: _headerTabs))
    ..register(const LookRegistration<RoomsHomeLook>(point: roomsHomePoint, look: roomsHomeChipFilters, value: _chipFilters))
    ..register(const LookRegistration<RoomsHomeLook>(point: roomsHomePoint, look: roomsHomeMico, value: _mico))
    ..register(const LookRegistration<RoomsHomeLook>(point: roomsHomePoint, look: roomsHomeSnapy, value: _snapy))
    ..register(const LookRegistration<RoomsHomeLook>(point: roomsHomePoint, look: roomsHomeNuo, value: _nuo));
  registerMicoBandPlace();
}

Widget _stickyTabs() => const HomePage(sticky: true);

Widget _headerTabs() => const HeaderTabsHomePage();

Widget _chipFilters() => const ChipFiltersHomePage();

Widget _mico() => const MicoHomePage();

Widget _snapy() => const SnapyHomePage();

Widget _nuo() => const NuoHomePage();

/// The rooms tab in the look chosen now: the registered builder, or the classic [HomePage] when none is chosen (or nobody registered the
/// chosen one). Draws again when the active theme changes.
class RoomsHomeLooked extends StatelessWidget {
  const RoomsHomeLooked({super.key});

  @override
  Widget build(BuildContext context) => LookBuilder<RoomsHomeLook>(
        point: roomsHomePoint,
        builder: (context, look) => look?.call() ?? const HomePage(),
      );
}
