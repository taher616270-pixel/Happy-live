import 'package:flutter/foundation.dart' show listEquals;
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/features/room/presentation/home_rooms/room_list_warm_gate.dart';
import 'package:general/src/features/room/home_looks/header_looks.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/shared/header_look.dart';
import 'package:general/src/features/room/home_looks/shared/home_tabs.dart';
import 'package:general/src/features/room/home_looks/shared/theme_image_layer.dart';
import 'package:general/src/features/room/presentation/home/view/widgets/home_empty_state.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/discover/discover_sections.dart';
import 'package:general/src/core/widgets/home_actions_row.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/home_looks/shared/themed_home_tabs.dart';

/// The home page of every themed UI variant.
///
/// A variant is a DESCRIPTION, not a page. The tab order (Related, Trending,
/// [Live], Discover), the panel's default-screen honouring, the two-phase
/// bootstrap, the per-tab lazy fetches and the dispose teardown are identical
/// for every skin and are written once, here. A skin describes only its chrome,
/// its games button, its backdrop and its four bodies.
///
/// adb34ee45 is what the copy cost: it had to go back and hand each skin six
/// fixes the other already had, one of which had asri's profile wired to the
/// wrong flag, so the customer saw the DEFAULT profile inside a asri shell.
class ThemedHomePage extends StatefulWidget {
  const ThemedHomePage({
    super.key,
    required this.header,
    required this.buildRelated,
    required this.buildTrending,
    required this.buildOtherTab,
    required this.buildDiscover,
    required this.wrap,
    this.backgroundColor,
    this.labels,
    this.discoverBefore = const {},
    this.hide = const {},
    this.ownDiscover = false,
  });

  /// The ids of registered tabs this skin puts after Discover (see [ThemedHomeLayout]).
  final Set<String> discoverBefore;

  /// The skin draws the Discover slot itself and keeps it whether or not the Discover feature is open (see [ThemedHomeLayout.ownDiscover]).
  final bool ownDiscover;

  /// The ids of tabs this skin does not carry (see [ThemedHomeLayout.hide]).
  final Set<String> hide;

  /// The header this skin draws when no header look is chosen (`voice_rooms.header`): what it puts above the tab view (asri one header
  /// row carrying its TabBar, zujaji a header plus a chip strip with spacing; the tab controller drives whichever shows the tabs and the
  /// labels come from the shared [tabLabels]) and the circle inside the games FAB (the gate and the route it opens are the same for every
  /// skin, so only the circle is described). A chosen header look replaces it.
  final RoomsHeaderLook header;

  final Widget Function(HomeBloc bloc) buildRelated;
  final Widget Function(HomeBloc bloc) buildTrending;
  /// The body of a tab the page does not draw itself (the registered tabs between Trending and Discover), in this skin's look.
  final Widget Function(HomeTabEntry tab) buildOtherTab;
  final Widget Function(HomeBloc bloc) buildDiscover;

  /// The backdrop the scaffold is placed on; a skin that paints nothing behind
  /// it passes the child straight back.
  final Widget Function(Widget child) wrap;

  /// Passed straight to [Scaffold.backgroundColor]. `null` means "leave it to
  /// the ThemeData", which is what a page that omitted the argument did.
  final Color? backgroundColor;

  /// The names of the tabs when the skin calls them something else (the mico home: Following, Most Watched), in tab order. A header
  /// below the page reads them through [HomeTabLabels]; null = the shared names.
  final List<String> Function()? labels;

  /// The tab labels, in tab order. A skin that draws its own tab strip reads
  /// them from here so the labels cannot drift from the index maths below.
  static List<String> get tabLabels => labelsFor();

  /// The strip, with a shell's own names for the first two tabs when it has
  /// them.
  ///
  /// The tabs themselves are shared — the same two surfaces, in the same order,
  /// under the same audio-rooms gate — so only what they are CALLED varies.
  /// Passing labels rather than letting a shell rebuild the list keeps the gate
  /// in one place: a skin cannot accidentally leave a tab on the strip that the
  /// panel switched off.
  static List<String> labelsFor({String? related, String? trending, String? discover, Set<String> discoverBefore = const {}, Set<String> hide = const {}, bool ownDiscover = false}) => [
        // Related and Trending are audio-room surfaces; a panel that switched
        // audio rooms off must not leave their labels on the strip. See
        // [ThemedHomeTab].
        for (final id in ThemedHomeLayout(discoverBefore: discoverBefore, hide: hide, ownDiscover: ownDiscover).ids)
          switch (id) {
            'related' => (related ?? HomeLooksStrings.relatedTabLabel).tr(),
            'trending' => (trending ?? HomeLooksStrings.trendingTabLabel).tr(),
            'discover' => (discover ?? HomeLooksStrings.discover).tr(),
            _ => (homeTabsBesides(const {}).firstWhere((e) => e.id == id).titleKey ?? '').tr(),
          },
      ];

  @override
  State<ThemedHomePage> createState() => _ThemedHomePageState();
}

class _ThemedHomePageState extends State<ThemedHomePage>
    with TickerProviderStateMixin {
  late final TabController _parentTabController;
  late final ThemedHomeLayout _layout = ThemedHomeLayout(discoverBefore: widget.discoverBefore, hide: widget.hide, ownDiscover: widget.ownDiscover);
  final _bloc = di<HomeBloc>();

  /// Whether THIS page has installed the Follow scroll listener.
  ///
  /// [HomeBloc] is a lazySingleton, so `reqStateFollow` stays `loaded` for the
  /// rest of the session while the ScrollController it guards is torn down and
  /// rebuilt with the page. Installing the listener under the `!isLoaded` fetch
  /// guard therefore worked exactly once: after the first teardown (any
  /// `pushNamedAndRemoveUntil(Routes.layout)` — the splash banner, a family
  /// exit, an agency dialog) [dispose] had removed it and the guard was already
  /// false, so the Related grid never paginated again. This flag gives the page
  /// a once-per-mount lifecycle without re-adding it on every tab tap (the
  /// listener fires twice per switch).
  bool _followListenerAdded = false;

  @override
  void initState() {
    super.initState();
    // Honor the panel's default screen: open on the tab it names when that
    // tab is carried now; otherwise the strip's own
    // default. Both the length and the index come from [ThemedHomeTab], which
    // also drops the two audio tabs when the panel switched audio rooms off.
    _parentTabController = TabController(
      length: _layout.count,
      vsync: this,
      initialIndex: _layout.initial,
    );

    // Phase 1: Critical data
    if (!_bloc.state.reqStatePopular.isLoaded &&
        homeTabShown('rooms')) {
      _bloc.add(const FetchPopularRoomsEvent(isPopularLoading: true));
    }

    if (homeTabShown('rooms')) {
      _bloc.add(const PopularAddListenerEvent());

    }

    // Phase 2: Secondary data
    WidgetsBinding.instance.addPostFrameCallback((_) {
      PlaceActions.fire('country.picker', {'op': 'load_categories'});
      for (final hook in homeShownHooks.visible()) {
        hook.run(context);
      }
    });

    _parentTabController.addListener(_tabListener);
  }

  void _tabListener() {
    final int discoverIndex = _layout.discover;
    final int index = _parentTabController.index;

    if (index == _layout.related) {
      // Related tab: the page owns the Follow slice for every skin (the skins'
      // Related bodies only draw it), so the first page is fetched once and the
      // scroll listener installed once, whichever look is on.
      if (!_bloc.state.reqStateFollow.isLoaded) {
        _bloc.add(const FetchFollowRoomsEvent());
      }
      // Outside the fetch guard: the rooms are cached across a page teardown,
      // the scroll listener is not. See [_followListenerAdded].
      if (!_followListenerAdded) {
        _followListenerAdded = true;
        _bloc.add(const FollowAddListenerEvent());
      }
    } else if (index == discoverIndex && homeTabShown('discover')) {
      // Discover tab — games + discover banners only (rooms removed).
      DiscoverSections.load();
    }
  }

  @override
  void dispose() {
    _parentTabController.removeListener(_tabListener);
    _parentTabController.dispose();
    if (homeTabShown('rooms')) {
      _bloc.add(const PopularRemoveListenerEvent());
    }
    if (_followListenerAdded) {
      _bloc.add(const FollowRemoveListenerEvent());
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => RoomListWarmGate(
        enabled: homeTabShown('rooms'),
        child: RoomsHeaderLooked(builder: (context, look) => _page(context, look ?? widget.header)),
      );

  Widget _page(BuildContext context, RoomsHeaderLook header) {
    return widget.wrap(
      ThemeImageLayer(child: HomeTabLabels(
        labels: widget.labels?.call() ?? ThemedHomePage.tabLabels,
        child: Scaffold(
        // A chosen top bar is painted BEHIND this scaffold by [wrap], so the
        // skin's own page fill has to step aside for it: asri wrapped
        // itself in the band and then covered it with an opaque page, which
        // is the same as never having wrapped at all.
        backgroundColor:
            BackgroundImgWidget.pageFillUnderHeaderBand(widget.backgroundColor),
        // Games entry FAB — the games feature's floating home action (same
        // gate, destination and icon in every skin).
        floatingActionButton: const HomeActionsRow(placement: HomeActionPlacement.floating),
        body: SafeArea(
          bottom: false,
          child: Column(
            children: [
              // Header: the skin's chrome
              ...header.buildChrome(_parentTabController, _bloc),
              // Tab content
              Expanded(
                child: HomeTabs.none
                    ? const HomeEmptyState(showSearch: false)
                    : AppTabPages(
                  controller: _parentTabController,
                  children: [
                    // The strip in the layout's order: Related and Trending (the audio-room surfaces, present only while the panel
                    // keeps audio rooms on), the other registered tabs (the lists of other features), and Discover.
                    for (final id in _layout.ids)
                      switch (id) {
                        'related' => widget.buildRelated(_bloc),
                        'trending' => widget.buildTrending(_bloc),
                        'discover' => widget.buildDiscover(_bloc),
                        _ => widget.buildOtherTab(_layout.others.firstWhere((e) => e.id == id)),
                      },
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
      )),
    );
  }
}

/// The tab names the page handed down: a header below it asks here, so it shows the words the page's tabs carry and not a second copy of them.
class HomeTabLabels extends InheritedWidget {
  const HomeTabLabels({super.key, required this.labels, required super.child});

  final List<String> labels;

  /// The names the nearest page carries; the shared names when there is none.
  static List<String> of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<HomeTabLabels>()?.labels ?? ThemedHomePage.tabLabels;

  @override
  bool updateShouldNotify(HomeTabLabels old) => !listEquals(labels, old.labels);
}
