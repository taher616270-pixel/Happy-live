import 'package:flutter/rendering.dart' show ScrollCacheExtent;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_room_row.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';

/// The mico "Following" tab: the followed-rooms list (the voice rows). It owns nothing: the fetch, the scroll listener and their teardown belong to the shared
/// [ThemedHomePage], which owns the Follow slice for every skin; this only draws it.
class MicoRelatedBody extends StatefulWidget {
  const MicoRelatedBody({super.key, required this.bloc});

  final HomeBloc bloc;

  @override
  State<MicoRelatedBody> createState() => _MicoRelatedBodyState();
}

class _MicoRelatedBodyState extends State<MicoRelatedBody> with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  @override
  Widget build(BuildContext context) {
    super.build(context);

    final bloc = widget.bloc;
    return BlocBuilder<HomeBloc, HomeState>(
      bloc: bloc,
      buildWhen: (prev, curr) => prev.follow != curr.follow || prev.reqStateFollow != curr.reqStateFollow,
      builder: (context, state) {
        final rooms = state.follow;

        if (state.reqStateFollow.isLoading) {
          return const Center(child: AppLoading());
        }

        if (rooms.isEmpty) {
          return Center(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Icon(Icons.nights_stay_outlined, color: AppRole.textSecondary, size: 60.h),
                SizedBox(height: AppSpace.lg.h),
                Text(
                  HomeLooksStrings.roomsEmptyLabel.tr(),
                  style: TextStyle(color: AppRole.textSecondary, fontSize: HomeLooksFont.sixteen.sp),
                ),
              ],
            ),
          );
        }

        return RefreshIndicatorWidget(
          onRefresh: () async => bloc.add(const FetchFollowRoomsEvent(isFollowLoading: false)),
          child: ListView.builder(
            padding: EdgeInsetsDirectional.only(top: AppSpace.sm.h, bottom: HomeLooksSpace.ninety.h),
            scrollCacheExtent: const ScrollCacheExtent.pixels(250),
            itemCount: rooms.length,
            itemBuilder: (context, index) => RepaintBoundary(
              child: MicoRoomRow(key: ValueKey('mico_related_${rooms[index].id}'), roomEntity: rooms[index]),
            ),
          ),
        );
      },
    );
  }
}
