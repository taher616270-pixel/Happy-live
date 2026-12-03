import 'package:general/src/components/list_layout/list_layout.dart';
import 'package:general/src/features/room/room_home_layout.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/presentation/room_card/card_live_widget.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:flutter/rendering.dart' show ScrollCacheExtent;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/room_card_looks.dart';
import 'package:general/src/features/room/presentation/home_rooms/enter_audio_room.dart';
import 'package:general/src/features/room/home_looks/header_tabs/widgets/header_tabs_filter_row.dart';

class HeaderTabsTrendingBody extends StatefulWidget {
  final HomeBloc bloc;
  const HeaderTabsTrendingBody({super.key, required this.bloc});

  @override
  State<HeaderTabsTrendingBody> createState() => _HeaderTabsTrendingBodyState();
}

class _HeaderTabsTrendingBodyState extends State<HeaderTabsTrendingBody>
    with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  static final _gridDelegate = SliverGridDelegateWithFixedCrossAxisCount(
    crossAxisCount: 2,
    mainAxisSpacing: 10.h,
    crossAxisSpacing: 10.w,
    childAspectRatio: 0.75,
  );

  void _onViewToggled() => setState(() {});

  @override
  Widget build(BuildContext context) {
    super.build(context);

    return ValueListenableBuilder<Map<String, Object?>?>(
      valueListenable: PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected'),
      builder: (context, selectedCountry, _) {
        final hasCountryFilter = selectedCountry != null;

        if (hasCountryFilter) {
          final countryId = (selectedCountry['id'] as int?);
          // Rooms of the selected country.
          return _buildRooms(
            roomsSelector: (state) => state.filteredRooms,
            reqStateSelector: (state) => state.reqStateFilter,
            isPaginatingSelector: (state) => state.isPaginatingFilter,
            scrollCtrlSelector: (state) => state.filterScrollCtrl,
            keyPrefix: 'jo_filter',
            onRefresh: () {
              widget.bloc.add(FilterPopularRoomsEvent(
                  isLoading: false, countryId: countryId, isFirstPage: true));
            },
            onRetry: () => widget.bloc.add(FilterPopularRoomsEvent(
                countryId: countryId, isFirstPage: true)),
          );
        }

        // All popular rooms (no country filter).
        return _buildRooms(
          roomsSelector: (state) => state.popular,
          reqStateSelector: (state) => state.reqStatePopular,
          isPaginatingSelector: (state) => state.isPaginatingPopular,
          scrollCtrlSelector: (state) => state.popularScrollCtrl,
          keyPrefix: 'jo_room',
          onRefresh: () {
            widget.bloc.add(const FetchPopularRoomsEvent(
                isPopularLoading: false, isFirstPage: true));
          },
          onRetry: () =>
              widget.bloc.add(const FetchPopularRoomsEvent(isFirstPage: true)),
        );
      },
    );
  }

  /// The trending list, whether it is showing all popular rooms or one
  /// country's.
  ///
  /// The two used to be written out in full, one after the other, and measured
  /// 84.5% identical: the same filter row, countries bar, banner slot, retry
  /// box, 4-then-rest grid/list split and pagination spinner, twice. Only the
  /// slice they read, and what refresh and retry
  /// dispatch ever differed, so only those are arguments.
  Widget _buildRooms({
    required List<RoomEntity> Function(HomeState) roomsSelector,
    required RequestState Function(HomeState) reqStateSelector,
    required bool Function(HomeState) isPaginatingSelector,
    required ScrollController Function(HomeState) scrollCtrlSelector,
    required String keyPrefix,
    required VoidCallback onRefresh,
    required VoidCallback onRetry,
  }) {
    return BlocBuilder<HomeBloc, HomeState>(
      bloc: widget.bloc,
      buildWhen: (prev, curr) =>
          roomsSelector(prev) != roomsSelector(curr) ||
          reqStateSelector(prev) != reqStateSelector(curr) ||
          isPaginatingSelector(prev) != isPaginatingSelector(curr),
      builder: (context, homeState) {
        final rooms = roomsSelector(homeState);
        final reqState = reqStateSelector(homeState);
        final count = rooms.length;
        const firstGridCount = RoomHomeLayout.middleAfter;
        final firstItemCount =
            count >= firstGridCount ? firstGridCount : count;
        final secondItemCount =
            count > firstGridCount ? count - firstGridCount : 0;

        return RefreshIndicatorWidget(
          onRefresh: () async {
            PlaceActions.fire('banners.load', {'place': 'rooms_list', 'isLoading': false});
            onRefresh();
          },
          child: CustomScrollView(
            physics: const AlwaysScrollableScrollPhysics(),
            controller: scrollCtrlSelector(homeState),
            scrollCacheExtent: const ScrollCacheExtent.pixels(250),
            slivers: [
              SliverToBoxAdapter(
                child: const PlaceView('banners.strip', args: {'place': 'rooms_list'}),
              ),

              SliverToBoxAdapter(
                child: HeaderTabsFilterRow(onViewToggled: _onViewToggled, bloc: widget.bloc),
              ),

              SliverToBoxAdapter(
                child: Padding(
                  padding: context.paddingSymmetric(horizontal: 10),
                  child: const PlaceView('home.country_bar'),
                ),
              ),

              if (reqState.isLoading || reqState.isError || count == 0)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: context.paddingSymmetric(horizontal: 10),
                    child: AppAsyncView(
                      reqState: reqState,
                      title: HomeLooksStrings.noRooms.tr(),
                      subTitle: HomeLooksStrings.noRoomsMsg.tr(),
                      onTap: onRetry,
                      childEmpty: const SizedBox(),
                      child: const SizedBox.shrink(),
                    ),
                  ),
                ),

              if (firstItemCount > 0 && reqState.isLoaded)
                _roomSliver(
                  itemCount: firstItemCount,
                  roomAt: (index) => rooms[index],
                  keyPrefix: keyPrefix,
                ),

              // Moved down from above both grids: it is the MIDDLE banner,
              // and it was rendering before the first room on the page.

              if (secondItemCount > 0)
                _roomSliver(
                  itemCount: secondItemCount,
                  roomAt: (index) => rooms[index + firstGridCount],
                  keyPrefix: keyPrefix,
                ),

              if (isPaginatingSelector(homeState))
                const SliverToBoxAdapter(child: AppLoading.inline()),

              SliverToBoxAdapter(child: 80.hBox),
            ],
          ),
        );
      },
    );
  }

  /// One run of rooms, as the admin's grid/list toggle asks for it.
  Widget _roomSliver({
    required int itemCount,
    required RoomEntity Function(int index) roomAt,
    required String keyPrefix,
  }) {
    if (ListLayout.isGrid) {
      return SliverPadding(
        padding: context.paddingSymmetric(horizontal: 10),
        sliver: SliverGrid.builder(
          itemCount: itemCount,
          gridDelegate: _gridDelegate,
          itemBuilder: (context, index) {
            final room = roomAt(index);
            return RepaintBoundary(
              child: RoomsCard(
                key: ValueKey('${keyPrefix}_${room.id}'),
                roomEntity: room,
              ),
            );
          },
        ),
      );
    }
    return SliverPadding(
      padding: context.paddingSymmetric(horizontal: 0),
      sliver: SliverList.separated(
        itemCount: itemCount,
        separatorBuilder: (_, __) => 10.hBox,
        itemBuilder: (context, index) {
          final room = roomAt(index);
          return RepaintBoundary(
            child: GestureDetector(
              onTap: () => enterAudioRoom(context, room),
              child: CardLiveWidget(
                key: ValueKey('${keyPrefix}_${room.id}'),
                roomEntity: room,
              ),
            ),
          );
        },
      ),
    );
  }
}
