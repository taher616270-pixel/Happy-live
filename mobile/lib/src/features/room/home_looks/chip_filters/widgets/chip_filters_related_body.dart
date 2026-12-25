import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/shared/home_rooms_empty.dart';
import 'package:flutter/rendering.dart' show ScrollCacheExtent;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/room_card_looks.dart';

/// Zujaji "Related" chip body — the followed-rooms grid. It
/// is a single list (no Asri-style Joined/Following/Recently
/// sub-tabs) reusing [HomeBloc.state.follow]/`reqStateFollow`, which are
/// already fetched/listened to by [ChipFiltersHomePage]'s init/dispose (copied
/// from HeaderTabsHomePage).
class ChipFiltersRelatedBody extends StatefulWidget {
  final HomeBloc bloc;
  const ChipFiltersRelatedBody({super.key, required this.bloc});

  @override
  State<ChipFiltersRelatedBody> createState() => _ChipFiltersRelatedBodyState();
}

class _ChipFiltersRelatedBodyState extends State<ChipFiltersRelatedBody>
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
    return BlocBuilder<HomeBloc, HomeState>(
      bloc: bloc,
      buildWhen: (prev, curr) =>
          prev.follow != curr.follow || prev.reqStateFollow != curr.reqStateFollow,
      builder: (context, state) {
        final rooms = state.follow;

        if (state.reqStateFollow.isLoading) {
          return const Center(child: AppLoading());
        }

        if (rooms.isEmpty) {
          return HomeRoomsEmpty(
            reqState: state.reqStateFollow,
            color: ColorManager.secondaryText,
            onRetry: () => bloc.add(const FetchFollowRoomsEvent(isFollowLoading: true)),
          );
        }

        return RefreshIndicatorWidget(
          onRefresh: () async =>
              bloc.add(const FetchFollowRoomsEvent(isFollowLoading: false)),
          child: GridView.builder(
            padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.ten.w, vertical: AppSpace.sm.h),
            scrollCacheExtent: const ScrollCacheExtent.pixels(250),
            gridDelegate: _gridDelegate,
            itemCount: rooms.length,
            itemBuilder: (context, index) {
              return RepaintBoundary(
                child: RoomsCard(
                  key: ValueKey('zujaji_related_${rooms[index].id}'),
                  roomEntity: rooms[index],
                ),
              );
            },
          ),
        );
      },
    );
  }
}