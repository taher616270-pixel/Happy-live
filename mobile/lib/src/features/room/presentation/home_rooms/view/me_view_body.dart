import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';

import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/room_slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/me/me_empty_box.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/me/me_room_row.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/me/me_switch.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/me/rooms_me_look.dart';

class MeViewBody extends StatefulWidget {
  MeViewBody({super.key, HomeBloc? bloc, this.goToTab}) : bloc = bloc ?? di<HomeBloc>();

  /// Asks the home to show another of its tabs (by id).
  final void Function(String tabId)? goToTab;
  final HomeBloc bloc;

  @override
  State<MeViewBody> createState() => _MeViewBodyState();
}

class _MeViewBodyState extends State<MeViewBody>
    with TickerProviderStateMixin {
  late final TabController _controller;

  @override
  void initState() {
    _controller = TabController(length: 3, vsync: this, initialIndex: 1);
    if (!widget.bloc.state.reqStateFollow.isLoaded) {
      widget.bloc.add(const FetchFollowRoomsEvent());
    }
    _controller.addListener(_listener);
    widget.bloc.add(const LastCreateLAddListenerEvent());
    widget.bloc.add(const FriendsAddListenerEvent());
    super.initState();
  }

  @override
  void dispose() {
    _controller.removeListener(_listener);
    _controller.dispose();
    widget.bloc.add(const FriendsRemoveListenerEvent());
    widget.bloc.add(const LastCreateRemoveListenerEvent());
    super.dispose();
  }

  void _listener() {
    if (_controller.index == 0) {
      if (!widget.bloc.state.reqStateFriends.isLoaded) {
        widget.bloc.add(const FetchFriendsRoomsEvent());
      }
    }
    if (_controller.index == 1) {
      if (!widget.bloc.state.reqStateFollow.isLoaded) {
        widget.bloc.add(const FetchFollowRoomsEvent());
      }
    }
    if (_controller.index == 2) {
      if (!widget.bloc.state.reqStateLastCreate.isLoaded) {
        widget.bloc.add(const FetchLastCreateRoomsEvent());
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return NotificationListener<ScrollNotification>(
      onNotification: (ScrollNotification notification) {
        if (notification is OverscrollNotification) {
          if ((notification.dragDetails?.delta.dx ?? 0) < 0 &&
              _controller.index == _controller.length - 1) {
            widget.goToTab?.call('popular');
          }
        }
        return true;
      },
      child: DefaultTabController(
        length: 3,
        initialIndex: 1,
        child: RefreshIndicatorWidget(
          onRefresh: () async {
            for (final card in homeRoomsHeaderCards.visible()) {
              card.refresh();
            }
            if (_controller.index == 0) {
              widget.bloc.add(const FetchFriendsRoomsEvent());
            }
            if (_controller.index == 1) {
              widget.bloc.add(const FetchFollowRoomsEvent());
            }
            if (_controller.index == 2) {
              widget.bloc.add(const FetchLastCreateRoomsEvent());
            }
          },
          child: NestedScrollView(
            headerSliverBuilder: (context, innerBoxIsScrolled) {
              return [
                SliverToBoxAdapter(
                  child: Column(
                    children: [
                      for (final card in homeRoomsHeaderCards.visible())
                        card.builder(context),
                      AppSpace.lg.hBox,
                      BlocBuilder<HomeBloc, HomeState>(
                        bloc: widget.bloc,
                        buildWhen: (prev, curr) =>
                            prev.friends != curr.friends ||
                            prev.reqStateFriends != curr.reqStateFriends ||
                            prev.follow != curr.follow ||
                            prev.reqStateFollow != curr.reqStateFollow ||
                            prev.lastCreate != curr.lastCreate ||
                            prev.reqStateLastCreate != curr.reqStateLastCreate,
                        builder: (context, state) => MeSwitch(
                          controller: _controller,
                          labels: [RoomStrings.friends.tr(), RoomStrings.following.tr(), RoomStrings.newest.tr()],
                          // only the lists the user has opened are known: a list nobody asked for shows no number
                          liveCounts: [
                            state.reqStateFriends.isLoaded ? state.friends.length : null,
                            state.reqStateFollow.isLoaded ? state.follow.length : null,
                            state.reqStateLastCreate.isLoaded ? state.lastCreate.length : null,
                          ],
                        ),
                      ),
                      AppSpace.lg.hBox,
                    ],
                  ),
                ),
              ];
            },
            // Performance fix: wrap TabBarView with BlocBuilder to listen
            // to state changes instead of reading widget.bloc.state directly.
            body: BlocBuilder<HomeBloc, HomeState>(
              bloc: widget.bloc,
              buildWhen: (prev, curr) =>
                  prev.friends != curr.friends ||
                  prev.reqStateFriends != curr.reqStateFriends ||
                  prev.follow != curr.follow ||
                  prev.reqStateFollow != curr.reqStateFollow ||
                  prev.lastCreate != curr.lastCreate ||
                  prev.reqStateLastCreate != curr.reqStateLastCreate,
              builder: (context, state) {
                return AppTabPages(controller: _controller, children: [
                    _rooms(
                      sectionTitle: RoomStrings.friendsRoomsNow,
                                      onExplore: () => widget.goToTab?.call('popular'),
                      emptyTitle: RoomStrings.noRoomsOfFriends,
                      reqState: state.reqStateFriends,
                      list: state.friends,
                      scrollController: state.friendsScrollCtrl,
                      onFetch: () =>
                          widget.bloc.add(const FetchFriendsRoomsEvent()),
                    ),
                    _rooms(
                      sectionTitle: RoomStrings.followingRoomsNow,
                                      onExplore: () => widget.goToTab?.call('popular'),
                      emptyTitle: RoomStrings.noRoomsOfFollowing,
                      reqState: state.reqStateFollow,
                      list: state.follow,
                      scrollController: state.followScrollCtrl,
                      onFetch: () =>
                          widget.bloc.add(const FetchFollowRoomsEvent()),
                    ),
                    _rooms(
                      sectionTitle: RoomStrings.newestRooms,
                                      onExplore: () => widget.goToTab?.call('popular'),
                      emptyTitle: RoomStrings.noNewRooms,
                      reqState: state.reqStateLastCreate,
                      list: state.lastCreate,
                      scrollController: state.lastCreateScrollCtrl,
                      onFetch: () =>
                          widget.bloc.add(const FetchLastCreateRoomsEvent()),
                    ),
                  ]);
              },
            ),
          ),
        ),
      ),
    );
  }
}

// Performance fix: moved BlocBuilder outside ListView.separated to avoid
// creating N BlocBuilder listeners (one per item). Now only 1 listener wraps all items.
Widget _rooms({
  required String sectionTitle,
  required VoidCallback onExplore,
  required String emptyTitle,
  required RequestState reqState,
  required List<RoomEntity> list,
  required ScrollController scrollController,
  required VoidCallback onFetch,
}) {
  return AppAsyncView(
    reqState: reqState,
    title: RoomStrings.noRooms.tr(),
    subTitle: RoomStrings.noRoomsMsg.tr(),
    onTap: onFetch,
    // an empty list is not a failed load: it names what is empty and does not say "try again later"
    childEmpty: AppPullable(
      onRefresh: () async => onFetch(),
      child: SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        child: MeEmptyBox(title: emptyTitle, onExplore: onExplore),
      ),
    ),
    child: BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
      bloc: di<FetchUserDataBloc>(),
      buildWhen: (prev, curr) => prev.reqState != curr.reqState,
      builder: (context, state) {
        final isLoaded = state.reqState == RequestState.loaded;
        // the most listened rooms first (the list is read once, the order is the screen's)
        final rooms = [...list]..sort((a, b) => (b.visitorsCount ?? 0).compareTo(a.visitorsCount ?? 0));
        return ListView.separated(
          controller: scrollController,
          padding: const EdgeInsets.only(bottom: AppSpace.hero),
          itemCount: rooms.length + 1,
          separatorBuilder: (context, index) => index == 0 ? AppSpace.sm.hBox : AppSpace.md.hBox,
          itemBuilder: (context, index) {
            if (index == 0) {
              return Padding(
                padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
                child: Text(sectionTitle.tr(), style: context.bodyMedium.size(14).colorExt(AppRole.textSecondary).copyWith(fontWeight: RoomsMeLook.current().sectionWeight)),
              );
            }
            final room = rooms[index - 1];
            return RepaintBoundary(
              child: MeRoomRow(
                room: room,
                onTap: () {
                  if (isLoaded) {
                    Places.call('room.enter', {'context': context, 'room': room, 'isLive': room.streamType == "live"});
                  }
                },
              ),
            );
          },
        );
      },
    ),
  );
}
