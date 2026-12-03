part of '../old_rank_screen.dart';

class OldRankBody extends StatefulWidget {
  final TabController controller;
  final TabController rankController;
  final RankingEntity? usersRankHour;
  final RequestState reqStateHour;
  final RankingEntity? usersRankDay;
  final RequestState reqStateDay;
  final RankingEntity? usersRankWeak;
  final RequestState reqStateWeak;
  final RankingEntity? usersRankMonth;
  final RequestState reqStateMonth;
  final VoidCallback? onTapHour;
  final VoidCallback? onTapDay;
  final VoidCallback? onTapWeek;
  final VoidCallback? onTapMonthly;
  final int index;
  final String imageRank;
  final Color color;
  final bool isPhoto;

  const OldRankBody({
    super.key,
    required this.controller,
    required this.rankController,
    required this.usersRankHour,
    required this.reqStateHour,
    required this.usersRankDay,
    required this.reqStateDay,
    required this.usersRankWeak,
    required this.reqStateWeak,
    required this.usersRankMonth,
    required this.reqStateMonth,
    required this.index,
    required this.imageRank,
    required this.color,
    required this.onTapHour,
    required this.onTapDay,
    required this.onTapWeek,
    required this.onTapMonthly,
    required this.isPhoto,
  });

  @override
  State<OldRankBody> createState() => _OldRankBodyState();
}

class _OldRankBodyState extends State<OldRankBody>
    with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  // اتشال listener كان بيتضاف هنا وما بيتشالش أبدًا في dispose (تسريب +
  // setState كامل على كل تبديل تاب). التحديث المطلوب بيجي أصلًا من
  // ValueListenableBuilder على innerTabNotifier تحت، وقراءات controller.index
  // بتحصل جوّه onNotification وقت الجيست مش وقت البناء.

  @override
  Widget build(BuildContext context) {
    super.build(context);
    return Column(
      children: [
        AppSpace.lg.hBox,
        OldInnerTabBar(
          tabController: widget.controller,
          color: widget.color,
          index: widget.index,
        ),
        AppSpace.sm.hBox,
        Expanded(
          child: NotificationListener<ScrollNotification>(
            onNotification: (ScrollNotification notification) {
              if (notification is OverscrollNotification) {
                if ((notification.dragDetails?.delta.dx ?? 0) < 0 &&
                    widget.rankController.index !=
                        widget.rankController.length - 1 &&
                    widget.controller.index == widget.controller.length - 1) {
                  widget.rankController.animateTo(
                    widget.rankController.index + 1,
                    curve: Curves.decelerate,
                    duration: const Duration(milliseconds: 200),
                  );
                }
                if ((notification.dragDetails?.delta.dx ?? 0) > 0 &&
                    widget.rankController.index != 0 &&
                    widget.controller.index == 0) {
                  widget.rankController.animateTo(
                    widget.rankController.index - 1,
                  );
                }
              }
              return true;
            },
            child: AppTabPages(
              controller: widget.controller,
              children: [
                AppAsyncView(
                  reqState: widget.reqStateHour,
                  title: RankingStrings.noUsersHour.tr(),
                  subTitle: RankingStrings.noUsersHourMsg.tr(),
                  onTap: () {},
                  child: Stack(
                    children: [
                      RefreshIndicatorWidget(
                        onRefresh: () async {
                          widget.onTapHour!();
                        },
                        child: CustomScrollView(
                          physics: const AlwaysScrollableScrollPhysics(),
                          slivers: [
                            SliverToBoxAdapter(
                              child: ValueListenableBuilder<int>(
                                valueListenable:
                                    OldRankScreenState.innerTabNotifier,
                                builder: (context, innerIndex, _) {
                                  return OldTopThreeWidget(
                                    usersEntity:
                                        widget.usersRankHour?.usersEntity ?? [],
                                    imageRank: widget.imageRank,
                                    isCharm: widget.index == 2,
                                    isCp: widget.index == 3,
                                    isWealth: widget.index == 1,
                                    isPhoto: innerIndex != 0,
                                    plate: widget.color,
                                  );
                                },
                              ),
                            ),
                            SliverToBoxAdapter(
                              child: Padding(
                                padding: context.paddingOnly(top: AppSpace.sm),
                                child: OldRankContainerWidget(
                                  usersRank: widget.usersRankHour,
                                  bgColor: widget.color,
                                  isWealth: widget.index == 1,
                                  isCharm: widget.index == 2,
                                  isCp: widget.index == 3,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
                AppAsyncView(
                  reqState: widget.reqStateDay,
                  title: RankingStrings.noUsersToday.tr(),
                  subTitle: RankingStrings.noUsersTodayMsg.tr(),
                  onTap: () {},
                  child: RefreshIndicatorWidget(
                    onRefresh: () async {
                      widget.onTapDay!();
                    },
                    child: CustomScrollView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      slivers: [
                        SliverToBoxAdapter(
                          child: ValueListenableBuilder<int>(
                            valueListenable:
                                OldRankScreenState.innerTabNotifier,
                            builder: (context, innerIndex, _) {
                              return OldTopThreeWidget(
                                usersEntity:
                                    widget.usersRankDay?.usersEntity ?? [],
                                imageRank: widget.imageRank,
                                isCharm: widget.index == 2,
                                isCp: widget.index == 3,
                                isWealth: widget.index == 1,
                                isPhoto: innerIndex != 1,
                                plate: widget.color,
                              );
                            },
                          ),
                        ),
                        SliverToBoxAdapter(
                          child: Padding(
                            padding: context.paddingOnly(top: 0),
                            child: OldRankContainerWidget(
                              usersRank: widget.usersRankDay,
                              bgColor: widget.color,
                              isWealth: widget.index == 1,
                              isCharm: widget.index == 2,
                              isCp: widget.index == 3,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                AppAsyncView(
                  reqState: widget.reqStateWeak,
                  title: RankingStrings.noUsersWeekly.tr(),
                  subTitle: RankingStrings.noUsersWeeklyMsg.tr(),
                  onTap: () {},
                  child: Stack(
                    children: [
                      RefreshIndicatorWidget(
                        onRefresh: () async {
                          widget.onTapWeek!();
                        },
                        child: CustomScrollView(
                          physics: const AlwaysScrollableScrollPhysics(),
                          slivers: [
                            SliverToBoxAdapter(
                              child: ValueListenableBuilder<int>(
                                valueListenable:
                                    OldRankScreenState.innerTabNotifier,
                                builder: (context, innerIndex, _) {
                                  return OldTopThreeWidget(
                                    usersEntity:
                                        widget.usersRankWeak?.usersEntity ?? [],
                                    imageRank: widget.imageRank,
                                    isCharm: widget.index == 2,
                                    isCp: widget.index == 3,
                                    isWealth: widget.index == 1,
                                    isPhoto: innerIndex != 2,
                                    plate: widget.color,
                                  );
                                },
                              ),
                            ),
                            SliverToBoxAdapter(
                              child: Padding(
                                padding: context
                                    .paddingSymmetric(horizontal: 0)
                                    .copyWith(top: 20.h),
                                child: OldRankContainerWidget(
                                  usersRank: widget.usersRankWeak,
                                  bgColor: widget.color,
                                  isWealth: widget.index == 1,
                                  isCharm: widget.index == 2,
                                  isCp: widget.index == 3,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
                AppAsyncView(
                  reqState: widget.reqStateMonth,
                  title: RankingStrings.noUsersMonthly.tr(),
                  subTitle: RankingStrings.noUsersMonthlyMsg.tr(),
                  onTap: () {},
                  child: Stack(
                    children: [
                      RefreshIndicatorWidget(
                        onRefresh: () async {
                          widget.onTapMonthly!();
                        },
                        child: CustomScrollView(
                          physics: const AlwaysScrollableScrollPhysics(),
                          slivers: [
                            SliverToBoxAdapter(
                              child: ValueListenableBuilder<int>(
                                valueListenable:
                                    OldRankScreenState.innerTabNotifier,
                                builder: (context, innerIndex, _) {
                                  return OldTopThreeWidget(
                                    usersEntity:
                                        widget.usersRankMonth?.usersEntity ??
                                        [],
                                    imageRank: widget.imageRank,
                                    isCharm: widget.index == 2,
                                    isCp: widget.index == 3,
                                    isWealth: widget.index == 1,
                                    isPhoto: innerIndex != 3,
                                    plate: widget.color,
                                  );
                                },
                              ),
                            ),
                            SliverToBoxAdapter(
                              child: Padding(
                                padding: context.paddingOnly(top: AppSpace.sm),
                                child: OldRankContainerWidget(
                                  usersRank: widget.usersRankMonth,
                                  bgColor: widget.color,
                                  isWealth: widget.index == 1,
                                  isCharm: widget.index == 2,
                                  isCp: widget.index == 3,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
        _selfRow(),
      ],
    );
  }

  /// The reader's own standing, held at the foot of the board.
  ///
  /// naqi draws the same row as the new theme from the same `user` card —
  /// the two themes are two skins of one board, and "how far am I from the
  /// person above me" is not a thing one skin gets and the other does not.
  Widget _selfRow() {
    return ValueListenableBuilder<int>(
      valueListenable: OldRankScreenState.innerTabNotifier,
      builder:
          (context, innerIndex, _) => OldRankSelfRow(
            self: _selfFor(innerIndex),
            index: widget.index,
            boardColor: widget.color,
          ),
    );
  }

  UserTopEntity? _selfFor(int period) {
    switch (period) {
      case 0:
        return widget.usersRankHour?.userEntity;
      case 1:
        return widget.usersRankDay?.userEntity;
      case 2:
        return widget.usersRankWeak?.userEntity;
      default:
        return widget.usersRankMonth?.userEntity;
    }
  }
}
