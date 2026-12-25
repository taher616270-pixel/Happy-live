import 'package:general/src/features/room/presentation/home_rooms/view/rooms_empty_state.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/components/list_layout/list_layout.dart';
import 'package:general/src/features/room/presentation/room_card/card_live_widget.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/countries_body.dart';
import 'dart:io';

import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/home_actions_row.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/room_card_looks.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/top_three_room_body.dart';

class AllViewBody extends StatefulWidget {
  AllViewBody({super.key, HomeBloc? bloc}) : bloc = bloc ?? di<HomeBloc>();

  final HomeBloc bloc;

  @override
  State<AllViewBody> createState() => _AllViewBodyState();
}

class _AllViewBodyState extends State<AllViewBody>
    with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  /// The request ended and brought no room: an empty list (RequestState.empty) or an answer without a list (loaded, nothing in it).
  static bool _answeredWithNoRooms(RequestState state) => state.isEmpty || state.isLoaded;

  // Cache grid delegates
  static const _gridDelegate = SliverGridDelegateWithFixedCrossAxisCount(
    crossAxisCount: 2,
    mainAxisSpacing: 12,
    crossAxisSpacing: 12,
    childAspectRatio: 0.9,
  );

  static const _listGridDelegate = SliverGridDelegateWithFixedCrossAxisCount(
    crossAxisCount: 2,
    mainAxisSpacing: 5,
    crossAxisSpacing: 5,
    childAspectRatio: 0.9,
  );

  @override
  Widget build(BuildContext context) {
    super.build(context); // Required for AutomaticKeepAliveClientMixin

    // Country selection drives an in-place filter: when a country is selected
    // the body shows the filtered rooms + country banners, otherwise it shows
    // the popular rooms + home banners (same layout, switched data source).
    return ValueListenableBuilder<Map<String, Object?>?>(
      valueListenable: PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected'),
      builder: (context, selectedCountry, _) {
        final hasCountryFilter = selectedCountry != null;
        return _buildBody(context, hasCountryFilter, selectedCountry);
      },
    );
  }

  Widget _buildBody(
    BuildContext context,
    bool hasCountryFilter,
    Map<String, Object?>? selectedCountry,
  ) {
    return BlocBuilder<HomeBloc, HomeState>(
      bloc: widget.bloc,
      buildWhen: (previous, current) =>
          previous.popular != current.popular ||
          previous.reqStatePopular != current.reqStatePopular ||
          previous.isPaginatingPopular != current.isPaginatingPopular ||
          previous.filteredRooms != current.filteredRooms ||
          previous.reqStateFilter != current.reqStateFilter ||
          previous.isPaginatingFilter != current.isPaginatingFilter,
      builder: (context, homeState) {
        final popular =
            hasCountryFilter ? homeState.filteredRooms : homeState.popular;
        final isPaginating = hasCountryFilter
            ? homeState.isPaginatingFilter
            : homeState.isPaginatingPopular;
        final scrollCtrl = hasCountryFilter
            ? homeState.filterScrollCtrl
            : homeState.popularScrollCtrl;
        final total = popular.length;
        // An empty list is not RequestState.loaded: handleLoadedResponse answers RequestState.empty for it, which is the state the server's empty page ends in
        final showEmpty = total == 0 && _answeredWithNoRooms(hasCountryFilter ? homeState.reqStateFilter : homeState.reqStatePopular);
        // The request failed and there is nothing to show: a blank page reads as "the feature is gone", so say it and offer the retry.
        final showFailed = total == 0 && (hasCountryFilter ? homeState.reqStateFilter : homeState.reqStatePopular).isError;

        // Pre-calculate top rooms count
        final topCount = ListLayout.isGrid ? 4 : 3;
        final topThreeRooms =
            total <= topCount ? popular : popular.take(topCount).toList();

        // Calculate item count for the rooms list (rooms after top 3 + 1 for carousel)
        final roomsItemCount = total <= topCount ? 0 : (total - topCount);

        return RefreshIndicatorWidget(
          onRefresh: () async {
            if (hasCountryFilter) {
              final countryId = (selectedCountry?['id'] as int?);
              widget.bloc.add(FilterPopularRoomsEvent(
                isLoading: false,
                isFirstPage: true,
                countryId: countryId,
              ));
              PlaceActions.fire('banners.load', {'place': 'rooms_list'});
              return;
            }
            PlaceActions.fire('country.picker', {'op': 'refresh_categories'});
            PlaceActions.fire('banners.load', {'place': 'rooms_list'});
            widget.bloc.add(
              const FetchPopularRoomsEvent(
                isPopularLoading: true,
                isFirstPage: true,
              ),
            );
          },
          child: CustomScrollView(
            physics: const AlwaysScrollableScrollPhysics(),
            controller: scrollCtrl,
            slivers: [
              // the banner draws its own side margin; the gap under it to the ranking is the kit's
              const SliverToBoxAdapter(
                child: PlaceView('banners.strip', args: {'place': 'rooms_list'}),
              ),
              SliverToBoxAdapter(child: AppSpace.md.hBox),
              const SliverToBoxAdapter(
                child: HomeActionsRow(placement: HomeActionPlacement.body),
              ),

              ListLayout.isGrid
                  ? BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
                      bloc: di<FetchUserDataBloc>(),
                      buildWhen: (previous, current) =>
                          previous.reqState != current.reqState,
                      builder: (context, userState) {
                        final isLoaded =
                            userState.reqState == RequestState.loaded;
                        return SliverPadding(
                          padding: context.paddingOnly(
                            bottom: 10.h,
                            end: 8.w,
                            top: 10.h,
                            start: 8.w,
                          ),
                          sliver: SliverGrid.builder(
                            itemCount: topThreeRooms.length,
                            gridDelegate: _gridDelegate,
                            itemBuilder: (context, index) => RepaintBoundary(
                              child: RoomsCard(
                                onTap: () {
                                  if (isLoaded) {
                                    Places.call('room.enter', {'context': context, 'room': topThreeRooms[index], 'isLive': false});
                                  }
                                },
                                roomEntity: topThreeRooms[index],
                                isShowSVGA: true,
                                rank: index + 1,
                              ),
                            ),
                          ),
                        );
                      },
                    )
                  : SliverToBoxAdapter(
                      // with no room the podium would only be a blank 32% of the screen, which pushed the empty block down: the block takes its place
                      child: showEmpty ? const SizedBox.shrink() : TopThreeRoomBody(rooms: topThreeRooms),
                    ),
              if (!kIsWeb && Platform.isIOS) SliverToBoxAdapter(child: AppSpace.md.hBox),
              const SliverToBoxAdapter(child: CountriesBody()),
              SliverToBoxAdapter(
                child: AppSpace.md.hBox,
              ),
              // The server answered and there is not a room to show: the kit's empty state (as the bag's), the texts the translation's, in the space under the banner
              if (showFailed)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: context.paddingSymmetric(horizontal: 12, vertical: 20),
                    child: AppAsyncView(
                      reqState: hasCountryFilter ? homeState.reqStateFilter : homeState.reqStatePopular,
                      title: RoomStrings.noRooms.tr(),
                      subTitle: RoomStrings.noRoomsMsg.tr(),
                      onTap: () => widget.bloc.add(const FetchPopularRoomsEvent(isPopularLoading: true, isFirstPage: true)),
                      child: const SizedBox.shrink(),
                    ),
                  ),
                ),
              if (showEmpty)
                // straight under the ranking with the kit's section gap over it, as the empty broadcasts list does (not centred in what is left, which sent it to the bottom)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: EdgeInsets.only(top: AppSpace.section.h, bottom: AppSpace.section.h),
                    child: RoomsEmptyState(
                      title: RoomStrings.noRoomsNow.tr(),
                      message: RoomStrings.noRoomsNowSub.tr(),
                    ),
                  ),
                ),
              // Use SliverList instead of ListView inside SliverToBoxAdapter for better performance
              if (roomsItemCount > 0)
                ListLayout.isGrid
                    ? BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
                        bloc: di<FetchUserDataBloc>(),
                        buildWhen: (previous, current) =>
                            previous.reqState != current.reqState,
                        builder: (context, userState) {
                          final isLoaded =
                              userState.reqState == RequestState.loaded;
                          return SliverPadding(
                            padding: context.paddingOnly(
                              bottom: 70.h,
                              end: 10.w,
                              start: 10.w,
                            ),
                            sliver: SliverGrid.builder(
                              itemCount: roomsItemCount,
                              gridDelegate: _listGridDelegate,
                              itemBuilder: (context, index) {
                                final roomIndex = index + topCount;
                                if (roomIndex >= total) {
                                  return const SizedBox.shrink();
                                }

                                final room = popular[roomIndex];
                                return RepaintBoundary(
                                  child: RoomsCard(
                                    onTap: () {
                                      if (isLoaded) {
                                        Places.call('room.enter', {'context': context, 'room': room, 'isLive': false});
                                      }
                                    },
                                    roomEntity: room,
                                  ),
                                );
                              },
                            ),
                          );
                        },
                      )
                    : BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
                        bloc: di<FetchUserDataBloc>(),
                        buildWhen: (previous, current) =>
                            previous.reqState != current.reqState,
                        builder: (context, userState) {
                          final isLoaded =
                              userState.reqState == RequestState.loaded;
                          return SliverPadding(
                            padding: context.paddingOnly(bottom: 70),
                            sliver: SliverList.separated(
                              itemCount: roomsItemCount,
                              separatorBuilder: (context, index) => AppSpace.md.hBox,
                              itemBuilder: (context, index) {
                                final roomIndex = index + topCount;
                                if (roomIndex >= total) {
                                  return const SizedBox.shrink();
                                }

                                final room = popular[roomIndex];
                                return RepaintBoundary(
                                  child: MultiTapCard(
                                    onTap: () {
                                      if (isLoaded) {
                                        Places.call('room.enter', {'context': context, 'room': room, 'isLive': room.streamType == "live"});
                                      }
                                    },
                                    child: CardLiveWidget(
                                      roomEntity: room,
                                      index: roomIndex,
                                    ),
                                  ),
                                );
                              },
                            ),
                          );
                        },
                      )
              else
                SliverPadding(
                  padding: context.paddingOnly(bottom: 70),
                  sliver: const SliverToBoxAdapter(child: SizedBox.shrink()),
                ),
              if (isPaginating)
                const SliverToBoxAdapter(
                  child: AppLoading.inline(),
                ),
            ],
          ),
        );
      },
    );
  }
}
