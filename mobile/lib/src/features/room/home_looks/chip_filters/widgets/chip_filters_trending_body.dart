import 'package:general/src/features/room/room_home_layout.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:flutter/rendering.dart' show ScrollCacheExtent;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/room_card_looks.dart';

/// Zujaji (NEXO) "Popular" chip body — the 2-column room grid with the
/// "POPULAR EVENTS" banner slot on top ([CarouselWidget] bound to
/// [GetCarouselBloc]'s `homeMiddle` source, same as HeaderTabsTrendingBody).
/// Includes the shared [TopCountriesBar] (countries with the most active
/// rooms): tapping a chip switches the grid to the country-filtered rooms,
/// tapping it again (or "Recommended" in the dialog) clears the filter.
class ChipFiltersTrendingBody extends StatefulWidget {
  final HomeBloc bloc;
  const ChipFiltersTrendingBody({super.key, required this.bloc});

  @override
  State<ChipFiltersTrendingBody> createState() => _ChipFiltersTrendingBodyState();
}

class _ChipFiltersTrendingBodyState extends State<ChipFiltersTrendingBody>
    with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  static final _gridDelegate = SliverGridDelegateWithFixedCrossAxisCount(
    crossAxisCount: 2,
    mainAxisSpacing: 10.h,
    crossAxisSpacing: 10.w,
    childAspectRatio: 0.75,
  );

  @override
  Widget build(BuildContext context) {
    super.build(context);

    final bloc = widget.bloc;
    return ValueListenableBuilder<Map<String, Object?>?>(
      valueListenable: PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected'),
      builder: (context, selectedCountry, _) {
        final hasCountryFilter = selectedCountry != null;
        return BlocBuilder<HomeBloc, HomeState>(
          bloc: bloc,
          buildWhen: (prev, curr) => hasCountryFilter
              ? prev.filteredRooms != curr.filteredRooms ||
                  prev.reqStateFilter != curr.reqStateFilter ||
                  prev.isPaginatingFilter != curr.isPaginatingFilter
              : prev.popular != curr.popular ||
                  prev.reqStatePopular != curr.reqStatePopular ||
                  prev.isPaginatingPopular != curr.isPaginatingPopular,
          builder: (context, state) {
            final rooms = hasCountryFilter ? state.filteredRooms : state.popular;
            final reqState =
                hasCountryFilter ? state.reqStateFilter : state.reqStatePopular;
            final isPaginating = hasCountryFilter
                ? state.isPaginatingFilter
                : state.isPaginatingPopular;
            final count = rooms.length;
            final firstCount = count < RoomHomeLayout.middleAfter
                ? count
                : RoomHomeLayout.middleAfter;
            final secondCount = count - firstCount;

            return RefreshIndicatorWidget(
              onRefresh: () async {
                PlaceActions.fire('banners.load', {'place': 'rooms_list', 'isLoading': false});
                if (hasCountryFilter) {
                  final countryId = (selectedCountry['id'] as int?);
                  bloc.add(FilterPopularRoomsEvent(
                      isLoading: false,
                      countryId: countryId,
                      isFirstPage: true));
                  return;
                }
                bloc.add(const FetchPopularRoomsEvent(
                    isPopularLoading: false, isFirstPage: true));
              },
              child: CustomScrollView(
                physics: const AlwaysScrollableScrollPhysics(),
                controller: hasCountryFilter
                    ? state.filterScrollCtrl
                    : state.popularScrollCtrl,
                scrollCacheExtent: const ScrollCacheExtent.pixels(250),
                slivers: [
                  SliverToBoxAdapter(
                    child: const PlaceView('banners.strip', args: {'place': 'rooms_list'}),
                  ),
                  SliverToBoxAdapter(
                    child: Padding(
                      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
                      child: const PlaceView('home.country_bar'),
                    ),
                  ),
                  if (reqState.isLoading || reqState.isError || count == 0)
                    SliverToBoxAdapter(
                      child: Padding(
                        padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.ten.w),
                        child: AppAsyncView(
                          reqState: reqState,
                          title: HomeLooksStrings.noRooms.tr(),
                          subTitle: HomeLooksStrings.noRoomsMsg.tr(),
                          onTap: () => hasCountryFilter
                              ? bloc.add(FilterPopularRoomsEvent(
                                  countryId: (selectedCountry['id'] as int?),
                                  isFirstPage: true))
                              : bloc.add(const FetchPopularRoomsEvent(
                                  isFirstPage: true)),
                          childEmpty: const SizedBox(),
                          child: const SizedBox.shrink(),
                        ),
                      ),
                    ),

                  // Zujaji drew every room in one grid, which left nowhere
                  // for the middle banner to sit but above all of them. Split
                  // at the shared count so it lands where it does elsewhere.
                  if (firstCount > 0 && reqState.isLoaded)
                    SliverPadding(
                      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
                      sliver: SliverGrid.builder(
                        itemCount: firstCount,
                        gridDelegate: _gridDelegate,
                        itemBuilder: (context, index) {
                          final room = rooms[index];
                          return RepaintBoundary(
                            child: RoomsCard(
                              key: ValueKey('zujaji_room_${room.id}'),
                              roomEntity: room,
                            ),
                          );
                        },
                      ),
                    ),


                  if (secondCount > 0 && reqState.isLoaded)
                    SliverPadding(
                      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
                      sliver: SliverGrid.builder(
                        itemCount: secondCount,
                        gridDelegate: _gridDelegate,
                        itemBuilder: (context, index) {
                          final room = rooms[index + firstCount];
                          return RepaintBoundary(
                            child: RoomsCard(
                              key: ValueKey('zujaji_room_${room.id}'),
                              roomEntity: room,
                            ),
                          );
                        },
                      ),
                    ),

                  if (isPaginating)
                    const SliverToBoxAdapter(child: AppLoading.inline()),

                  SliverToBoxAdapter(child: 80.hBox),
                ],
              ),
            );
          },
        );
      },
    );
  }
}