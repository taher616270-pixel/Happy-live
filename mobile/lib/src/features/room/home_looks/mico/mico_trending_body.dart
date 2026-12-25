import 'package:flutter/rendering.dart' show ScrollCacheExtent;
import 'package:flutter/scheduler.dart';
import 'package:general/src/components/utd_stream/broadcast_feed.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_grid.dart';
import 'package:general/src/features/room/home_looks/mico/mico_lives_body.dart';
import 'package:general/src/features/room/home_looks/mico/mico_room_row.dart';
import 'package:general/src/features/room/room_card_looks.dart';
import 'package:general/src/features/room/home_looks/mico/mico_top_banner.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';

/// The mico "Most Watched" tab: the voice rows ([MicoRoomRow]) under the top banner (the country bar is on the Discover tab in this look). Which rooms, which request state, the
/// country-filter branch and the refresh set are the other homes' (the country filter swaps the list the bloc fills); only the rows and the
/// banner are mico's.
class MicoTrendingBody extends StatefulWidget {
  const MicoTrendingBody({super.key, required this.bloc, this.grid = false, this.showRooms = true, this.controller, this.bannerAfterRooms, this.banner, this.rowBuilder, this.extraTop, this.sorter, this.newRooms = false, this.gridDelegate, this.gridPadding, this.live, this.bannerSide = MicoGrid.side});

  final HomeBloc bloc;

  /// The list's own scroll controller (the Audio tab keeps one of its own, so it never shares the home tab's); null uses the bloc's.
  final ScrollController? controller;

  /// False: the list draws the live streams only, no audio room and no room placeholder (the Trend tab of the mico home: the rooms are the Audio tab's).
  final bool showRooms;

  /// The two-column cover grid (the Trend tab of the video home) instead of the voice rows (the Audio tab).
  final bool grid;

  /// The V-One theme's home puts the banner between the rows of the grid, after this many rooms, instead of at the top of the list (null: the top, as the mico home).
  final int? bannerAfterRooms;

  /// The side of the rooms under the top banner, which the banner takes so its edges are theirs (the mico grid and rows by default).
  final double bannerSide;

  /// The row a look draws for a room in the list (null: the mico voice row).
  final Widget Function(RoomEntity room, int index)? rowBuilder;

  /// Slivers-free widgets a look puts under the banner and above the rooms (the ranking cards and the filter chips of the Naddy Star home).
  final Widget? extraTop;

  /// How a look orders the rooms it draws (the Naddy Star chips: popular as the list comes, new by the newest room first); null leaves the list as it is.
  final List<RoomEntity> Function(List<RoomEntity> rooms)? sorter;

  /// The rooms created in the last week (the server's `last_create` list the bloc keeps) instead of the popular ones; the country filter does not apply to them.
  final bool newRooms;

  /// The banner of that place in the grid.
  final Widget? banner;

  /// The grid's own delegate and side padding (null: the mico grid's).
  final SliverGridDelegate? gridDelegate;
  final EdgeInsets? gridPadding;

  /// The trending live streams (the live feature's paged list, handed in by the home): tiles of the same grid, right after the audio rooms, with no empty place between. Null: the rooms alone.
  final MicoLiveFeed? live;

  @override
  State<MicoTrendingBody> createState() => _MicoTrendingBodyState();
}

class _MicoTrendingBodyState extends State<MicoTrendingBody> with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  /// The rooms of the grid as ranges: one, or two with the banner between them (after [MicoTrendingBody.bannerAfterRooms] rooms).
  List<(int, int)> _parts(int count) {
    final at = widget.bannerAfterRooms;
    if (at == null || count <= at) return [(0, count)];
    return [(0, at), (at, count)];
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);

    final bloc = widget.bloc;
    return ValueListenableBuilder<Map<String, Object?>?>(
      valueListenable: PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected'),
      builder: (context, selectedCountry, _) {
        final hasCountryFilter = selectedCountry != null && !widget.newRooms;
        return BlocBuilder<HomeBloc, HomeState>(
          bloc: bloc,
          // every list, not only the drawn one: the builder keeps the state it last saw when the tab changes the list (new rooms / popular), so a list that arrived while
          // the other was drawn must not be missed
          buildWhen: (prev, curr) =>
              prev.filteredRooms != curr.filteredRooms ||
              prev.reqStateFilter != curr.reqStateFilter ||
              prev.isPaginatingFilter != curr.isPaginatingFilter ||
              prev.lastCreate != curr.lastCreate ||
              prev.reqStateLastCreate != curr.reqStateLastCreate ||
              prev.isPaginatingLastCreate != curr.isPaginatingLastCreate ||
              prev.popular != curr.popular ||
              prev.reqStatePopular != curr.reqStatePopular ||
              prev.isPaginatingPopular != curr.isPaginatingPopular,
          builder: (context, state) {
            final listed = hasCountryFilter ? state.filteredRooms : (widget.newRooms ? state.lastCreate : state.popular);
            final rooms = widget.sorter?.call(listed) ?? listed;
            final reqState = hasCountryFilter ? state.reqStateFilter : (widget.newRooms ? state.reqStateLastCreate : state.reqStatePopular);
            final isPaginating = hasCountryFilter ? state.isPaginatingFilter : (widget.newRooms ? state.isPaginatingLastCreate : state.isPaginatingPopular);
            final count = rooms.length;

            Widget placeholder() => SliverToBoxAdapter(
              key: const ValueKey('mico_trend_placeholder'),
              child: Padding(
                padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.ten.w),
                child: AppAsyncView(
                  reqState: reqState,
                  title: HomeLooksStrings.noRooms.tr(),
                  subTitle: HomeLooksStrings.noRoomsMsg.tr(),
                  onTap: () => hasCountryFilter
                      ? bloc.add(FilterPopularRoomsEvent(countryId: selectedCountry['id'] as int?, isFirstPage: true))
                      : widget.newRooms
                          ? bloc.add(const FetchLastCreateRoomsEvent(isLastCreateLoading: true, isFirstPage: true))
                          : bloc.add(const FetchPopularRoomsEvent(isFirstPage: true)),
                  childEmpty: const SizedBox(),
                  child: const SizedBox.shrink(),
                ),
              ),
            );

            return RefreshIndicatorWidget(
              onRefresh: () async {
                PlaceActions.fire('banners.load', {'place': 'rooms_list', 'isLoading': false});
                final streams = widget.live?.refresh();
                if (hasCountryFilter) {
                  bloc.add(FilterPopularRoomsEvent(isLoading: false, countryId: selectedCountry['id'] as int?, isFirstPage: true));
                } else if (widget.newRooms) {
                  bloc.add(const FetchLastCreateRoomsEvent(isLastCreateLoading: false, isFirstPage: true));
                } else {
                  bloc.add(const FetchPopularRoomsEvent(isPopularLoading: false, isFirstPage: true));
                }
                if (streams != null) await streams;
              },
              child: CustomScrollView(
                physics: const AlwaysScrollableScrollPhysics(),
                controller: widget.controller ?? (hasCountryFilter ? state.filterScrollCtrl : (widget.newRooms ? state.lastCreateScrollCtrl : state.popularScrollCtrl)),
                scrollCacheExtent: const ScrollCacheExtent.pixels(250),
                slivers: [
                  if (widget.bannerAfterRooms == null) SliverToBoxAdapter(child: MicoTopBanner(side: widget.bannerSide)),
                  if (widget.extraTop != null) SliverToBoxAdapter(child: widget.extraTop),
                  if (widget.live == null) ...[
                    if (reqState.isLoading || reqState.isError || count == 0) placeholder(),
                  ] else
                    ValueListenableBuilder<BroadcastFeedState>(
                      valueListenable: widget.live!.state,
                      builder: (context, feed, _) => !widget.showRooms
                          ? (feed.items.isNotEmpty
                              ? const SliverToBoxAdapter(child: SizedBox.shrink())
                              // the list is still being asked for: a spinner, never "no live broadcast" before the answer is in
                              : feed.request == RequestState.loading || feed.request == RequestState.idle
                                  ? const SliverToBoxAdapter(key: ValueKey('mico_trend_live_loading'), child: AppLoading.inline())
                                  : SliverToBoxAdapter(key: const ValueKey('mico_trend_no_live'), child: MicoLivesBody.args.emptyState!(context)))
                          : reqState.isLoading || reqState.isError || (count == 0 && feed.items.isEmpty) ? placeholder() : const SliverToBoxAdapter(child: SizedBox.shrink()),
                    ),
                  if (widget.grid && widget.live != null)
                    ValueListenableBuilder<BroadcastFeedState>(
                      valueListenable: widget.live!.state,
                      builder: (context, feed, _) {
                        final shown = widget.showRooms && reqState.isLoaded ? count : 0;
                        final streams = feed.items.cast<Map<String, Object?>>();
                        return SliverPadding(
                          padding: widget.gridPadding ?? MicoGrid.sidePadding,
                          sliver: SliverGrid.builder(
                            itemCount: shown + streams.length,
                            gridDelegate: widget.gridDelegate ?? MicoGrid.delegate,
                            itemBuilder: (context, index) {
                              if (index < shown) {
                                return RepaintBoundary(
                                  child: RoomsCard(key: ValueKey('mico_room_${rooms[index].id}'), roomEntity: rooms[index], isShowSVGA: MicoGrid.showsFrame(index), rank: index + 1),
                                );
                              }
                              if (index >= shown + streams.length - 4) {
                                SchedulerBinding.instance.addPostFrameCallback((_) => widget.live!.loadMore());
                              }
                              final room = streams[index - shown];
                              return RepaintBoundary(child: Places.read<Widget Function(Map<String, Object?>, VoidCallback)>('live.slice', 'card')?.call(room, () => MicoLiveFeed.enter(context, room)) ??
                                  MicoLivesBody.args.buildCard?.call(room, index, () => MicoLiveFeed.enter(context, room)) ??
                                  const SizedBox.shrink());
                            },
                          ),
                        );
                      },
                    ),
                  if (count > 0 && reqState.isLoaded && widget.grid && widget.live == null) ...[
                    for (final (i, (from, to)) in _parts(count).indexed) ...[
                      SliverPadding(
                        padding: widget.gridPadding ?? MicoGrid.sidePadding,
                        sliver: SliverGrid.builder(
                          itemCount: to - from,
                          gridDelegate: widget.gridDelegate ?? MicoGrid.delegate,
                          itemBuilder: (context, k) {
                            final index = from + k;
                            return RepaintBoundary(
                              child: RoomsCard(
                                key: ValueKey('mico_room_${rooms[index].id}'),
                                roomEntity: rooms[index],
                                isShowSVGA: MicoGrid.showsFrame(index),
                                rank: index + 1,
                              ),
                            );
                          },
                        ),
                      ),
                      if (i == 0 && widget.banner != null) SliverToBoxAdapter(child: widget.banner),
                    ],
                  ],
                  if (count > 0 && reqState.isLoaded && !widget.grid)
                    SliverList.builder(
                      itemCount: count,
                      itemBuilder: (context, index) => RepaintBoundary(
                        child: widget.rowBuilder?.call(rooms[index], index) ?? MicoRoomRow(key: ValueKey('mico_room_${rooms[index].id}'), roomEntity: rooms[index]),
                      ),
                    ),
                  if (isPaginating) const SliverToBoxAdapter(child: AppLoading.inline()),
                  SliverToBoxAdapter(child: SizedBox(height: HomeLooksSpace.ninety.h)),
                ],
              ),
            );
          },
        );
      },
    );
  }
}
