import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_backdrop.dart';
import 'package:general/src/features/room/home_looks/mico/mico_band.dart';
import 'package:general/src/features/room/home_looks/mico/mico_header_bar.dart' show MicoActionCell, MicoActionSlot, MicoHeaderActions, MicoTabStrip, micoStartRoomGlyph;
import 'package:general/src/features/room/home_looks/mico/mico_new_rooms_body.dart';
import 'package:general/src/features/room/home_looks/mico/mico_related_body.dart';
import 'package:general/src/features/room/presentation/home_actions/start_live_home_action.dart' show startLiveActionId, startLiveHomeAction;
import 'package:general/src/core/base/slots.dart' show HomeActionStyle;
import 'package:general/src/features/room/home_looks/mico/mico_trending_body.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';

/// The mico Audio tab of the bottom bar: three tabs like the home's, all voice rooms as the mico rows: Follow (the rooms of the people the reader
/// follows), Trend (the popular rooms) and New (the rooms opened in the last days). The rooms and their paging are the home bloc's; the page keeps a scroll
/// controller of its own for Trend so it never shares the home tab's, and asks the bloc for the next page itself.
class MicoAudioPage extends StatefulWidget {
  const MicoAudioPage({super.key});

  @override
  State<MicoAudioPage> createState() => _MicoAudioPageState();
}

class _MicoAudioPageState extends State<MicoAudioPage> with SingleTickerProviderStateMixin {
  late final TabController _tabs = TabController(length: 3, vsync: this, initialIndex: 1);
  final HomeBloc _bloc = di<HomeBloc>();
  final ScrollController _scroll = ScrollController();

  @override
  void initState() {
    super.initState();
    if (!_bloc.state.reqStatePopular.isLoaded) {
      _bloc.add(const FetchPopularRoomsEvent(isPopularLoading: true));
    }
    _scroll.addListener(_onScroll);
    _tabs.addListener(_onTab);
  }

  /// Follow is fetched the first time its tab opens (the home page owns that fetch for the home's Follow tab; this page is not under it).
  void _onTab() {
    if (_tabs.index == 0 && !_bloc.state.reqStateFollow.isLoaded) _bloc.add(const FetchFollowRoomsEvent());
  }

  void _onScroll() => handleScrollListener(
        controller: _scroll,
        currentPage: _bloc.state.popularCurrentPage,
        lastPage: _bloc.state.popularLastPage,
        fun: () => _bloc.add(const FetchPopularRoomsEvent(isPopularLoading: false)),
      );

  @override
  void dispose() {
    _tabs
      ..removeListener(_onTab)
      ..dispose();
    _scroll
      ..removeListener(_onScroll)
      ..dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => MicoBackdrop(
        child: AppScaffold(
          showAppBar: false,
          backgroundColor: ColorManager.transparent,
          body: SafeArea(
            bottom: false,
            child: Column(
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Padding(
                        padding: EdgeInsetsDirectional.only(start: HomeLooksSpace.four.w, top: HomeLooksSpace.four.h),
                        child: SizedBox(
                          height: HomeLooksSpace.forty.h,
                          child: MicoTabStrip(
                            controller: _tabs,
                            labels: [HomeLooksStrings.micoFollow.tr(), HomeLooksStrings.trend.tr(), HomeLooksStrings.nuoNew.tr()],
                            ink: MicoBand.ink,
                            idle: MicoBand.fadedInk,
                          ),
                        ),
                      ),
                    ),
                    // the strip's own 6 of air; the cell brings the other 6, as on the broadcast page's header
                    SizedBox(width: MicoActionCell.air.w),
                    // the same three as the broadcast page, this page's opener being the user's room
                    Padding(
                      padding: EdgeInsetsDirectional.only(end: HomeLooksSpace.eight.w),
                      child: MicoHeaderActions(
                        opener: MicoActionSlot(
                          child: HomeActionStyle(
                            color: MicoBand.ink,
                            size: 24.h,
                            glyphs: const {startLiveActionId: micoStartRoomGlyph},
                            child: Builder(builder: startLiveHomeAction.builder),
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
                Expanded(
                  child: AppTabPages(
                    controller: _tabs,
                    children: [
                      MicoRelatedBody(bloc: _bloc),
                      MicoTrendingBody(bloc: _bloc, controller: _scroll),
                      MicoNewRoomsBody(bloc: _bloc),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      );
}
