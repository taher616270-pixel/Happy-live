import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart' show HomeTabBodyArgs;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/live_slice.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/presentation/home/live_global_button.dart';
import 'package:general/src/features/live/presentation/home/live_no_streams_now.dart';
import 'package:general/src/features/live/presentation/home/live_page_start_button.dart';

/// The place the rooms' header draws its tab row from (its owner is `voice_rooms`; the text is the same on both sides).
const String livePageTabsPlace = 'home.page_tabs';

/// The page of the broadcast tab of the bottom bar (a look that gives the broadcast a bar icon of its own draws it): no title (the bar's icon already says "Live"), the tab row of the theme's party page
/// (Follow, the people the reader follows who are on air, and Trend, the most watched now) with the coloured camera that starts a broadcast beside it and "Global" at the end, which opens the
/// countries that have a stream on air. Each tab is the live card grid ([LiveSlices.body]). The tab words are the names the voice rooms' home uses for the same two lists.
class LivePage extends StatefulWidget {
  const LivePage({super.key});

  @override
  State<LivePage> createState() => _LivePageState();
}

class _LivePageState extends State<LivePage> with SingleTickerProviderStateMixin {
  late final TabController _tabs = TabController(length: 2, vsync: this);

  @override
  void dispose() {
    _tabs.dispose();
    super.dispose();
  }

  static const HomeTabBodyArgs _args = HomeTabBodyArgs(horizontalPadding: AppSpace.sm);

  @override
  Widget build(BuildContext context) {
    Widget body(LiveSlice slice) => LiveSlices.body(slice, _args) ?? const LiveNoStreamsNow();
    return AppScaffold(
      headerMode: HeaderMode.main,
      appBar: AppTopBar(
        height: 0,
        automaticallyImplyLeading: false,
        bottom: _LivePageTabs(controller: _tabs, labels: [LiveStrings.follow.tr(), LiveStrings.trend.tr()]),
      ),
      body: AppTabPages(controller: _tabs, children: [body(LiveSlice.follow), body(LiveSlice.trend)]),
    );
  }
}

/// The tab row under the status bar: the theme's own (the place above) or, with no theme row, the kit's tab bar with the same camera and "Global".
class _LivePageTabs extends StatelessWidget implements PreferredSizeWidget {
  const _LivePageTabs({required this.controller, required this.labels});

  final TabController controller;
  final List<String> labels;

  @override
  Size get preferredSize => Size.fromHeight(60.h);

  @override
  Widget build(BuildContext context) {
    Widget actions(Color ink) => LivePageStartButton(ink: ink);
    Widget trailing(Color ink) => LiveGlobalButton(ink: ink);
    final fallback = Padding(
      padding: EdgeInsetsDirectional.only(start: AppSpace.xs.w, end: AppSpace.sm.w, top: AppSpace.xs.h),
      child: Row(
        children: [
          Expanded(child: AppTabBar(kind: AppTabKind.onHeader, controller: controller, labels: labels)),
          actions(PageHeaderPaint.barInk),
          trailing(PageHeaderPaint.barInk),
        ],
      ),
    );
    return SizedBox(
      height: preferredSize.height,
      child: Places.entries(livePageTabsPlace).isEmpty
          ? fallback
          : PlaceView(livePageTabsPlace, args: {'controller': controller, 'labels': labels, 'actions': actions, 'trailing': trailing, 'fallback': fallback}),
    );
  }
}
