import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/home_actions_row.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_header_bar.dart';
import 'package:general/src/features/room/home_looks/shared/themed_home_page.dart';
import 'package:general/src/features/room/home_looks/snapy/snapy_colors.dart';
import 'package:general/src/features/room/home_looks/snapy/snapy_global_sheet.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/room_assets.dart';

/// The Snapy home header (DESIGN.md 2.2, the owner's reference 2026-11-27): on the wash of the page, in one row the tab words at the start (the active one big and bold with a short bar under it,
/// the others quieter), the actions the features registered (the ranking trophy in the picture of the design, start a live) and, last, the region (a globe, "Global" or the country picked, an
/// arrow: it opens the sheet of countries from the top and a pick filters this page); under them a search capsule as wide as the page. The ink is the palette's own for a tab on the wash,
/// held at 4.5:1 by the palette's test.
class SnapyHeaderBar extends StatelessWidget {
  const SnapyHeaderBar({super.key, required this.controller, this.bloc});

  final TabController controller;

  /// The home's bloc: the country picked on the "Global" sheet asks it for that country's rooms (null: the app's one).
  final HomeBloc? bloc;

  @override
  Widget build(BuildContext context) {
    final c = snapyColors();
    // the ink that reads on the header picture of the theme (it says it with the file); the palette's own ink when no theme brings a picture
    final paint = PageHeaderPaint.current();
    final ink = paint?.ink ?? c.onHeader;
    final idle = paint?.idle ?? c.onHeaderIdle;
    return Padding(
      padding: EdgeInsetsDirectional.only(start: HomeLooksSpace.four.w, end: HomeLooksSpace.eight.w, top: HomeLooksSpace.four.h),
      child: Column(
        children: [
          Row(
            children: [
              Expanded(child: MicoTabStrip(controller: controller, labels: HomeTabLabels.of(context), ink: ink, idle: idle, gap: HomeLooksSpace.four, activeSize: 17, idleSize: 14)),
              HomeActionsRow(
                color: ink,
                size: 24.h,
                // the reference has the trophy alone on the row (the go-live camera is the broadcast page's): beside Global the three tabs need the room (360 and 390 dp)
                glyphs: {
                  'ranking': (color, size) => SizedBox(
                        key: const ValueKey('snapy_ranking'),
                        width: size,
                        height: size,
                        child: Image.asset(RoomAssets.snapyRank, fit: BoxFit.contain, errorBuilder: (_, __, ___) => Icon(Icons.emoji_events, color: color, size: size)),
                      ),
                },
              ),
              _Region(ink: ink, bloc: bloc),
            ],
          ),
          SizedBox(height: HomeLooksSpace.six.h),
          Row(children: [Expanded(child: _SearchCapsule(ink: ink))]),
          SizedBox(height: HomeLooksSpace.ten.h),
        ],
      ),
    );
  }
}

/// The tab row of the Snapy header for another page of the same look (the broadcast page): the strip (the same sizes), then the page's actions and its trailing widget ("Global"), in the ink that reads on the header.
Widget snapyPageTabs(TabController controller, List<String> labels, {Widget Function(Color ink)? actions, Widget Function(Color ink)? trailing}) {
  final c = snapyColors();
  final paint = PageHeaderPaint.current();
  final ink = paint?.ink ?? c.onHeader;
  final idle = paint?.idle ?? c.onHeaderIdle;
  return Padding(
    padding: EdgeInsetsDirectional.only(start: HomeLooksSpace.four.w, end: HomeLooksSpace.eight.w, top: HomeLooksSpace.four.h, bottom: HomeLooksSpace.eight.h),
    child: Row(
      children: [
        Expanded(child: MicoTabStrip(controller: controller, labels: labels, ink: ink, idle: idle, gap: HomeLooksSpace.four, activeSize: 17, idleSize: 14)),
        if (actions != null) actions(ink),
        if (trailing != null) trailing(ink),
      ],
    ),
  );
}

/// The region ("Global"): opens the sheet of countries from the top; the country picked filters the page that is open ([showSnapyGlobalSheet]).
class _Region extends StatelessWidget {
  const _Region({required this.ink, this.bloc});

  final HomeBloc? bloc;

  /// The ink that reads on the header picture.
  final Color ink;

  @override
  Widget build(BuildContext context) {
    final text = TextStyle(color: ink, fontSize: HomeLooksFont.thirteen.sp, fontWeight: FontWeight.w600);
    return Semantics(
      button: true,
      child: InkWell(
        key: const ValueKey('snapy_region'),
        borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r),
        onTap: () => showSnapyGlobalSheet(context, bloc: bloc),
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.four.w, vertical: HomeLooksSpace.eight.h),
          child: ValueListenableBuilder<Map<String, Object?>?>(
            valueListenable: PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected'),
            builder: (context, selected, _) {
              final name = selected == null ? null : AppLanguage.pickLocalized(selected['name'] as String?, selected['nameEn'] as String?);
              return Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Image.asset(RoomAssets.snapyRegion, width: 20.h, height: 20.h, fit: BoxFit.contain, errorBuilder: (_, __, ___) => Icon(Icons.public, color: ink, size: 20.h)),
                  SizedBox(width: HomeLooksSpace.four.w),
                  ConstrainedBox(
                    constraints: BoxConstraints(maxWidth: 56.w),
                    child: Text(name != null && name.isNotEmpty ? name : HomeLooksStrings.global.tr(), maxLines: 1, overflow: TextOverflow.ellipsis, style: text),
                  ),
                  Icon(Icons.arrow_drop_down, color: ink, size: 18.h),
                ],
              );
            },
          ),
        ),
      ),
    );
  }
}

/// The search capsule under the tabs: as wide as the page, a magnifier at the start and the hint; a tap opens the search page.
class _SearchCapsule extends StatelessWidget {
  const _SearchCapsule({required this.ink});

  /// The ink that reads on the header picture: the capsule is that ink at a fraction (a little transparent, taking the colour of the picture), see [SnapySearchOnHeader].
  final Color ink;

  static const double height = 36;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsetsDirectional.only(start: HomeLooksSpace.eight.w),
      child: InkWell(
        key: const ValueKey('snapy_search'),
        borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r),
        onTap: () => Navigator.pushNamed(context, Routes.searchScreen),
        child: Container(
          height: height.h,
          padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.twelve.w),
          decoration: BoxDecoration(
            color: ink.withValues(alpha: SnapySearchOnHeader.fill),
            border: Border.all(color: ink.withValues(alpha: SnapySearchOnHeader.border)),
            borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r),
          ),
          child: Row(
            children: [
              Icon(Icons.search, color: ink.withValues(alpha: SnapySearchOnHeader.text), size: 20.h),
              SizedBox(width: HomeLooksSpace.eight.w),
              Expanded(child: Text(StringManager.search.tr(), maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: ink.withValues(alpha: SnapySearchOnHeader.text), fontSize: HomeLooksFont.thirteen.sp))),
            ],
          ),
        ),
      ),
    );
  }
}
