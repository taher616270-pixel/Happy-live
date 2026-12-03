import 'package:general/src/components/list_layout/list_layout.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/presentation/room_card/card_live_widget.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:flutter/rendering.dart' show ScrollCacheExtent;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/user_search/user_search.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/presentation/home_rooms/enter_audio_room.dart';
import 'package:general/src/features/room/room_card_looks.dart';

class HeaderTabsRelatedBody extends StatefulWidget {
  final HomeBloc bloc;
  const HeaderTabsRelatedBody({super.key, required this.bloc});

  @override
  State<HeaderTabsRelatedBody> createState() => _HeaderTabsRelatedBodyState();
}

class _HeaderTabsRelatedBodyState extends State<HeaderTabsRelatedBody>
    with AutomaticKeepAliveClientMixin, TickerProviderStateMixin {
  @override
  bool get wantKeepAlive => true;
  late final TabController _subTabController;

  /// Whether THIS body instance has installed the Friends / LastCreate scroll
  /// listeners.
  ///
  /// The Follow slice is not owned here: the home page fetches it and installs
  /// its scroll listener (this body only draws it). Friends and LastCreate are
  /// owned by [_onTabChanged]: their page 1 is not fetched until the
  /// tab is opened, so their listeners belong there too, once per instance.
  ///
  /// They used to ride INSIDE the fetch guard. [HomeBloc] is a lazySingleton
  /// and neither `reqStateFriends` nor `reqStateLastCreate` is ever written
  /// back to idle, so after the first teardown the guard was false and the
  /// listener was never reinstalled — while [dispose] had removed it. Those
  /// two grids stopped paginating for the rest of the session.
  ///
  /// The flags also pair the removals. Fired unpaired they would drop a
  /// listener this instance never installed, and both of those ScrollControllers
  /// are the lazySingleton bloc's, shared with whatever else is on screen.
  bool _friendsListenerAdded = false;
  bool _lastCreateListenerAdded = false;

  static final _gridDelegate = SliverGridDelegateWithFixedCrossAxisCount(
    crossAxisCount: 2,
    mainAxisSpacing: 10.h,
    crossAxisSpacing: 10.w,
    childAspectRatio: 0.75,
  );

  @override
  void initState() {
    super.initState();
    // 4 tabs: الكل (follow) | انضم (friends) | متابعاتي (follow) | مؤخرا (lastCreate)
    _subTabController = TabController(length: 4, vsync: this);

    _subTabController.addListener(_onTabChanged);
  }

  void _onTabChanged() {
    if (_subTabController.indexIsChanging) return;

    switch (_subTabController.index) {
      case 0: // الكل - All (follow rooms: the page owns the slice)
        break;
      case 1: // انضم - Joined (friends rooms)
        if (!widget.bloc.state.reqStateFriends.isLoaded) {
          widget.bloc.add(const FetchFriendsRoomsEvent());
        }
        // Outside the fetch guard: the rooms are cached across a teardown, the
        // ScrollController's listener is not. See [_friendsListenerAdded].
        if (!_friendsListenerAdded) {
          _friendsListenerAdded = true;
          widget.bloc.add(const FriendsAddListenerEvent());
        }
        break;
      case 2: // متابعاتي - My Following (follow rooms: the page owns the slice)
        break;
      case 3: // مؤخرا - Recently (last created rooms)
        if (!widget.bloc.state.reqStateLastCreate.isLoaded) {
          widget.bloc.add(const FetchLastCreateRoomsEvent());
        }
        // Outside the fetch guard, for the reason in [_lastCreateListenerAdded].
        if (!_lastCreateListenerAdded) {
          _lastCreateListenerAdded = true;
          widget.bloc.add(const LastCreateLAddListenerEvent());
        }
        break;
    }
  }

  @override
  void dispose() {
    _subTabController.removeListener(_onTabChanged);
    _subTabController.dispose();
    // Friends and LastCreate are added only by the tab that owns them, so they
    // are removed only by an instance that installed them.
    if (_friendsListenerAdded) {
      widget.bloc.add(const FriendsRemoveListenerEvent());
    }
    if (_lastCreateListenerAdded) {
      widget.bloc.add(const LastCreateRemoveListenerEvent());
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    return Column(
      children: [
        // ─── Create Room Banner ──────────────────────
        //  _buildCreateRoomBanner(context),

        // Only the TabBar (active-tab styling) rebuilds on tab change, so the
        // 4-child TabBarView below is not rebuilt on tab taps.
        AnimatedBuilder(
          animation: _subTabController,
          builder: (context, _) {
            final titles = [
              HomeLooksStrings.allLabel.tr(),
              HomeLooksStrings.joinedLabel.tr(),
              HomeLooksStrings.myFollowingLabel.tr(),
              HomeLooksStrings.recentlyLabel.tr(),
            ];
            return SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  for (var i = 0; i < titles.length; i++)
                    GestureDetector(
                      key: Key('asri_sub_tab_$i'),
                      behavior: HitTestBehavior.opaque,
                      onTap: () => _subTabController.animateTo(i),
                      child: Padding(
                        padding: EdgeInsetsDirectional.only(
                          start: HomeLooksSpace.three.w,
                          end: HomeLooksSpace.three.w,
                        ),
                        child: _buildSubTab(
                          titles[i],
                          _subTabController.index == i,
                        ),
                      ),
                    ),
                ],
              ),
            );
          },
        ),

        8.hBox,

        // ─── Tab Content ─────────────────────────────
        Expanded(
          child: AppTabPages(
            controller: _subTabController,
            children: [
              // Tab 0: الكل - All (follow rooms)
              _buildRoomGrid(
                roomsSelector: (state) => state.follow,
                reqStateSelector: (state) => state.reqStateFollow,
                onRetry: () => widget.bloc.add(const FetchFollowRoomsEvent()),
                keyPrefix: 'jo_all',
              ),
              // Tab 1: انضم - Joined (friends rooms)
              _buildRoomGrid(
                roomsSelector: (state) => state.friends,
                reqStateSelector: (state) => state.reqStateFriends,
                onRetry: () => widget.bloc.add(const FetchFriendsRoomsEvent()),
                keyPrefix: 'jo_joined',
              ),
              // Tab 2: متابعاتي - My Following (follow rooms)
              _buildRoomGrid(
                roomsSelector: (state) => state.follow,
                reqStateSelector: (state) => state.reqStateFollow,
                onRetry: () => widget.bloc.add(const FetchFollowRoomsEvent()),
                keyPrefix: 'jo_following',
              ),
              // Tab 3: مؤخرا - Recently (last created rooms)
              _buildRoomGrid(
                roomsSelector: (state) => state.lastCreate,
                reqStateSelector: (state) => state.reqStateLastCreate,
                onRetry: () =>
                    widget.bloc.add(const FetchLastCreateRoomsEvent()),
                keyPrefix: 'jo_recent',
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildRoomGrid({
    required List<RoomEntity> Function(HomeState) roomsSelector,
    required RequestState Function(HomeState) reqStateSelector,
    required VoidCallback onRetry,
    required String keyPrefix,
  }) {
    return BlocBuilder<HomeBloc, HomeState>(
      bloc: widget.bloc,
      buildWhen: (prev, curr) =>
          roomsSelector(prev) != roomsSelector(curr) ||
          reqStateSelector(prev) != reqStateSelector(curr),
      builder: (context, state) {
        final rooms = roomsSelector(state);
        final reqState = reqStateSelector(state);

        if (reqState.isLoading) {
          return const Center(child: AppLoading());
        }

        if (rooms.isEmpty) {
          return Center(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Icon(
                  Icons.nights_stay_outlined,
                  color: ColorManager.primary,
                  size: 60.h,
                ),
                16.hBox,
                Text(
                  HomeLooksStrings.roomsEmptyLabel.tr(),
                  style: TextStyle(
                    color: ColorManager.secondaryText,
                    fontSize: 16.sp,
                  ),
                ),
              ],
            ),
          );
        }

        return RefreshIndicatorWidget(
          onRefresh: () async => onRetry(),
          child: ListLayout.isGrid
              ? GridView.builder(
                  padding: context.paddingSymmetric(horizontal: 10),
                  scrollCacheExtent: const ScrollCacheExtent.pixels(250),
                  gridDelegate: _gridDelegate,
                  itemCount: rooms.length,
                  itemBuilder: (context, index) {
                    return RepaintBoundary(
                      child: RoomsCard(
                        key: ValueKey('${keyPrefix}_${rooms[index].id}'),
                        roomEntity: rooms[index],
                      ),
                    );
                  },
                )
              : ListView.separated(
                  padding: context.paddingSymmetric(horizontal: 0),
                  itemCount: rooms.length,
                  separatorBuilder: (_, __) => 10.hBox,
                  itemBuilder: (context, index) {
                    return RepaintBoundary(
                      child: GestureDetector(
                        onTap: () => enterAudioRoom(context, rooms[index]),
                        child: CardLiveWidget(
                          key: ValueKey('${keyPrefix}_${rooms[index].id}'),
                          roomEntity: rooms[index],
                        ),
                      ),
                    );
                  },
                ),
        );
      },
    );
  }

  Widget _buildSubTab(String title, bool isActive) {
    return Container(
      padding: context.paddingSymmetric(horizontal: 10, vertical: 12),
      decoration: BoxDecoration(
        color: isActive
            ? ColorManager.primary
            : ColorManager.fieldFill,
        borderRadius: 20.radius,
      ),
      child: Text(
        title,
        style: TextStyle(
          fontSize: (isActive ? 12 : 13).sp,
          fontWeight: isActive ? FontWeight.w600 : FontWeight.w400,
          color: isActive ? ColorManager.white : ColorManager.secondaryText,
        ),
      ),
    );
  }
}
