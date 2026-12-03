import 'package:general/src/features/ranking/presentation/widgets/rank_games_mark.dart';
import 'package:general/src/features/ranking/domain/rank_standing.dart';
import 'package:general/src/features/ranking/presentation/widgets/rank_standing_widget.dart';
import 'package:general/src/features/ranking/ranking_strings.dart';
import 'package:general/src/features/ranking/ranking_assets.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/api.dart';
import 'package:general/src/features/ranking/presentation/rank_boards.dart';
import 'package:general/src/features/ranking/presentation/old_ranking/widgets/old_rank_self_row.dart';
import 'package:general/src/features/ranking/presentation/components/rank_header_scrim.dart';
import 'package:general/src/features/ranking/presentation/old_ranking/widgets/old_podium_art.dart';
import 'package:general/src/features/ranking/presentation/widgets/rank_tab_bar.dart';
import 'package:general/src/features/ranking/domain/entities/ranking_entity.dart';
import 'package:general/src/features/ranking/domain/entities/user_top_entity.dart';
import 'package:general/src/features/ranking/ranking_colors.dart';
import 'package:general/src/features/ranking/presentation/widgets/rank_vip_badge.dart';

part 'components/old_inner_tab_bar.dart';
part 'components/old_rank_body.dart';
part 'components/old_rank_container_widget.dart';
part 'widgets/old_item_rank_top_three.dart';
part 'widgets/old_top_three_widget.dart';
part 'widgets/old_user_info_rank_widget.dart';

/// The renderer that plays a local `.svga` clip, as the animated-media feature registers it with the base's [AnimatedAsset].
const String _kSvgaPlayer = 'svga.player';

class OldRankScreen extends StatefulWidget {
  final int? initialIndex;

  const OldRankScreen({this.initialIndex, super.key});

  @override
  State<OldRankScreen> createState() => OldRankScreenState();
}

class OldRankScreenState extends State<OldRankScreen>
    with TickerProviderStateMixin {
  late final TabController _rankController;
  late final TabController _charmController;
  late final TabController _wealthController;
  late final TabController _gameController;
  late final TabController _luckyController;
  static late ValueNotifier<int> innerTabNotifier;

  int? _lastTabIndex;
  DateTime? _lastTabChange;
  static const Duration _tabDebounceDuration = Duration(milliseconds: 350);
  final List<VoidCallback> _controllerListeners = [];
  late final List<RankBoard> _boards;

  int get _currentLegacyIndex => _boards[_rankController.index].legacyIndex;

  int _positionOf(int legacyIndex) =>
      _boards.indexWhere((b) => b.legacyIndex == legacyIndex);

  TabController? _innerFor(int legacyIndex) {
    switch (legacyIndex) {
      case 1:
        return _wealthController;
      case 2:
        return _charmController;
      case 3:
        return _gameController;
      case 5:
        return _luckyController;
    }
    return null;
  }

  Color _oldBgColor(int index) =>
      index >= 0 && index < RankingColors.oldBackgrounds.length
          ? RankingColors.oldBackgrounds[index]
          : RankingColors.oldBackgroundDefault;

  @override
  void initState() {
    super.initState();
    innerTabNotifier = ValueNotifier<int>(0);
    _boards = resolveRankBoards(withShared: false);
    final startAt = _boards.indexWhere(
      (b) => b.legacyIndex == (widget.initialIndex ?? 0),
    );
    _rankController = TabController(
      length: _boards.length,
      vsync: this,
      initialIndex: startAt < 0 ? 0 : startAt,
    );
    _wealthController = TabController(length: 4, vsync: this);
    _charmController = TabController(length: 4, vsync: this);
    _gameController = TabController(length: 4, vsync: this);
    _luckyController = TabController(length: 4, vsync: this);

    _handleImagesSelection();
    _fetchIfNeeded(_currentLegacyIndex);

    _rankController.addListener(() {
      if (!_rankController.indexIsChanging) {
        final now = DateTime.now();
        if (_lastTabIndex == _rankController.index &&
            _lastTabChange != null &&
            now.difference(_lastTabChange!) < _tabDebounceDuration) {
          return;
        }
        _lastTabIndex = _rankController.index;
        _lastTabChange = now;
        _handleImagesSelection();
        _fetchIfNeeded(_currentLegacyIndex);
        final inner = _innerFor(_currentLegacyIndex);
        if (inner != null) innerTabNotifier.value = inner.index;
      }
    });

    attach(_wealthController);
    attach(_charmController);
    attach(_gameController);
    attach(_luckyController);
  }

  void attach(TabController controller) {
    void listener() {
      if (!controller.indexIsChanging) {
        innerTabNotifier.value = controller.index;
      }
    }

    controller.addListener(listener);
    _controllerListeners.add(listener);
  }

  @override
  void dispose() {
    final controllers = [
      _rankController,
      _wealthController,
      _charmController,
      _gameController,
      _luckyController,
    ];

    // _controllerListeners only tracks inner controllers added via attach()
    final innerControllers = controllers.sublist(1);
    for (int i = 0; i < innerControllers.length; i++) {
      innerControllers[i].removeListener(_controllerListeners[i]);
    }

    for (final c in controllers) {
      c.dispose();
    }

    innerTabNotifier.dispose();
    super.dispose();
  }

  void _handleImagesSelection() {
    di<RankingBloc>().add(
      HandleInfoCurrentRankEvent(currentIndex: _currentLegacyIndex),
    );
  }

  void _fetchIfNeeded(int index) {
    final bloc = di<RankingBloc>();
    switch (index) {
      case 1:
        if (bloc.state.cDState != RequestState.loaded &&
            bloc.state.cDState != RequestState.loading) {
          bloc.add(const FetchCoinsDayEvent());
        }
        if (bloc.state.cWState != RequestState.loaded &&
            bloc.state.cWState != RequestState.loading) {
          bloc.add(const FetchCoinsWeeklyEvent());
        }
        if (bloc.state.cMState != RequestState.loaded &&
            bloc.state.cMState != RequestState.loading) {
          bloc.add(const FetchCoinsMonthlyEvent());
        }
        if (bloc.state.chState != RequestState.loaded &&
            bloc.state.chState != RequestState.loading) {
          bloc.add(const FetchCoinsHourEvent());
        }
        break;
      case 2:
        if (bloc.state.dDState != RequestState.loaded &&
            bloc.state.dDState != RequestState.loading) {
          bloc.add(const FetchDiamondsDayEvent());
        }
        if (bloc.state.dWState != RequestState.loaded &&
            bloc.state.dWState != RequestState.loading) {
          bloc.add(const FetchDiamondsWeeklyEvent());
        }
        if (bloc.state.dMState != RequestState.loaded &&
            bloc.state.dMState != RequestState.loading) {
          bloc.add(const FetchDiamondsMonthlyEvent());
        }
        if (bloc.state.dhState != RequestState.loaded &&
            bloc.state.dhState != RequestState.loading) {
          bloc.add(const FetchDiamondsHourEvent());
        }
        break;
      case 3:
        if (bloc.state.gDState != RequestState.loaded &&
            bloc.state.gDState != RequestState.loading) {
          bloc.add(const FetchGamersDayEvent());
        }
        if (bloc.state.gWState != RequestState.loaded &&
            bloc.state.gWState != RequestState.loading) {
          bloc.add(const FetchGamersWeeklyEvent());
        }
        if (bloc.state.gMState != RequestState.loaded &&
            bloc.state.gMState != RequestState.loading) {
          bloc.add(const FetchGamersMonthlyEvent());
        }
        if (bloc.state.ghState != RequestState.loaded &&
            bloc.state.ghState != RequestState.loading) {
          bloc.add(const FetchGamersHourEvent());
        }
        break;
      case 5:
        if (bloc.state.lDState != RequestState.loaded &&
            bloc.state.lDState != RequestState.loading) {
          bloc.add(const FetchLuckyDayEvent());
        }
        if (bloc.state.lWState != RequestState.loaded &&
            bloc.state.lWState != RequestState.loading) {
          bloc.add(const FetchLuckyWeeklyEvent());
        }
        if (bloc.state.lMState != RequestState.loaded &&
            bloc.state.lMState != RequestState.loading) {
          bloc.add(const FetchLuckyMonthlyEvent());
        }
        if (bloc.state.lhState != RequestState.loaded &&
            bloc.state.lhState != RequestState.loading) {
          bloc.add(const FetchLuckyHourEvent());
        }
        break;
    }
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<RankingBloc, RankingStates>(
      bloc: di<RankingBloc>(),
      builder: (context, state) {
        // Use old background colors
        final bgColor = _oldBgColor(state.index);

        // The tint over the art is the board's own colour; so is the plate each podium name is written on.
        final overlayColor = bgColor.withValues(
          alpha:
              state.index >= 0 &&
                      state.index < RankingColors.oldBackgrounds.length
                  ? 0.4
                  : 0.1,
        );

        final bodies = <String, Widget>{
          'wealth': OldRankBody(
            rankController: _rankController,
            controller: _wealthController,
            reqStateHour: state.chState,
            reqStateDay: state.cDState,
            reqStateWeak: state.cWState,
            reqStateMonth: state.cMState,
            usersRankHour: state.usersRankCh,
            usersRankDay: state.usersRankCD,
            usersRankWeak: state.usersRankCW,
            usersRankMonth: state.usersRankCM,
            index: 1,
            imageRank: state.imageRank,
            color: bgColor,
            onTapHour: () => di<RankingBloc>().add(const FetchCoinsHourEvent()),
            onTapDay: () => di<RankingBloc>().add(const FetchCoinsDayEvent()),
            onTapWeek:
                () => di<RankingBloc>().add(const FetchCoinsWeeklyEvent()),
            onTapMonthly:
                () => di<RankingBloc>().add(const FetchCoinsMonthlyEvent()),
            isPhoto: _rankController.index != _positionOf(1),
          ),
          'charm': OldRankBody(
            rankController: _rankController,
            controller: _charmController,
            reqStateHour: state.dhState,
            reqStateDay: state.dDState,
            reqStateWeak: state.dWState,
            reqStateMonth: state.dMState,
            usersRankHour: state.usersRankDh,
            usersRankDay: state.usersRankDD,
            usersRankWeak: state.usersRankDW,
            usersRankMonth: state.usersRankDM,
            index: 2,
            imageRank: state.imageRank,
            color: bgColor,
            onTapHour:
                () => di<RankingBloc>().add(const FetchDiamondsHourEvent()),
            onTapDay:
                () => di<RankingBloc>().add(const FetchDiamondsDayEvent()),
            onTapWeek:
                () => di<RankingBloc>().add(const FetchDiamondsWeeklyEvent()),
            onTapMonthly:
                () => di<RankingBloc>().add(const FetchDiamondsMonthlyEvent()),
            isPhoto: _rankController.index != _positionOf(2),
          ),
          'games': OldRankBody(
            rankController: _rankController,
            controller: _gameController,
            reqStateHour: state.ghState,
            reqStateDay: state.gDState,
            reqStateWeak: state.gWState,
            reqStateMonth: state.gMState,
            usersRankHour: state.usersRankGh,
            usersRankDay: state.usersRankGD,
            usersRankWeak: state.usersRankGW,
            usersRankMonth: state.usersRankGM,
            index: 3,
            imageRank: state.imageRank,
            color: bgColor,
            onTapHour:
                () => di<RankingBloc>().add(const FetchGamersHourEvent()),
            onTapDay: () => di<RankingBloc>().add(const FetchGamersDayEvent()),
            onTapWeek:
                () => di<RankingBloc>().add(const FetchGamersWeeklyEvent()),
            onTapMonthly:
                () => di<RankingBloc>().add(const FetchGamersMonthlyEvent()),
            isPhoto: _rankController.index != _positionOf(3),
          ),
          'lucky': OldRankBody(
            rankController: _rankController,
            controller: _luckyController,
            reqStateHour: state.lhState,
            reqStateDay: state.lDState,
            reqStateWeak: state.lWState,
            reqStateMonth: state.lMState,
            usersRankHour: state.usersRankLh,
            usersRankDay: state.usersRankLD,
            usersRankWeak: state.usersRankLW,
            usersRankMonth: state.usersRankLM,
            index: 5,
            imageRank: state.imageRank,
            color: bgColor,
            onTapHour: () => di<RankingBloc>().add(const FetchLuckyHourEvent()),
            onTapDay: () => di<RankingBloc>().add(const FetchLuckyDayEvent()),
            onTapWeek:
                () => di<RankingBloc>().add(const FetchLuckyWeeklyEvent()),
            onTapMonthly:
                () => di<RankingBloc>().add(const FetchLuckyMonthlyEvent()),
            isPhoto: _rankController.index != _positionOf(5),
          ),
        };

        return AppScaffold(
          showAppBar: false,
          backgroundColor: ColorManager.transparent,
          body: Container(
            height: ScreenUtil().screenHeight,
            width: ScreenUtil().screenWidth,
            decoration: BoxDecoration(color: bgColor),
            child: Stack(
              children: [
                Image.asset(
                  RankingAssets.rankBackground,
                  fit: BoxFit.fill,
                  height: ScreenUtil().screenHeight,
                  width: ScreenUtil().screenWidth,
                  filterQuality: FilterQuality.low,
                ),
                Container(
                  height: ScreenUtil().screenHeight,
                  width: ScreenUtil().screenWidth,
                  color: overlayColor,
                ),
                const Align(
                  alignment: Alignment.topCenter,
                  child: RankHeaderScrim(),
                ),
                Stack(
                  children: [
                    Column(
                      children: [
                        SizedBox(
                          height:
                              MediaQuery.paddingOf(context).top +
                              kToolbarHeight,
                        ),
                        TopTabBar(
                          controller: _rankController,
                          titleKeys: [for (final b in _boards) b.titleKey],
                        ),
                        Expanded(
                          child: AppTabPages(
                            controller: _rankController,
                            children: [
                              for (var i = 0; i < _boards.length; i++)
                                _boards[i].build(context, {
                                      'color': bgColor,
                                      'imageRank': state.imageRank,
                                      'index': i,
                                      'legacyIndex': _boards[i].legacyIndex,
                                      'rankController': _rankController,
                                      'innerTabNotifier':
                                          OldRankScreenState.innerTabNotifier,
                                      'isOld': true,
                                      'innerTabBar':
                                          (TabController controller) =>
                                              OldInnerTabBar(
                                                tabController: controller,
                                                color: bgColor,
                                                index: _boards[i].legacyIndex,
                                              ),
                                    }) ??
                                    bodies[_boards[i].id]!,
                            ],
                          ),
                        ),
                      ],
                    ),
                    // Transparent ON PURPOSE, not an AppTopBar: this look is drawn full-bleed over the ranking's own designed background (rankBackground under the
                    // board's tint), which has to reach the top edge, and the title and arrow are written in the fixed light ink of that art (RankingColors.headerInk)
                    // over its scrim (RankHeaderScrim). A theme's header gradient would cut the picture. Locked by ranking_top_bar_over_art_test.dart.
                    Positioned(
                      top: 0,
                      left: 0,
                      right: 0,
                      child: AppBarWidget(
                        title: RankingStrings.ranking.tr(),
                        backgroundColor: ColorManager.transparent,
                        titleStyle: context.titleLarge.bold.colorExt(
                          RankingColors.headerInk,
                        ),
                        iconColor: RankingColors.headerInk,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}
