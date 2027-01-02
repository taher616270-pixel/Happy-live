part of '../family_rank_page.dart';

class _FamilyRankTabBarView extends StatefulWidget {
  final RequestState requestState;
  final List<FamilyRankEntity>? otherFamilyRankList;
  final FamilyRankPeriod rankingType;
  const _FamilyRankTabBarView({
    required this.otherFamilyRankList,
    required this.requestState,
    required this.rankingType,
  });

  @override
  State<_FamilyRankTabBarView> createState() => _FamilyRankTabBarViewState();
}

class _FamilyRankTabBarViewState extends State<_FamilyRankTabBarView>
    with TickerProviderStateMixin {
  @override
  void initState() {
    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    return AppAsyncView(
        reqState: widget.requestState,
        title: titleError(widget.rankingType),
        subTitle: FamilyStrings.pleaseRefresh.tr(),
        titleStyle: context.bodyLarge.w600.colorExt(ColorManager.textPrimary),
        onTap: () {
          widget.rankingType == FamilyRankPeriod.daily
              ? di<GetFamilyRankingBloc>()
                  .add(const GetDailyFamilyRankingEvent(isFirstLoading: false))
              : widget.rankingType == FamilyRankPeriod.weekly
                  ? di<GetFamilyRankingBloc>().add(
                      const GetWeeklyFamilyRankingEvent(isFirstLoading: false))
                  : di<GetFamilyRankingBloc>().add(
                      const GetMonthlyFamilyRankingEvent(
                          isFirstLoading: false));
        },
        child: _ViewBody(
          otherFamilyRankList: widget.otherFamilyRankList,
          rankingType: widget.rankingType,
        ));
  }

  String titleError(FamilyRankPeriod type) {
    return widget.rankingType == FamilyRankPeriod.daily
        ? FamilyStrings.noFamiliesToday.tr()
        : widget.rankingType == FamilyRankPeriod.weekly
            ? FamilyStrings.noFamiliesWeekly.tr()
            : FamilyStrings.noFamiliesMonthly.tr();
  }
}
