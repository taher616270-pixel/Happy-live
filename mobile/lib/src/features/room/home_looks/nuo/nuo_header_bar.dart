import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/home_actions_row.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_header_bar.dart';
import 'package:general/src/features/room/home_looks/shared/palette_home_colors.dart';
import 'package:general/src/features/room/home_looks/shared/themed_home_page.dart';
import 'package:general/src/features/room/room_assets.dart';

/// The tab row of the Naddy Star header for another page of the same look (the broadcast page): the strip, then the page's actions and its trailing widget, on the purple, in the palette's ink.
Widget nuoPageTabs(TabController controller, List<String> labels, {Widget Function(Color ink)? actions, Widget Function(Color ink)? trailing}) {
  final c = paletteHomeColors();
  return Padding(
    padding: EdgeInsetsDirectional.only(start: HomeLooksSpace.four.w, end: HomeLooksSpace.eight.w, top: HomeLooksSpace.four.h, bottom: HomeLooksSpace.eight.h),
    child: Row(
      children: [
        Expanded(child: MicoTabStrip(controller: controller, labels: labels, ink: c.onHeader, idle: c.onHeaderIdle)),
        if (actions != null) actions(c.onHeader),
        if (trailing != null) trailing(c.onHeader),
      ],
    ),
  );
}

/// The Naddy Star home header: on the purple of the palette, the tab words at the start (the active one big and bold with a short bar under it) and at the end the search glass in their own
/// picture and the actions the features registered (the ranking trophy, start a live). The ink is the palette's own for a tab on the purple (white, held at 4.5:1 by the palette's test).
class NuoHeaderBar extends StatelessWidget {
  const NuoHeaderBar({super.key, required this.controller});

  final TabController controller;

  @override
  Widget build(BuildContext context) {
    final c = paletteHomeColors();
    return Padding(
      padding: EdgeInsetsDirectional.only(start: HomeLooksSpace.four.w, end: HomeLooksSpace.eight.w, top: HomeLooksSpace.four.h, bottom: HomeLooksSpace.eight.h),
      child: Row(
        children: [
          Expanded(child: MicoTabStrip(controller: controller, labels: HomeTabLabels.of(context), ink: c.onHeader, idle: c.onHeaderIdle)),
          Semantics(
            button: true,
            child: InkResponse(
              key: const ValueKey('nuo_search'),
              onTap: () => Navigator.pushNamed(context, Routes.searchScreen),
              child: Padding(
                padding: EdgeInsets.all(HomeLooksSpace.six.w),
                child: Image.asset(RoomAssets.naddySearch, width: 28.h, height: 28.h, fit: BoxFit.contain, errorBuilder: (_, __, ___) => Icon(Icons.search, color: c.onHeader, size: 24.h)),
              ),
            ),
          ),
          HomeActionsRow(
            color: c.onHeader,
            size: 24.h,
            exclude: const {'ranking'},
            // The Naddy Star theme's header has the house (the user's own room) and the search glass only: the ranking trophy is not here (the ranking is the cards on the tab),
            // and the house is the Naddy Star theme's own picture, the same size as the glass; the owner changes either from the panel
            glyphs: {
              'start_live': (color, size) => Image.asset(RoomAssets.naddyOpenRoom, key: const ValueKey('nuo_open_room'), width: size * 1.15, height: size * 1.15, fit: BoxFit.contain, errorBuilder: (_, __, ___) => Icon(Icons.home_outlined, color: color, size: size)),
            },
          ),
        ],
      ),
    );
  }
}
