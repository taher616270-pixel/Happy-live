import 'package:general/src/features/moment/moment_assets.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/domain/entities/moment_requests.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/moment_page_tab.dart';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/features/moment/presentation/moment_gift_sent.dart';
import 'package:general/src/features/moment/presentation/view/component/add_moment/add_moment_screen.dart';
import 'package:general/src/features/moment/presentation/view/moment_search_screen.dart';
import 'package:general/src/features/moment/presentation/view/widgets/moment_empty_panel.dart';
import 'package:general/src/features/moment/presentation/view/widgets/moment_feed_card.dart';

part 'widgets/moment_tab_bar.dart';

/// A tab of the moments page became current. Tab 0 is the moments themselves
/// (nothing to wake); the others belong to the features that registered them
/// and load their data when opened.
void enterMomentPageTab(List<MomentPageTab> extras, int index) {
  if (index < 1 || index > extras.length) return;
  extras[index - 1].onEntered?.call();
}

/// The place right under the search, for a row a feature offers to the feed (a strip of people's statuses, say). Whoever fills it draws its
/// own widget under `builder`; nobody filling it leaves no row and no space. The moments name no feature here.
const String feedTopStripPlace = 'feed.top_strip';

/// The row of [feedTopStripPlace]. An entry may hand `shown` (a `ValueListenable<bool>`) in its data: false takes the entry out, and when no
/// entry is left the row and its space are gone; an entry without `shown` is always there.
class _TopStrip extends StatelessWidget {
  const _TopStrip({required this.loading});

  final bool loading;

  @override
  Widget build(BuildContext context) {
    final entries = Places.entries(feedTopStripPlace);
    if (entries.isEmpty) return const SizedBox.shrink();
    final shown = [for (final e in entries) if (e.data['shown'] is ValueListenable<bool>) e.data['shown']! as ValueListenable<bool>];
    return ListenableBuilder(
      listenable: Listenable.merge(shown),
      builder: (context, _) {
        final anyShown = entries.any((e) {
          final s = e.data['shown'];
          return s is! ValueListenable<bool> || s.value;
        });
        if (!anyShown) return const SizedBox.shrink();
        return Padding(
          padding: EdgeInsets.only(bottom: AppSpace.md.h),
          child: loading ? AppSkeleton.statusStrip(ownerRing: true) : const PlaceView(feedTopStripPlace),
        );
      },
    );
  }
}

class MomentPage extends StatefulWidget {
  const MomentPage({super.key});

  @override
  State<MomentPage> createState() => _MomentPageState();
}

class _MomentPageState extends State<MomentPage> with TickerProviderStateMixin {
  late final TabController _controller;
  // The moments are the first page; the rest are whatever features registered (none draws a tab bar).
  late final List<MomentPageTab> _extraTabs = momentPageTabs.visible();
  final _bloc = di<MomentBloc>();

  @override
  void initState() {
    _controller = TabController(length: 1 + _extraTabs.length, vsync: this);
    _controller.addListener(() {
      _bloc.add(ChangeRankIconEvent(isAddMoment: _controller.index == 0));
      enterMomentPageTab(_extraTabs, _controller.index);
    });
    if (_bloc.state.isAddMoment == false) {
      _bloc.add(const ChangeRankIconEvent(isAddMoment: true));
    }
    super.initState();
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final feed = MomentFeedBody(bloc: _bloc);
    return BackgroundImgWidget.headerBandIfChosen(
      AppScaffold(
        showAppBar: false,
        backgroundColor: BackgroundImgWidget.pageFillUnderHeaderBand(ColorManager.scaffoldBg),
        body: SafeArea(
          child: _extraTabs.isEmpty
              ? feed
              : Column(
                  children: [
                    Align(alignment: AlignmentDirectional.centerStart, child: _MomentTabBar(controller: _controller, extraTabs: _extraTabs)),
                    AppSpace.md.hBox,
                    Expanded(
                      child: AppTabPages(
                        controller: _controller,
                        children: [feed, for (final tab in _extraTabs) tab.pageBuilder(context)],
                      ),
                    ),
                  ],
                ),
        ),
      ),
      mode: HeaderMode.main,
    );
  }
}

/// The one feed of the moments, from the top: the search, the row a feature may put under it (the statuses; not drawn when nobody fills it), the box that opens the composer, then the cards in the server's order.
class MomentFeedBody extends StatefulWidget {
  const MomentFeedBody({super.key, required this.bloc});

  final MomentBloc bloc;

  @override
  State<MomentFeedBody> createState() => _MomentFeedBodyState();
}

class _MomentFeedBodyState extends State<MomentFeedBody> {
  MomentBloc get _bloc => widget.bloc;

  @override
  void initState() {
    super.initState();
    _bloc.add(const AddListenerMomentEvent());
    if (!_bloc.state.reqState.isLoaded) _bloc.add(const FetchMomentData(isRefresh: true));
  }

  @override
  void dispose() {
    _bloc.add(const RemoveListenerMomentEvent());
    super.dispose();
  }

  void _openComposer() {
    _bloc.add(const InitializeFormEvent());
    Navigator.push(context, MaterialPageRoute(builder: (_) => const AddMomentScreen()));
  }

  void _openSearch() => Navigator.push(context, MaterialPageRoute(builder: (_) => MomentSearchScreen(bloc: _bloc)));

  /// Pulling the page down asks for the first page of the feed again, and tells every entry of the top strip place that handed a `refresh`
  /// callback in its data (a row that went away with a failed load comes back this way). The page names none of them.
  Future<void> _refresh() async {
    _bloc.add(const FetchMomentData(isRefresh: true));
    await Future.wait([
      for (final entry in Places.entries(feedTopStripPlace))
        if (entry.data['refresh'] is Function) Future<void>.sync(() => (entry.data['refresh']! as Function)()),
    ]);
  }

  Widget _header(MomentStates state) {
    final me = MyDataModel.getInstance();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        Padding(
          padding: EdgeInsets.fromLTRB(AppSpace.md.w, AppSpace.sm.h, AppSpace.md.w, AppSpace.sm.h),
          child: GestureDetector(
            key: const ValueKey('moment_search_entry'),
            behavior: HitTestBehavior.opaque,
            onTap: _openSearch,
            child: AbsorbPointer(child: AppSearchField(hint: MomentStrings.searchMoments, overHeader: true)),
          ),
        ),
        // a feature's row sits right under the search; while the first page loads its place shows the row's skeleton (a place nobody fills, or whose fillers all say `shown` is false, draws nothing and takes no space)
        _TopStrip(loading: state.moments.isEmpty && state.reqState == RequestState.loading),
        Padding(
          padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.xs.h),
          child: AppComposerPrompt(
            avatar: UserImage(image: me.profile?.image ?? '', displayName: me.name ?? '', imageSize: AppSize.avatarSm.w),
            hint: MomentStrings.composerHint.tr(),
            actionLabel: MomentStrings.addPictureAction.tr(),
            onTap: _openComposer,
          ),
        ),
        AppSpace.md.hBox,
      ],
    );
  }

  Widget _states(MomentStates state) {
    if (state.moments.isEmpty && state.reqState == RequestState.loading) {
      return Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w),
        child: Column(children: [
          AppSkeleton.post(),
          AppSpace.md.hBox,
          AppSkeleton.post(),
        ]),
      );
    }
    if (state.moments.isEmpty && state.reqState == RequestState.error) {
      return Padding(
        padding: EdgeInsets.only(top: AppSpace.xxxl.h),
        child: MomentEmptyPanel(
          art: const AppQuietDisc(AppSvg.close),
          title: MomentStrings.loadFailed,
          actionLabel: MomentStrings.retry,
          onAction: () => _bloc.add(const FetchMomentData(isRefresh: true)),
        ),
      );
    }
    if (state.moments.isEmpty) {
      return Padding(
        padding: EdgeInsets.only(top: AppSpace.hero.h),
        child: MomentEmptyPanel(
          art: Image.asset(MomentAssets.emptyStateArt, width: 110.w),
          title: MomentStrings.emptyFeedTitle,
          actionLabel: MomentStrings.emptyFeedAction,
          onAction: _openComposer,
        ),
      );
    }
    return const SizedBox.shrink();
  }

  @override
  Widget build(BuildContext context) {
    return hostMomentGifts(child: BlocBuilder<MomentBloc, MomentStates>(
      bloc: _bloc,
      buildWhen: (p, c) => p.moments != c.moments || p.reqState != c.reqState || p.isPaginatingMoment != c.isPaginatingMoment,
      builder: (context, state) {
        return RefreshIndicatorWidget(
          onRefresh: _refresh,
          child: CustomScrollView(
            controller: state.scrollControllerMoment,
            physics: const AlwaysScrollableScrollPhysics(),
            slivers: [
              SliverToBoxAdapter(child: _header(state)),
              SliverToBoxAdapter(child: _states(state)),
              SliverList(
                delegate: SliverChildBuilderDelegate(
                  (context, i) => Padding(
                    padding: EdgeInsets.only(left: AppSpace.md.w, right: AppSpace.md.w, bottom: AppSpace.md.h),
                    child: MomentFeedCard(
                      key: ValueKey('moment_${state.moments[i].momentId}'),
                      moment: state.moments[i],
                      index: i,
                      type: MomentType.popular,
                      bloc: _bloc,
                    ),
                  ),
                  childCount: state.moments.length,
                ),
              ),
              if (state.isPaginatingMoment) const SliverToBoxAdapter(child: AppLoading.inline()),
              SliverToBoxAdapter(child: SizedBox(height: AppSpace.xl.h)),
            ],
          ),
        );
      },
    ));
  }
}
