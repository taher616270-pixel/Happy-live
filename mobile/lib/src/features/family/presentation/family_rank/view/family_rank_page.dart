import 'package:general/src/features/family/domain/entities/family_rank_period.dart';
import 'package:general/src/features/family/family_standing.dart';
import 'package:general/src/features/family/family_user_fields.dart';
import 'package:general/src/features/family/family_assets.dart';
import 'package:general/src/features/family/family_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/family/family.dart';
import 'package:general/src/features/family/presentation/family_rank/view/components/top_user_item.dart';
import 'package:general/src/features/family/presentation/family_rank/view/widgets/family_card.dart';
import '../bloc/get_all_family/get_all_family_bloc.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/family/family_routes.dart';

part 'components/family_rank_body.dart';
part 'components/family_rank_tab_bar_view.dart';
part 'components/family_tab_bar.dart';
part 'components/top_three_body.dart';
part 'components/view_body.dart';
part 'widgets/family_rank_row_item.dart';
part 'components/familes_tab_bar_view.dart';
part 'components/rank_tab_bar.dart';

class FamilyRankPage extends StatefulWidget {
  const FamilyRankPage({super.key});

  @override
  State<FamilyRankPage> createState() => FamilyRankPageState();
}

class FamilyRankPageState extends State<FamilyRankPage>
    with TickerProviderStateMixin {
  final GetFamilyRankingBloc _getFamilyRankingBloc = di<GetFamilyRankingBloc>();
  late TabController controller;
  late TabController mainController;

  @override
  void initState() {
    controller = TabController(length: 3, vsync: this);
    mainController = TabController(length: 2, vsync: this);
    di<GetAllFamilyBloc>().add(const GetFamilyEvent());
    if (!_getFamilyRankingBloc.state.dailyRequestState.isLoaded &&
        controller.index == 0) {
      _getFamilyRankingBloc.add(const GetDailyFamilyRankingEvent());
    }
    controller.addListener(_addListener);
    super.initState();
  }

  @override
  void dispose() {
    controller.dispose();
    super.dispose();
  }

  void _addListener() {
    di<GetFamilyRankingBloc>()
        .add(TopUsersViewEvent(tabBarIndex: controller.index));
    if (!_getFamilyRankingBloc.state.dailyRequestState.isLoaded &&
        controller.index == 0) {
      _getFamilyRankingBloc.add(const GetDailyFamilyRankingEvent());
    }
    if (!_getFamilyRankingBloc.state.weeklyRequestState.isLoaded &&
        controller.index == 1) {
      _getFamilyRankingBloc.add(const GetWeeklyFamilyRankingEvent());
    }
    if (!_getFamilyRankingBloc.state.monthlyRequestState.isLoaded &&
        controller.index == 2) {
      _getFamilyRankingBloc.add(const GetMonthlyFamilyRankingEvent());
    }
  }

  @override
  Widget build(BuildContext context) {
    final normalPage = AppScaffold(
      appBar: AppBarWidget(
      title: FamilyStrings.family.tr(),
      titleStyle: AppText.heading(context),
      iconLasted: Padding(
        padding: context.paddingOnly(end: AppSpace.sm),
        child: BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
            bloc: di<FetchUserDataBloc>(),
            buildWhen: (prev, curr) => false,
            builder: (context, state) {
              return AppButton.plain(
                onTap: () {
                  if (MyDataModel.getInstance().hasFamily) {
                    Navigator.pushNamed(
                        context, FamilyRoutes.familyScreen,
                        arguments: MyDataModel.getInstance()
                            .familyId
                            .toString());
                  } else {
                    Navigator.pushNamed(
                      context,
                      FamilyRoutes.createFamilyIntro,
                    );
                  }
                },
                content: MyDataModel.getInstance().hasFamily
                    ? FamilyStrings.myFamily.tr()
                    : FamilyStrings.createFamily.tr(),
                fontColor: AppRole.textPrimary,
              );
            }),
      ),
      iconColor: AppRole.textPrimary,
      backgroundColor: ColorManager.transparent,
    ),
      body: SafeArea(
        top: false,
        child: Column(
          children: [
              RankTabBar(controller: mainController),
              Expanded(
                child: AppTabPages(
                  controller: mainController,
                  children: [
                    Column(children: [
                      AppSpace.lg.hBox,
                      _FamilyTabBar(controller: controller),
                      AppSpace.sm.hBox,
                      Expanded(
                        child: BlocBuilder<GetFamilyRankingBloc,
                            GetFamilyRankingState>(
                          bloc: _getFamilyRankingBloc,
                          buildWhen: (prev, curr) =>
                              prev.dailyOtherFamilies !=
                                  curr.dailyOtherFamilies ||
                              prev.dailyRequestState !=
                                  curr.dailyRequestState ||
                              prev.weeklyOtherFamilies !=
                                  curr.weeklyOtherFamilies ||
                              prev.weeklyRequestState !=
                                  curr.weeklyRequestState ||
                              prev.monthlyOtherFamilies !=
                                  curr.monthlyOtherFamilies ||
                              prev.monthlyRequestState !=
                                  curr.monthlyRequestState,
                          builder: (context, state) {
                            return AppTabPages(
                              controller: controller,
                              physics: const ClampingScrollPhysics(),
                              children: [
                                _FamilyRankTabBarView(
                                  otherFamilyRankList:
                                      state.dailyOtherFamilies ?? [],
                                  requestState: state.dailyRequestState,
                                  rankingType: FamilyRankPeriod.daily,
                                ),
                                _FamilyRankTabBarView(
                                  otherFamilyRankList:
                                      state.weeklyOtherFamilies ?? [],
                                  requestState: state.weeklyRequestState,
                                  rankingType: FamilyRankPeriod.weekly,
                                ),
                                _FamilyRankTabBarView(
                                  otherFamilyRankList:
                                      state.monthlyOtherFamilies ?? [],
                                  requestState: state.monthlyRequestState,
                                  rankingType: FamilyRankPeriod.monthly,
                                ),
                              ],
                            );
                          },
                        ),
                      ),
                    ]),
                    const FamilesTabBarView(),
                  ],
                ),
              ),
          ],
        ),
      ),
    );

    return normalPage;
  }
}
