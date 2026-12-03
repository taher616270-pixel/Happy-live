import 'package:general/src/features/room/room_home_layout.dart';
import 'package:general/src/features/room/presentation/home/view/home_page.dart' show baseHomeTabArgs;
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_view.dart';

import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/home_actions_row.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/room_card_body.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/room_country_sheet.dart';
import 'package:general/src/features/room/room_colors.dart';

/// The tabs of the sticky strip between Popular and Friends: every other tab the home registry carries (the lists of other features), in its order.
/// This page draws Popular, Friends, Multi-PK and the parent tabs itself and names none of the others.
List<HomeTabEntry> get _stickyOthers => homeTabsBesides(const {'rooms', 'discover'});

/// What a page of the sticky strip is: Popular and Multi-PK both page the popular list, Friends the friends list, and each other tab its own.
enum StickyPage { popular, other, friends }

/// The page at [index] of the sticky strip when [others] tabs of other features sit after Popular: Popular, those, Friends, Multi-PK.
@visibleForTesting
StickyPage stickyPageAt(int index, int others) {
  if (index == 0 || index == 2 + others) return StickyPage.popular;
  if (index >= 1 && index <= others) return StickyPage.other;
  return StickyPage.friends;
}

/// The place in the sticky strip of the other tab [id] (after Popular), or -1 when it is not carried now.
int _stickyOtherIndexOf(String id) {
  final at = _stickyOthers.indexWhere((e) => e.id == id);
  return at < 0 ? -1 : 1 + at;
}

class RoomsStickyHome extends StatefulWidget {
  final HomeBloc bloc;
  RoomsStickyHome({super.key, HomeBloc? bloc}) : bloc = bloc ?? di<HomeBloc>();

  @override
  State<RoomsStickyHome> createState() => _RoomsStickyHomeState();
}

class _RoomsStickyHomeState extends State<RoomsStickyHome> with TickerProviderStateMixin {
  late final TabController parentTabController;
  late final TabController stickyTabController;

  /// Whether THIS page instance has installed the Follow scroll listener.
  ///
  /// [HomeBloc] is a lazySingleton, so `reqStateFollow` stays `loaded` for the
  /// rest of the session while the ScrollController it guards is torn down and
  /// rebuilt with the page. Installing the listener under the `!isLoaded` fetch
  /// guard therefore worked exactly once: after the first teardown (any
  /// `pushNamedAndRemoveUntil(Routes.layout)` — the splash banner countdown and
  /// its skip button, a family exit, the agency add-all dialog, every
  /// post-login flow) [dispose] had already removed it and the guard was
  /// false, so the Follow grid never asked for page 2 again.
  ///
  /// It is a flag rather than a bare move out of the `if`, because
  /// [_addListener] fires more than once per tab switch and
  /// FollowRemoveListenerEvent removes only one listener — a bare add would
  /// stack duplicates and leak one per mount.
  bool _followListenerAdded = false;

  /// Whether THIS page instance has installed the Country filter scroll
  /// listener.
  ///
  /// Same per-instance lifetime as [_followListenerAdded], for a different
  /// reason. Follow keeps its rooms across a teardown and only loses the
  /// listener; the Country slice loses everything —
  /// [FilterRemoveListenerEvent] empties `filteredRooms`, the page counter and
  /// the last page. The empty grid that produced is fixed in the bloc, by
  /// sending `reqStateFilter` back to idle with the rest of the slice, so the
  /// fetch guard below tells the truth again on the next mount.
  ///
  /// The flag is what keeps the listener honest either way: [_addListener]
  /// fires more than once per tab switch and FilterRemoveListenerEvent removes
  /// only one listener, so a second add would leak one per mount. `add()` only
  /// enqueues, so the fetch guard could not have caught that itself — it is
  /// still `!isLoaded` while the first fetch is in flight.
  bool _filterListenerAdded = false;

  @override
  void initState() {
    super.initState();
    parentTabController = TabController(
      // Follow, Popular, Country (the rooms feature) + Discover (its own feature).
      length: (homeTabShown('rooms') ? 3 : 0) + (homeTabShown('discover') ? 1 : 0),
      vsync: this,
      initialIndex: homeTabShown('rooms') ? 1 : 0, // ← changed
    );
    final others = _stickyOthers;
    stickyTabController = TabController(
      // Popular, the other registered tabs (a list of another feature each), Friends, Multi-PK.
      length: 3 + others.length,
      vsync: this,
      initialIndex: _stickyOtherIndexOf(ConstantsManager.defaultScreen) >= 0 ? _stickyOtherIndexOf(ConstantsManager.defaultScreen) : 0,
    );

    parentTabController.addListener(_addListener);
  }

  void _addListener() {
    if (!homeTabShown('rooms')) return;
    if (parentTabController.index == 0) {
      if (!widget.bloc.state.reqStateFollow.isLoaded) {
        widget.bloc.add(const FetchFollowRoomsEvent());
      }
      // Outside the fetch guard: the rooms are cached across a page teardown,
      // the ScrollController's listener is not. See [_followListenerAdded].
      if (!_followListenerAdded) {
        _followListenerAdded = true;
        widget.bloc.add(const FollowAddListenerEvent());
      }
    } else if (parentTabController.index == 2) {
      if (!widget.bloc.state.reqStateFilter.isLoaded) {
        PlaceActions.fire('country.picker', {'op': 'clear'});
        di<HomeBloc>().add(
          FilterPopularRoomsEvent(
            countryId: (PlaceValue.map('country.picker', 'mine')['id'] as int?),
          ),
        );
        PlaceActions.fire('banners.load', {'place': 'rooms_list'});
      }
      // Outside the fetch guard, for the reason in [_filterListenerAdded].
      if (!_filterListenerAdded) {
        _filterListenerAdded = true;
        widget.bloc.add(const FilterAddListenerEvent());
      }
    }
  }

  @override
  void dispose() {
    parentTabController.removeListener(_addListener);
    parentTabController.dispose();
    stickyTabController.dispose();
    if (_followListenerAdded) {
      widget.bloc.add(const FollowRemoveListenerEvent());
    }
    if (_filterListenerAdded) {
      widget.bloc.add(const FilterRemoveListenerEvent());
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      showAppBar: false,
      backgroundColor: ColorManager.transparent,
      body: Padding(
        padding: context.paddingOnly(
          top: 30.h,
        ),
        child: Column(
          children: [
            _NewTabBarBody(
              controller: parentTabController,
              stickyTabController: stickyTabController,
              bloc: widget.bloc,
            ),
            Expanded(
              child: BlocBuilder<HomeBloc, HomeState>(
                bloc: widget.bloc,
                buildWhen: (previous, current) =>
                    previous.follow != current.follow ||
                    previous.reqStateFollow != current.reqStateFollow ||
                    previous.isPaginatingFollow != current.isPaginatingFollow ||
                    previous.filteredRooms != current.filteredRooms ||
                    previous.reqStateFilter != current.reqStateFilter ||
                    previous.isPaginatingFilter != current.isPaginatingFilter,
                builder: (context, homeState) {
                  return AppTabPages(controller: parentTabController, children: [
                      if (homeTabShown('rooms')) ...[
                        // FOLLOW SECTION
                        RefreshIndicatorWidget(
                          onRefresh: () async {
                            widget.bloc.add(
                              const FetchFollowRoomsEvent(
                                  isFollowLoading: false, isFirstPage: true),
                            );
                            PlaceActions.fire('banners.load', {'place': 'rooms_list'});
                          },
                          child: Padding(
                            padding: context.paddingOnly(top: 5),
                            child: RoomsWithCarouselGrid(
                              rooms: homeState.follow,
                              reqState: homeState.reqStateFollow,
                              controller: homeState.followScrollCtrl,
                              scrollable: true,
                              isPaginating: homeState.isPaginatingFollow,
                              onTap: () {
                                widget.bloc.add(
                                  const FetchFollowRoomsEvent(
                                      isFollowLoading: false,
                                      isFirstPage: true),
                                );
                                PlaceActions.fire('banners.load', {'place': 'rooms_list'});
                              },
                            ),
                          ),
                        ),
                        // POPULAR SECTION
                        _PopularBody(
                          parentTabController: parentTabController,
                          stickyTabController: stickyTabController,
                          bloc: widget.bloc,
                        ),
                        // COUNTRY SECTION
                        RefreshIndicatorWidget(
                          onRefresh: () async {
                            final id =
                                PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected').value == null
                                    ? (PlaceValue.map('country.picker', 'mine')['id'] as int?)
                                    : (PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected').value?['id'] as int?);
                            di<HomeBloc>().add(FilterPopularRoomsEvent(
                                isLoading: false,
                                countryId: id,
                                isFirstPage: true));
                            PlaceActions.fire('banners.load', {'place': 'rooms_list'});
                          },
                          child: Padding(
                            padding: context.paddingOnly(top: 5),
                            child: RoomsWithCarouselGrid(
                              rooms: homeState.filteredRooms,
                              reqState: homeState.reqStateFilter,
                              controller: homeState.filterScrollCtrl,
                              scrollable: true,
                              type: "country",
                              isPaginating: homeState.isPaginatingFilter,
                              onTap: () {
                                final id =
                                    PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected').value ==
                                            null
                                        ? (PlaceValue.map('country.picker', 'mine')['id'] as int?)
                                        : (PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected').value?['id'] as int?);
                                di<HomeBloc>().add(FilterPopularRoomsEvent(
                                    isLoading: false,
                                    countryId: id,
                                    isFirstPage: true));
                                PlaceActions.fire('banners.load', {'place': 'rooms_list'});
                              },
                            ),
                          ),
                        ),
                      ],

                      // DISCOVER TAB: there only with its feature.
                      if (homeTabShown('discover'))
                        homeTabBody('discover', context, baseHomeTabArgs()) ?? const SizedBox.shrink(),
                    ]);
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _PopularBody extends StatelessWidget {
  final HomeBloc bloc;
  final TabController parentTabController, stickyTabController;
  const _PopularBody({
    required this.bloc,
    required this.parentTabController,
    required this.stickyTabController,
  });

  void _handlePagination() {
    final state = bloc.state;
    final index = stickyTabController.index;
    final others = _stickyOthers;

    switch (stickyPageAt(index, others.length)) {
      case StickyPage.popular:
        if (state.popularLastPage > state.popularCurrentPage) {
          bloc.add(const FetchPopularRoomsEvent(isPopularLoading: false));
        }
      case StickyPage.other:
        homeTabEndReached(others[index - 1].id);
      case StickyPage.friends:
        if (state.friendsLastPage > state.friendsCurrentPage) {
          bloc.add(const FetchFriendsRoomsEvent(isFriendsLoading: false));
        }
    }
  }

  @override
  Widget build(BuildContext context) {
    bool didSwitchParentTab = false;

    return NotificationListener<ScrollNotification>(
          onNotification: (ScrollNotification notification) {
            // Detect RTL or LTR. maybeOf (not of) — context can be detached
            // mid-scroll, and Directionality.of throws a null-check crash then.
            final bool isRTL =
                Directionality.maybeOf(context) == TextDirection.rtl;

            if (notification is OverscrollNotification &&
                notification.dragDetails != null &&
                !didSwitchParentTab) {
              // Read dx
              double dragDx = notification.dragDetails?.delta.dx ?? 0;

              // Reverse dx when RTL
              if (isRTL) dragDx = -dragDx;

              // Swipe Right → Move to previous parent tab
              if (dragDx > 0 && stickyTabController.index == 0) {
                if (parentTabController.index > 0) {
                  parentTabController.animateTo(parentTabController.index - 1);
                  didSwitchParentTab = true;
                }
              }
              // Swipe Left → Move to next parent tab
              else if (dragDx < 0 &&
                  stickyTabController.index == stickyTabController.length - 1) {
                if (parentTabController.index <
                    parentTabController.length - 1) {
                  parentTabController.animateTo(parentTabController.index + 1);
                  didSwitchParentTab = true;
                }
              }
            }

            // Reset flag when scroll ends
            if (notification is ScrollEndNotification) {
              didSwitchParentTab = false;
            }

            if (notification is ScrollUpdateNotification ||
                notification is ScrollEndNotification) {
              final metrics = notification.metrics;
              if (metrics.pixels >= metrics.maxScrollExtent - 50 &&
                  metrics.maxScrollExtent > 0) {
                _handlePagination();
              }
            }

            return true; // Allow notification to continue
          },
          child: RefreshIndicator.adaptive(
            strokeWidth: 2.0,
            color: ColorManager.primary,
            backgroundColor: ColorManager.scaffoldBg,
            notificationPredicate: (notification) {
              return notification.depth == 2;
            },
            onRefresh: () async {
              final index = stickyTabController.index;
              for (final hook in homeRefreshHooks.visible()) {
                hook.run();
              }
              PlaceActions.fire('banners.load', {'place': 'rooms_list'});
              if (index == 0) {
                Methods.printLog("RECOMMEND");
                bloc.add(const FetchPopularRoomsEvent(
                    isPopularLoading: false, isFirstPage: true));
                PlaceActions.fire('banners.load', {'place': 'rooms_list'});
              } else if (index >= 1 && index <= _stickyOthers.length) {
                Methods.printLog("STREAM");
                homeTabSelected(_stickyOthers[index - 1].id);
              } else if (index == 1 + _stickyOthers.length) {
                Methods.printLog("FRIENDS");
                bloc.add(const FetchFriendsRoomsEvent(
                    isFriendsLoading: false, isFirstPage: true));
                PlaceActions.fire('banners.load', {'place': 'rooms_list'});
              } else {
                Methods.printLog("MULTI-PK-POPULAR");
                bloc.add(const FetchPopularRoomsEvent(
                    isPopularLoading: false, isFirstPage: true));
                PlaceActions.fire('banners.load', {'place': 'rooms_list'});
              }
            },
            child: NestedScrollView(
              key: const ValueKey('nested-scroll-view-key'),
              physics: const AlwaysScrollableScrollPhysics(),
              headerSliverBuilder: (context, innerBoxIsScrolled) => [
                // the strip draws its own side margin: a Padding here made it 10 + 16
                const SliverToBoxAdapter(
                  child: PlaceView('banners.strip', args: {'place': 'rooms_list'}),
                ),
                SliverToBoxAdapter(
                  child: HomeActionsRow(
                    placement: HomeActionPlacement.tabBody,
                    padding: context.paddingSymmetric(vertical: 10),
                  ),
                ),
                SliverPersistentHeader(
                  pinned: true,
                  delegate: _StickyTabBarDelegate(
                    child: _StickyTabBarBody(controller: stickyTabController),
                  ),
                ),
              ],
              body: Column(
                children: [
                  Expanded(
                    child: AppTabPages(controller: stickyTabController, children: [
                        BlocBuilder<HomeBloc, HomeState>(
                          bloc: bloc,
                          buildWhen: (prev, curr) =>
                              prev.popular != curr.popular ||
                              prev.reqStatePopular != curr.reqStatePopular ||
                              prev.isPaginatingPopular != curr.isPaginatingPopular,
                          builder: (context, state) => RoomsWithCarouselGrid(
                            key: const ValueKey("recommend-key"),
                            rooms: state.popular,
                            reqState: state.reqStatePopular,
                            scrollable: true,
                            isPaginating: state.isPaginatingPopular,
                            onTap: () {
                              bloc.add(const FetchPopularRoomsEvent(
                                  isFirstPage: true));
                              PlaceActions.fire('banners.load', {'place': 'rooms_list'});
                            },
                          ),
                        ),
                        for (final tab in _stickyOthers)
                          homeTabBody(tab.id, context, baseHomeTabArgs()) ?? const SizedBox.shrink(),
                        BlocBuilder<HomeBloc, HomeState>(
                          bloc: bloc,
                          buildWhen: (prev, curr) =>
                              prev.friends != curr.friends ||
                              prev.reqStateFriends != curr.reqStateFriends ||
                              prev.isPaginatingFriends != curr.isPaginatingFriends,
                          builder: (context, state) => RoomsWithCarouselGrid(
                            key: const ValueKey("friends-key"),
                            rooms: state.friends,
                            reqState: state.reqStateFriends,
                            scrollable: true,
                            isPaginating: state.isPaginatingFriends,
                            onTap: () {
                              bloc.add(const FetchFriendsRoomsEvent(
                                  isFirstPage: true));
                              PlaceActions.fire('banners.load', {'place': 'rooms_list'});
                            },
                          ),
                        ),
                        BlocBuilder<HomeBloc, HomeState>(
                          bloc: bloc,
                          buildWhen: (prev, curr) =>
                              prev.popularPK != curr.popularPK ||
                              prev.reqStatePopular != curr.reqStatePopular ||
                              prev.isPaginatingPopular != curr.isPaginatingPopular,
                          builder: (context, state) => RoomsWithCarouselGrid(
                            key: const ValueKey("multi-pk-key"),
                            rooms: state.popularPK,
                            reqState: state.reqStatePopular,
                            scrollable: true,
                            isPaginating: state.isPaginatingPopular,
                            onTap: () {
                              bloc.add(const FetchPopularRoomsEvent(
                                  isFirstPage: true));
                              PlaceActions.fire('banners.load', {'place': 'rooms_list'});
                            },
                          ),
                        ),
                      ]),
                  ),
                ],
              ),
            ),
          ),
        );
  }
}

class _StickyTabBarDelegate extends SliverPersistentHeaderDelegate {
  final Widget child;
  _StickyTabBarDelegate({required this.child});

  @override
  double get minExtent => 40.h;
  @override
  double get maxExtent => 40.h;

  @override
  Widget build(
          BuildContext context, double shrinkOffset, bool overlapsContent) =>
      SizedBox(
        height: maxExtent,
        child: Container(
          color: ColorManager.transparent,
          child: child,
        ),
      );

  @override
  bool shouldRebuild(covariant _StickyTabBarDelegate oldDelegate) => false;
}

class _NewTabBarBody extends StatefulWidget {
  final TabController controller, stickyTabController;
  final HomeBloc bloc;
  const _NewTabBarBody(
      {required this.controller, required this.stickyTabController, required this.bloc});

  @override
  State<_NewTabBarBody> createState() => _NewTabBarBodyState();
}

class _NewTabBarBodyState extends State<_NewTabBarBody> {
  // Performance fix: use ValueNotifier instead of setState to avoid
  // rebuilding the entire TabBar on every animation frame during swipe.
  late final ValueNotifier<int> _currentIndex;
  bool isFirstTapDone = false;

  @override
  void initState() {
    super.initState();
    _currentIndex = ValueNotifier(
      homeTabShown('rooms') ? 1 : 0,
    );

    widget.controller.animation?.addListener(_animationListener);
  }

  void _animationListener() {
    final value = widget.controller.animation?.value ?? 0;
    final newIndex = value.round();
    if (newIndex != _currentIndex.value && (value - newIndex).abs() < 0.2) {
      _currentIndex.value = newIndex;
    }
  }

  @override
  void dispose() {
    // Removed from the object it was added to; see the same repair in
    // [_StickyTabBarBodyState.dispose]. This body is a direct child of
    // `RoomsStickyHome`'s Column rather than a TabBarView page, so it can only be
    // unmounted together with the state that owns `parentTabController` — the
    // controller is disposed in the same finalizeTree pass and can never tick
    // again. The mismatch was therefore never reachable here; it is corrected
    // because the pairing, not the reachability, is what makes it safe.
    widget.controller.animation?.removeListener(_animationListener);
    _currentIndex.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        AppSpace.md.wBox,
        Expanded(
          child: AppTabBar(controller: widget.controller, isScrollable: true, onTap: (index) {
              _currentIndex.value = index;

              if (index == 2) {
                if (isFirstTapDone == false) {
                  isFirstTapDone = true;
                } else {
                  showRoomCountrySheet(context, bloc: widget.bloc).whenComplete(() => isFirstTapDone = false);
                }
              }
            }, indicator: AppTabIndicator(
              indicatorColor: ColorManager.headerColor,
              indicatorWidth: 17.0.w,
              indicatorHeight: 4.h,
              radius: 20.r,
            ), inactiveStyle: context.bodyLarge.w400
                .colorExt(ColorManager.textPrimary.withValues(alpha: (0.4)))
                .size(16), activeStyle: context.bodyLarge.w600
                .colorExt(ColorManager.textPrimary)
                .size(20), tabs: [
              if (homeTabShown('rooms')) ...[
                Text(RoomStrings.follow.tr()),
                Text(RoomStrings.popular.tr()),
                ValueListenableBuilder<Map<String, Object?>?>(
                  valueListenable: PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected'),
                  builder: (context, selectedCountry, _) {
                    return BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
                      bloc: di<FetchUserDataBloc>(),
                      buildWhen: (prev, curr) => prev.reqState != curr.reqState,
                      builder: (context, state) {
                        if (state.reqState.isLoaded) {
                          final countryName = AppLanguage.pickLocalized(
                            Methods.safeText(
                                    (selectedCountry?['name'] as String?)) ??
                                Methods.safeText(
                                    (PlaceValue.map('country.picker', 'mine')['name'] as String?)),
                            Methods.safeText(
                                    (selectedCountry?['nameEn'] as String?)) ??
                                Methods.safeText((PlaceValue.map('country.picker', 'mine')['nameEn'] as String?)),
                          );
                          return Row(
                            children: [
                              Text(
                                countryName.isEmpty
                                    ? RoomStrings.countryLabel.tr()
                                    : countryName,
                              ),
                              Padding(
                                padding:
                                    context.paddingOnly(top: 2.0, start: 3.0),
                                child: ValueListenableBuilder<int>(
                                  valueListenable: _currentIndex,
                                  builder: (context, idx, _) => ImageWidget(
                                    height: 12.5,
                                    width: 12.5,
                                    image: idx == 2
                                        ? RoomAssets
                                            .icHomeMagicIndicatorArrowSelect
                                        : RoomAssets
                                            .icHomeMagicIndicatorArrowNormal,
                                  ),
                                ),
                              )
                            ],
                          );
                        }
                        return Text(RoomStrings.countryLabel.tr());
                      },
                    );
                  },
                ),
              ],
              if (homeTabShown('discover')) Text(RoomStrings.discover.tr()),
            ]),
        ),
        IconButton(
          onPressed: () => Navigator.pushNamed(context, Routes.searchScreen),
          icon: Icon(
            Icons.search,
            size: 23.5.h,
            color: ColorManager.iconColor,
          ),
        ),
        HomeActionsRow(
          color: ColorManager.iconColor,
          size: 24.5.h,
          exclude: const {'ranking'},
          glyphs: {
            'start_live': (color, size) => Icon(Icons.add_circle_outline, color: color, size: 24.5.h),
          },
        ),
        AppSpace.md.wBox,
      ],
    );
  }

}

class _StickyTabBarBody extends StatefulWidget {
  final TabController controller;

  const _StickyTabBarBody({required this.controller});

  @override
  State<_StickyTabBarBody> createState() => _StickyTabBarBodyState();
}

class _StickyTabBarBodyState extends State<_StickyTabBarBody> {
  final List<String> titles = [
    RoomStrings.recommend_.tr(),
    for (final tab in _stickyOthers) homeTabTitleKey(tab.id, sticky: true).tr(),
    RoomStrings.friends_.tr(),
    RoomStrings.multiPk.tr(),
  ];

  // Performance fix: use ValueNotifier instead of setState to avoid
  // rebuilding the entire TabBar on every animation frame during swipe.
  late final ValueNotifier<int> _currentIndex;

  /// Whether THIS body instance has installed the Friends scroll listener.
  ///
  /// Same shape, and the same cure, as [_RoomsStickyHomeState._followListenerAdded]:
  /// [HomeBloc] is a lazySingleton and `reqStateFriends` is only ever written
  /// loading / error / loaded, so once the Friends tab has loaded the guard
  /// below is false for the rest of the session. This body is not a
  /// lazySingleton — it lives inside `_PopularBody`, a TabBarView child, so it
  /// is torn down and rebuilt every time the user leaves the Popular tab, and
  /// [dispose] had already fired FriendsRemoveListenerEvent. Installing the
  /// listener under the fetch guard therefore worked once and never again: the
  /// Friends grid stopped asking for page 2.
  ///
  /// It is a flag rather than a bare move out of the `if`, because a
  /// TabController notifies twice per animated switch (once when the index
  /// changes, once when the animation settles) and FriendsRemoveListenerEvent
  /// removes only one listener. `add()` only enqueues, so on a first visit the
  /// old guard was still `!isLoaded` when the second notification arrived —
  /// that is how the old shape stacked two adds against one remove.
  bool _friendsListenerAdded = false;

  @override
  void initState() {
    super.initState();
    _currentIndex = ValueNotifier(0);

    widget.controller.animation?.addListener(_animationListener);
    widget.controller.addListener(_addListener);
  }

  void _animationListener() {
    final value = widget.controller.animation?.value ?? 0;
    final newIndex = value.round();
    if (newIndex != _currentIndex.value && (value - newIndex).abs() < 0.2) {
      _currentIndex.value = newIndex;
    }
  }

  void _addListener() {
    final friendsIndex = 1 + _stickyOthers.length;
    if (widget.controller.index == friendsIndex) {
      if (!di<HomeBloc>().state.reqStateFriends.isLoaded) {
        di<HomeBloc>().add(const FetchFriendsRoomsEvent());
      }
      // Outside the fetch guard: the rooms are cached across a teardown, the
      // ScrollController's listener is not. See [_friendsListenerAdded].
      if (!_friendsListenerAdded) {
        _friendsListenerAdded = true;
        di<HomeBloc>().add(const FriendsAddListenerEvent());
      }
    }
  }

  @override
  void dispose() {
    // Removed from the object it was added to. It was added to the
    // controller's ANIMATION and removed from the controller itself, which
    // removes nothing — and this body really does outlive its own removal:
    // `_PopularBody` is a TabBarView child, so leaving the Popular tab
    // unmounts it while `stickyTabController` lives on in `_RoomsStickyHomeState`.
    // The stale listener then went on firing against the disposed
    // [_currentIndex] on every later sticky-tab animation.
    widget.controller.animation?.removeListener(_animationListener);
    widget.controller.removeListener(_addListener);
    _currentIndex.dispose();
    if (_friendsListenerAdded) {
      di<HomeBloc>().add(const FriendsRemoveListenerEvent());
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingOnly(bottom: 10),
      child: Row(
        children: [
          Expanded(
            child: AppTabBar(onTap: (value) => _currentIndex.value = value, controller: widget.controller, indicator: BoxDecoration(
                gradient:
                    RoomColors.gradientLinearTabBar(ColorManager.primary),
                borderRadius: 5.5.radius,
              ), isScrollable: true, inactiveStyle: context.bodyMedium.copyWith(
                fontSize: AppText.minSize.sp,
                fontWeight: FontWeight.w500,
                color: ColorManager.textPrimary.withValues(alpha: 0.4),
              ), activeStyle: context.bodyMedium.copyWith(
                fontSize: AppText.minSize.sp,
                fontWeight: FontWeight.w600,
                color: ColorManager.buttonTextColor,
              ), tabs: List.generate(
                titles.length,
                (index) {
                  // Performance fix: only rebuild the tab that changes
                  return ValueListenableBuilder<int>(
                    valueListenable: _currentIndex,
                    builder: (context, selectedIndex, _) {
                      final isSelected = selectedIndex == index;
                      return Container(
                        padding: context.paddingSymmetric(
                            horizontal: 15, vertical: 5.5),
                        decoration: BoxDecoration(
                          gradient: isSelected
                              ? RoomColors.gradientLinearTabBar(
                                  ColorManager.primary,
                                )
                              : null,
                          color: isSelected ? null : ColorManager.surfaceCardColor,
                          borderRadius: 5.5.radius,
                        ),
                        child: Text(
                          titles[index],
                          style: context.bodyMedium.copyWith(
                            fontSize: AppText.minSize.sp,
                            fontWeight:
                                isSelected ? FontWeight.w600 : FontWeight.w500,
                            color: isSelected
                                ? ColorManager.buttonTextColor
                                : ColorManager.textPrimary
                                    .withValues(alpha: 0.4),
                          ),
                        ),
                      );
                    },
                  );
                },
              )),
          ),
          AppSpace.xs.wBox,
        ],
      ),
    );
  }
}

class RoomsWithCarouselGrid extends StatelessWidget {
  final List<RoomEntity> rooms;
  final RequestState reqState;
  final VoidCallback onTap;
  final bool scrollable;
  final ScrollController? controller;
  final String? type;
  final bool isPaginating;

  const RoomsWithCarouselGrid({
    super.key,
    required this.rooms,
    required this.reqState,
    required this.onTap,
    this.scrollable = false,
    this.controller,
    this.type,
    this.isPaginating = false,
  });

  // Cache grid delegates to avoid recreation
  static final _firstGridDelegate = SliverGridDelegateWithFixedCrossAxisCount(
    crossAxisCount: 2,
    mainAxisSpacing: 17.5.h,
    crossAxisSpacing: 17.5.w,
    childAspectRatio: 0.85,
  );

  static final _secondGridDelegate = SliverGridDelegateWithFixedCrossAxisCount(
    crossAxisCount: 2,
    mainAxisSpacing: 10.h,
    crossAxisSpacing: 10.w,
    childAspectRatio: 0.85,
  );

  @override
  Widget build(BuildContext context) {
    final count = rooms.length;
    const firstGridCount = RoomHomeLayout.middleAfter;
    final firstItemCount = count >= firstGridCount ? firstGridCount : count;
    final secondItemCount = count > firstGridCount ? count - firstGridCount : 0;

    // Use single BlocBuilder wrapping all room cards instead of per-item
    return BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
      bloc: di<FetchUserDataBloc>(),
      buildWhen: (previous, current) => previous.reqState != current.reqState,
      builder: (context, userState) {
        final isLoaded = userState.reqState.isLoaded;

        // Performance fix: Use CustomScrollView with Slivers instead of
        // GridView.builder(shrinkWrap: true) inside SingleChildScrollView.
        // Slivers lazily build only visible children, reducing memory & build time.
        return CustomScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          controller: scrollable ? controller : null,
          slivers: [
            if (scrollable)
              SliverPadding(
                padding: context.paddingOnly(top: 10),
                sliver: const SliverToBoxAdapter(child: SizedBox.shrink()),
              ),

            // Handling data state (loading/error/empty)
            if (reqState.isLoading || reqState.isError || count == 0)
              SliverToBoxAdapter(
                child: Padding(
                  padding: context.paddingSymmetric(horizontal: 10),
                  child: AppAsyncView(
                    reqState: reqState,
                    title: RoomStrings.noRooms.tr(),
                    subTitle: RoomStrings.noRoomsMsg.tr(),
                    onTap: onTap,
                    childEmpty: const SizedBox(),
                    child: const SizedBox.shrink(),
                  ),
                ),
              ),

            // First grid (top 4 rooms with SVGA)
            if (firstItemCount > 0 && reqState.isLoaded)
              SliverPadding(
                padding: context.paddingSymmetric(horizontal: 10),
                sliver: SliverGrid.builder(
                  itemCount: firstItemCount,
                  gridDelegate: _firstGridDelegate,
                  itemBuilder: (context, index) {
                    final room = rooms[index];
                    return RepaintBoundary(
                      child: RoomCardBody(
                        key: ValueKey('audio_room_${room.id}'),
                        data: room,
                        isLoading: isLoaded,
                        isShowSVGA: true,
                        rank: index + 1,
                      ),
                    );
                  },
                ),
              ),

            if (reqState.isLoading) SliverToBoxAdapter(child: AppSpace.md.hBox),

            // Second grid (remaining rooms - lazily built)
            if (secondItemCount > 0)
              SliverPadding(
                padding: context.paddingSymmetric(horizontal: 10),
                sliver: SliverGrid.builder(
                  itemCount: secondItemCount,
                  gridDelegate: _secondGridDelegate,
                  itemBuilder: (context, index) {
                    final room = rooms[index + firstGridCount];
                    return RepaintBoundary(
                      child: RoomCardBody(
                        key: ValueKey('audio_room_${room.id}'),
                        data: room,
                        isLoading: isLoaded,
                      ),
                    );
                  },
                ),
              ),

            if (isPaginating)
              const SliverToBoxAdapter(
                child: AppLoading.inline(),
              ),
          ],
        );
      },
    );
  }
}

