import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/header_looks.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_backdrop.dart';
import 'package:general/src/features/room/home_looks/mico/mico_explore_body.dart';
import 'package:general/src/features/room/home_looks/mico/mico_lives_body.dart';
import 'package:general/src/features/room/home_looks/mico/mico_trending_body.dart';
import 'package:general/src/features/room/home_looks/shared/themed_home_page.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';

/// The mico home: the shared [ThemedHomePage] wearing the mico chrome: a soft band across the top (from panel roles), the underlined text
/// tabs with the search and header actions beside them, the wide banner under them and the two-column cover grid below.
///
/// Everything that decides BEHAVIOUR (which tabs exist, which opens first, the per-tab fetches, the games gate) stays in [ThemedHomePage]; this
/// is only the skin, which is why the mico home honours every panel flag its siblings honour. The header is the header look's when one is chosen
/// (`voice_rooms.header`), else the mico bar.
class MicoHomePage extends StatelessWidget {
  const MicoHomePage({super.key});

  /// The strip is Follow / Trend / Events (owner decision 11-27, like the video home): there is no Live tab (the streams are the Trend tab) and no Explore tab.
  static const Set<String> hide = {'live', 'discover'};

  /// The names of the tabs. The parameter lets a test pick the language without touching the stored preference.
  static List<String> tabLabels({String? languageCode}) => ThemedHomePage.labelsFor(
        related: HomeLooksStrings.micoFollow,
        trending: HomeLooksStrings.trend,
        discover: HomeLooksStrings.micoExplore,
        hide: hide,
      );

  /// Follow is the live streams of the people the reader follows (the live feature's `follow` slice), and nothing else: the followed ROOMS are the Audio page's Follow
  /// tab (owner decision 11-27: each page has its own Follow and Trend). With the live feature closed there is nothing to list, so the tab shows the live empty state.
  static Widget buildFollow(HomeBloc bloc) =>
      MicoLivesBody.slice('follow') ?? Builder(builder: (context) => SingleChildScrollView(child: MicoLivesBody.args.emptyState!(context)));

  /// Trend is the live streams only, in the live slice's own grid (owner decision 11-27: no rooms on the home Trend tab; the rooms are the Audio tab's). With the
  /// live feature closed there is nothing to list, so the tab shows the live empty state and no room card.
  static Widget buildTrend(HomeBloc bloc) =>
      MicoLivesBody.slice('trend') == null ? Builder(builder: (context) => SingleChildScrollView(child: MicoLivesBody.args.emptyState!(context))) : _MicoTrendTab(bloc: bloc);

  @override
  Widget build(BuildContext context) => ThemedHomePage(
        // The backdrop is the gradient behind the scaffold; the scaffold itself must not paint over it.
        wrap: (child) => MicoBackdrop(child: child),
        backgroundColor: ColorManager.transparent,
        labels: tabLabels,
        hide: hide,
        header: micoHeader,
        buildRelated: buildFollow,
        buildTrending: buildTrend,
        buildOtherTab: (tab) => MicoLivesBody(tabId: tab.id),
        buildDiscover: (bloc) => const MicoExploreBody(),
      );
}

/// The Trend tab while the live feature is open: owns the paged list of the trending streams (made when the feature is open, given back when the tab goes) and
/// draws them as the tiles of the one grid, with no audio room among them.
class _MicoTrendTab extends StatefulWidget {
  const _MicoTrendTab({required this.bloc});

  final HomeBloc bloc;

  @override
  State<_MicoTrendTab> createState() => _MicoTrendTabState();
}

class _MicoTrendTabState extends State<_MicoTrendTab> {
  MicoLiveFeed? _feed;

  @override
  void dispose() {
    _feed?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final slice = MicoLivesBody.slice('trend');
    if (slice == null) return SingleChildScrollView(child: MicoLivesBody.args.emptyState!(context));
    if (_feed == null) {
      _feed = MicoLivesBody.feedOf('trend');
      _feed?.refresh();
    }
    final feed = _feed;
    return feed == null ? slice : MicoTrendingBody(bloc: widget.bloc, grid: true, live: feed, showRooms: false);
  }
}
