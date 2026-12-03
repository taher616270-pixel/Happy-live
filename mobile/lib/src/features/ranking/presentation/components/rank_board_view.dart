import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/domain/entities/ranking_entity.dart';
import 'package:general/src/features/ranking/domain/entities/user_top_entity.dart';
import 'package:general/src/features/ranking/ranking_strings.dart';

import '../widgets/rank_podium.dart';
import '../widgets/rank_row.dart';
import '../widgets/rank_self_row.dart';

/// Where the sheet of an empty or failed board begins, under the top of the page (the stage stays in view above it).
const double _emptyLead = 96;

/// What one period of a board holds: the request's state, the answer, and the call that asks again.
class RankPeriod {
  final RequestState state;
  final RankingEntity? data;
  final String emptyTitle;
  final VoidCallback refresh;

  const RankPeriod({
    required this.state,
    required this.data,
    required this.emptyTitle,
    required this.refresh,
  });

  /// Nothing asked yet counts as loading: until the answer comes the page shows its skeleton, never an empty board.
  bool get isLoading => state.isLoading || state == RequestState.idle;
}

/// One board: the period pill, the four periods (one page each, built by one widget), and the reader's own row pinned under them. Every board
/// of the screen is this widget; they differ only by their data and their unit icon.
class RankBoardView extends StatefulWidget {
  final TabController controller;
  final TabController rankController;
  final List<RankPeriod> periods;
  final int legacyIndex;

  const RankBoardView({
    super.key,
    required this.controller,
    required this.rankController,
    required this.periods,
    required this.legacyIndex,
  });

  @override
  State<RankBoardView> createState() => _RankBoardViewState();
}

class _RankBoardViewState extends State<RankBoardView>
    with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  @override
  Widget build(BuildContext context) {
    super.build(context);
    return Column(
      children: [
        AppSpace.sm.hBox,
        RankPeriods(controller: widget.controller),
        AppSpace.md.hBox,
        Expanded(
          child: NotificationListener<ScrollNotification>(
            onNotification: _handOff,
            child: AppTabPages(
              controller: widget.controller,
              children: [
                for (final p in widget.periods)
                  _PeriodPage(period: p, legacyIndex: widget.legacyIndex),
              ],
            ),
          ),
        ),
        AnimatedBuilder(
          animation: widget.controller,
          builder: (context, _) {
            final p = widget.periods[widget.controller.index];
            if (p.isLoading) return const _SelfSkeleton();
            return RankSelfRow(
              self: p.data?.userEntity,
              index: widget.legacyIndex,
            );
          },
        ),
      ],
    );
  }

  /// A drag past the first or last period moves to the neighbouring board.
  bool _handOff(ScrollNotification n) {
    if (n is OverscrollNotification) {
      final dx = n.dragDetails?.delta.dx ?? 0;
      final rank = widget.rankController;
      if (dx < 0 &&
          rank.index != rank.length - 1 &&
          widget.controller.index == widget.controller.length - 1) {
        rank.animateTo(
          rank.index + 1,
          curve: Curves.decelerate,
          duration: const Duration(milliseconds: 200),
        );
      }
      if (dx > 0 && rank.index != 0 && widget.controller.index == 0) {
        rank.animateTo(rank.index - 1);
      }
    }
    return true;
  }
}

class _PeriodPage extends StatelessWidget {
  final RankPeriod period;
  final int legacyIndex;

  const _PeriodPage({required this.period, required this.legacyIndex});

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, box) {
        final podiumHeight = RankPodium.heightFor(
          box.maxWidth,
          readerBelow: RankPodium.readerBelow(period.data?.usersEntity ?? const []),
        );
        if (period.isLoading) {
          return _Loading(height: box.maxHeight, podiumHeight: podiumHeight);
        }
        final failed = period.state.isError || period.state.isOffline || period.state.userBan;
        if (failed) {
          // A failure is drawn on the sheet, not on the stage: the kit's error panel writes in the ink of a surface, and on the dark stage it was
          // dark on dark (title and line unreadable).
          return Column(
            children: [
              const SizedBox(height: _emptyLead),
              Expanded(
                child: _Sheet(
                  minHeight: 0,
                  child: AppAsyncView(
                    reqState: period.state,
                    title: period.emptyTitle,
                    subTitle: RankingStrings.noUsersMsg,
                    onTap: period.refresh,
                    child: const SizedBox.shrink(),
                  ),
                ),
              ),
            ],
          );
        }
        return AppAsyncView(
          reqState: period.state,
          title: period.emptyTitle,
          subTitle: RankingStrings.noUsersMsg,
          onTap: period.refresh,
          child: RefreshIndicatorWidget(
            onRefresh: () async => period.refresh(),
            child: _Loaded(
              period: period,
              unit: RankSelfRow.unitIconFor(legacyIndex),
              legacyIndex: legacyIndex,
              podiumHeight: podiumHeight,
              viewport: box.maxHeight,
            ),
          ),
        );
      },
    );
  }
}

/// A board with the places it has: the podium over the sheet. The sheet reaches the foot of the viewport whatever the number of rows.
class _Loaded extends StatelessWidget {
  final RankPeriod period;
  final Widget unit;
  final double podiumHeight;
  final double viewport;
  final int legacyIndex;

  const _Loaded({
    required this.legacyIndex,
    required this.period,
    required this.unit,
    required this.podiumHeight,
    required this.viewport,
  });

  @override
  Widget build(BuildContext context) {
    final data = period.data;
    final top = data?.usersEntity ?? const <UserTopEntity>[];
    final others = data?.otherUsersEntity ?? const <UserTopEntity>[];
    final nobody = top.every((u) => (u.userId ?? 0) <= 0) && others.isEmpty;
    final lead = nobody ? _emptyLead : podiumHeight;
    final minSheet = (viewport - lead).clamp(0.0, double.infinity);
    return CustomScrollView(
      physics: const AlwaysScrollableScrollPhysics(),
      slivers: [
        SliverToBoxAdapter(
          child:
              nobody
                  ? SizedBox(height: lead)
                  : RankPodium(top: top, unitIcon: unit, legacyIndex: legacyIndex),
        ),
        SliverToBoxAdapter(
          child: _Sheet(
            minHeight: minSheet,
            child:
                nobody
                    ? SizedBox(
                      height: minSheet,
                      child: AppEmptyState(
                        circled: true,
                        icon: Icons.emoji_events_outlined,
                        title: period.emptyTitle,
                        message: RankingStrings.noUsersMsg,
                        actionLabel: RankingStrings.refresh,
                        onAction: period.refresh,
                      ),
                    )
                    : others.isEmpty
                    ? SizedBox(
                      height: minSheet,
                      child: const AppEmptyState(
                        title: RankingStrings.noOthers,
                      ),
                    )
                    : Column(
                      children: [
                        for (var i = 0; i < others.length; i++) ...[
                          RankRow(
                            user: others[i],
                            position: i + 4,
                            unitIcon: unit,
                          ),
                          if (i != others.length - 1)
                            Padding(
                              padding: EdgeInsetsDirectional.only(
                                start: AppSpace.xxxl.w + AppSpace.xxxl.w,
                                end: AppSpace.lg.w,
                              ),
                              child: const AppDivider(),
                            ),
                        ],
                        AppSpace.lg.hBox,
                      ],
                    ),
          ),
        ),
      ],
    );
  }
}

class _Sheet extends StatelessWidget {
  final double minHeight;
  final Widget child;

  const _Sheet({required this.minHeight, required this.child});

  @override
  Widget build(BuildContext context) {
    return Container(
      key: const ValueKey('rank_sheet'),
      width: double.infinity,
      constraints: BoxConstraints(minHeight: minHeight),
      decoration: BoxDecoration(
        color: AppRole.surface,
        border: Border(top: BorderSide(color: AppRole.border)),
        borderRadius: BorderRadius.vertical(
          top: AppRadius.sheet.radiusCircular,
        ),
      ),
      child: child,
    );
  }
}

class _SkeletonPlace extends StatelessWidget {
  final double disc;
  final double name;

  const _SkeletonPlace({required this.disc, required this.name});

  @override
  Widget build(BuildContext context) => Column(
    mainAxisSize: MainAxisSize.min,
    children: [
      AppSkeleton.circle(size: disc, onPicture: true),
      AppSpace.sm.hBox,
      AppSkeleton(width: name, height: 14, onPicture: true),
    ],
  );
}

/// The board while it loads: three discs and their names where the podium will be, six rows on the sheet. No spinner, no placeholder place.
class _Loading extends StatelessWidget {
  final double height;
  final double podiumHeight;

  const _Loading({required this.height, required this.podiumHeight});

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      physics: const NeverScrollableScrollPhysics(),
      child: Column(
        children: [
          SizedBox(
            height: podiumHeight,
            child: const Stack(
              children: [
                Align(
                  alignment: Alignment(0, -0.75),
                  child: _SkeletonPlace(disc: 64, name: 110),
                ),
                Align(
                  alignment: Alignment(-0.8, 0.8),
                  child: _SkeletonPlace(disc: 52, name: 90),
                ),
                Align(
                  alignment: Alignment(0.8, 0.8),
                  child: _SkeletonPlace(disc: 52, name: 90),
                ),
              ],
            ),
          ),
          _Sheet(
            minHeight: (height - podiumHeight).clamp(0.0, double.infinity),
            child: Column(
              children: [
                for (var i = 0; i < 6; i++)
                  SizedBox(
                    height: RankRow.height,
                    child: Padding(
                      padding: context.paddingSymmetric(
                        horizontal: AppSpace.lg,
                      ),
                      child: Row(
                        children: [
                          const AppSkeleton.circle(size: 48),
                          AppSpace.md.wBox,
                          Column(
                            mainAxisAlignment: MainAxisAlignment.center,
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const AppSkeleton(width: 110, height: 14),
                              AppSpace.xs.hBox,
                              const AppSkeleton(width: 48, height: 12),
                            ],
                          ),
                          const Spacer(),
                          const AppSkeleton(width: 84, height: 14),
                        ],
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// The reader's row while the board loads: the same height and fill, so the page does not jump when the answer comes.
class _SelfSkeleton extends StatelessWidget {
  const _SelfSkeleton();

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.viewPaddingOf(context).bottom;
    return Container(
      key: const ValueKey('rank_self_skeleton'),
      constraints: BoxConstraints(minHeight: 72 + bottom),
      padding: EdgeInsetsDirectional.only(
        start: AppSpace.lg.w,
        end: AppSpace.lg.w,
        bottom: bottom,
      ),
      decoration: BoxDecoration(
        color: Color.alphaBlend(AppRole.accentSoft, AppRole.surface),
        border: Border(top: BorderSide(color: AppRole.accentEdge)),
        borderRadius: BorderRadius.vertical(
          top: AppRadius.sheet.radiusCircular,
        ),
      ),
      child: Row(
        children: [
          const AppSkeleton.circle(size: 44),
          AppSpace.md.wBox,
          const AppSkeleton(width: 110, height: 14),
          const Spacer(),
          const AppSkeleton(width: 84, height: 14),
        ],
      ),
    );
  }
}

/// The four periods of a board: the kit's segmented bar for a stage (the track, the hairline and the inks are the kit's fixed roles).
class RankPeriods extends StatelessWidget {
  final TabController controller;

  const RankPeriods({super.key, required this.controller});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w),
      child: Align(
        child: AppTabBar(
          kind: AppTabKind.onPicturePill,
          controller: controller,
          labels: [
            RankingStrings.hourly.tr(),
            RankingStrings.daily.tr(),
            RankingStrings.weekly.tr(),
            RankingStrings.monthly.tr(),
          ],
        ),
      ),
    );
  }
}
