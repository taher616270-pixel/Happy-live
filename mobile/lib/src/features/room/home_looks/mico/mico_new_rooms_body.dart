import 'package:flutter/rendering.dart' show ScrollCacheExtent;
import 'package:general/src/core/base/handle_return.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_room_row.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';

/// The "New" tab of the mico Audio page: the rooms opened in the last days, newest first (the server's `last_create` list, the home bloc's `lastCreate` slice) as
/// the mico voice rows. The first page is fetched when the tab is built; the next pages when the list is scrolled near its end.
class MicoNewRoomsBody extends StatefulWidget {
  const MicoNewRoomsBody({super.key, required this.bloc});

  final HomeBloc bloc;

  @override
  State<MicoNewRoomsBody> createState() => _MicoNewRoomsBodyState();
}

class _MicoNewRoomsBodyState extends State<MicoNewRoomsBody> with AutomaticKeepAliveClientMixin {
  final ScrollController _scroll = ScrollController();

  @override
  bool get wantKeepAlive => true;

  @override
  void initState() {
    super.initState();
    if (!widget.bloc.state.reqStateLastCreate.isLoaded) {
      widget.bloc.add(const FetchLastCreateRoomsEvent(isLastCreateLoading: true));
    }
    _scroll.addListener(_onScroll);
  }

  void _onScroll() => handleScrollListener(
        controller: _scroll,
        currentPage: widget.bloc.state.lastCreateCurrentPage,
        lastPage: widget.bloc.state.lastCreateLastPage,
        fun: () => widget.bloc.add(const FetchLastCreateRoomsEvent()),
      );

  @override
  void dispose() {
    _scroll
      ..removeListener(_onScroll)
      ..dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    return BlocBuilder<HomeBloc, HomeState>(
      bloc: widget.bloc,
      buildWhen: (prev, curr) => prev.lastCreate != curr.lastCreate || prev.reqStateLastCreate != curr.reqStateLastCreate || prev.isPaginatingLastCreate != curr.isPaginatingLastCreate,
      builder: (context, state) {
        final rooms = state.lastCreate;
        if (state.reqStateLastCreate.isLoading) return const Center(child: AppLoading());
        if (rooms.isEmpty) {
          return Center(
            key: const ValueKey('mico_new_rooms_empty'),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Icon(Icons.nights_stay_outlined, color: AppRole.textSecondary, size: 60.h),
                SizedBox(height: AppSpace.lg.h),
                Text(HomeLooksStrings.roomsEmptyLabel.tr(), style: TextStyle(color: AppRole.textSecondary, fontSize: HomeLooksFont.sixteen.sp)),
              ],
            ),
          );
        }
        return RefreshIndicatorWidget(
          onRefresh: () async => widget.bloc.add(const FetchLastCreateRoomsEvent(isLastCreateLoading: true)),
          child: ListView.builder(
            controller: _scroll,
            physics: const AlwaysScrollableScrollPhysics(),
            padding: EdgeInsetsDirectional.only(top: AppSpace.sm.h, bottom: HomeLooksSpace.ninety.h),
            scrollCacheExtent: const ScrollCacheExtent.pixels(250),
            itemCount: rooms.length + (state.isPaginatingLastCreate ? 1 : 0),
            itemBuilder: (context, index) => index >= rooms.length
                ? const AppLoading.inline()
                : RepaintBoundary(child: MicoRoomRow(key: ValueKey('mico_new_${rooms[index].id}'), roomEntity: rooms[index])),
          ),
        );
      },
    );
  }
}
