import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/api.dart';
import 'package:general/src/features/ranking/domain/entities/ranking_entity.dart';
import 'package:general/src/features/ranking/presentation/rank_boards.dart';
import 'package:general/src/features/ranking/ranking_assets.dart';
import 'package:general/src/features/ranking/ranking_colors.dart';
import 'package:general/src/features/ranking/ranking_strings.dart';

import 'naddy/naddy_board_view.dart';
import 'naddy/naddy_chrome.dart';
import 'components/rank_board_view.dart';
import 'components/rank_header_scrim.dart';
import 'widgets/rank_prizes_button.dart';
import 'widgets/rank_stage_background.dart';
import 'widgets/rank_tab_bar.dart';

class RankScreen extends StatefulWidget {
  final int? initialIndex;

  /// The Naddy Star page: the same boards and data, drawn the reference app's way (the hour is not one of its periods).
  final bool naddy;

  const RankScreen({this.initialIndex, this.naddy = false, super.key});

  @override
  State<RankScreen> createState() => RankScreenState();
}

class RankScreenState extends State<RankScreen> with TickerProviderStateMixin {
  late final TabController _rankController;
  late final TabController _charmController;
  late final TabController _wealthController;
  late final TabController _gameController;
  late final TabController _luckyController;
  static late ValueNotifier<int> innerTabNotifier;

  // Debounce for tab changes
  int? _lastTabIndex;
  DateTime? _lastTabChange;
  static const Duration _tabDebounceDuration = Duration(milliseconds: 350);
  final List<VoidCallback> _controllerListeners = [];
  late final List<RankBoard> _boards;
  final RankPrizesStore _prizes = RankPrizesStore();

  /// The look without the hour shows day, week and month: its tab 0 is the day (the server's period 1).
  int get _hourOffset => widget.naddy ? 1 : 0;

  int get _currentLegacyIndex => _boards[_rankController.index].legacyIndex;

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

  @override
  void initState() {
    super.initState();
    innerTabNotifier = ValueNotifier<int>(0);
    _boards = resolveRankBoards();
    final startAt = _boards.indexWhere(
      (b) => b.legacyIndex == (widget.initialIndex ?? 0),
    );
    _rankController = TabController(
      length: _boards.length,
      vsync: this,
      initialIndex: startAt < 0 ? 0 : startAt,
    );
    final periods = widget.naddy ? 3 : 4;
    _wealthController = TabController(length: periods, vsync: this);
    _charmController = TabController(length: periods, vsync: this);
    _gameController = TabController(length: periods, vsync: this);
    _luckyController = TabController(length: periods, vsync: this);

    _fetchIfNeeded(_currentLegacyIndex);

    // Debounced tab change listener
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
        _fetchIfNeeded(_currentLegacyIndex);
        final inner = _innerFor(_currentLegacyIndex);
        if (inner != null) innerTabNotifier.value = inner.index + _hourOffset;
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
        innerTabNotifier.value = controller.index + _hourOffset;
      }
    }

    controller.addListener(listener);
    _controllerListeners.add(listener);
  }

  @override
  void dispose() {
    // _controllerListeners only tracks inner tab controllers (added via attach())
    final innerControllers = [
      _wealthController,
      _charmController,
      _gameController,
      _luckyController,
    ];

    for (int i = 0; i < innerControllers.length; i++) {
      innerControllers[i].removeListener(_controllerListeners[i]);
    }

    _rankController.dispose();
    for (final c in innerControllers) {
      c.dispose();
    }

    innerTabNotifier.dispose();
    _prizes.dispose();
    super.dispose();
  }

  void _fetchIfNeeded(int index) {
    final bloc = di<RankingBloc>();
    // Only fetch if not already loading or loaded recently (simple cache)
    switch (index) {
      case 1: // Coins (Wealth)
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
      case 2: // Diamonds (Charm)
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
      case 3: // Gamers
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
      case 5: // Lucky Gift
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

  /// The four periods of one of this feature's own boards (wealth 1, charm 2, games 3, lucky 5), in screen order.
  List<RankPeriod> _periodsOf(RankingStates s, int legacy) {
    final bloc = di<RankingBloc>();
    RankPeriod p(
      RequestState st,
      RankingEntity? d,
      String title,
      RankingEvents ev,
    ) => RankPeriod(
      state: st,
      data: d,
      emptyTitle: title.tr(),
      refresh: () => bloc.add(ev),
    );
    switch (legacy) {
      case 1:
        return [
          p(
            s.chState,
            s.usersRankCh,
            RankingStrings.noUsersHour,
            const FetchCoinsHourEvent(),
          ),
          p(
            s.cDState,
            s.usersRankCD,
            RankingStrings.noUsersToday,
            const FetchCoinsDayEvent(),
          ),
          p(
            s.cWState,
            s.usersRankCW,
            RankingStrings.noUsersWeekly,
            const FetchCoinsWeeklyEvent(),
          ),
          p(
            s.cMState,
            s.usersRankCM,
            RankingStrings.noUsersMonthly,
            const FetchCoinsMonthlyEvent(),
          ),
        ];
      case 2:
        return [
          p(
            s.dhState,
            s.usersRankDh,
            RankingStrings.noUsersHour,
            const FetchDiamondsHourEvent(),
          ),
          p(
            s.dDState,
            s.usersRankDD,
            RankingStrings.noUsersToday,
            const FetchDiamondsDayEvent(),
          ),
          p(
            s.dWState,
            s.usersRankDW,
            RankingStrings.noUsersWeekly,
            const FetchDiamondsWeeklyEvent(),
          ),
          p(
            s.dMState,
            s.usersRankDM,
            RankingStrings.noUsersMonthly,
            const FetchDiamondsMonthlyEvent(),
          ),
        ];
      case 3:
        return [
          p(
            s.ghState,
            s.usersRankGh,
            RankingStrings.noUsersHour,
            const FetchGamersHourEvent(),
          ),
          p(
            s.gDState,
            s.usersRankGD,
            RankingStrings.noUsersToday,
            const FetchGamersDayEvent(),
          ),
          p(
            s.gWState,
            s.usersRankGW,
            RankingStrings.noUsersWeekly,
            const FetchGamersWeeklyEvent(),
          ),
          p(
            s.gMState,
            s.usersRankGM,
            RankingStrings.noUsersMonthly,
            const FetchGamersMonthlyEvent(),
          ),
        ];
      default:
        return [
          p(
            s.lhState,
            s.usersRankLh,
            RankingStrings.noUsersHour,
            const FetchLuckyHourEvent(),
          ),
          p(
            s.lDState,
            s.usersRankLD,
            RankingStrings.noUsersToday,
            const FetchLuckyDayEvent(),
          ),
          p(
            s.lWState,
            s.usersRankLW,
            RankingStrings.noUsersWeekly,
            const FetchLuckyWeeklyEvent(),
          ),
          p(
            s.lMState,
            s.usersRankLM,
            RankingStrings.noUsersMonthly,
            const FetchLuckyMonthlyEvent(),
          ),
        ];
    }
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<RankingBloc, RankingStates>(
      bloc: di<RankingBloc>(),
      builder: (context, state) {
        if (widget.naddy) return _naddyPage(context, state);
        return AppScaffold(
          showAppBar: false,
          backgroundColor: ColorManager.transparent,
          body: Stack(
            children: [
              Positioned.fill(child: ColoredBox(color: RankingColors.underArt)),
              Positioned.fill(
                child: RankStageBackground(
                  controller: _rankController,
                  legacyIndexes: [for (final b in _boards) b.legacyIndex],
                ),
              ),
              const Align(
                alignment: Alignment.topCenter,
                child: RankHeaderScrim(),
              ),
              Column(
                children: [
                  SizedBox(
                    height: MediaQuery.paddingOf(context).top + kToolbarHeight,
                  ),
                  TopTabBar(
                    controller: _rankController,
                    titleKeys: [for (final b in _boards) b.titleKey],
                  ),
                  Expanded(
                    child: AppTabPages(
                      controller: _rankController,
                      children: [
                        for (final b in _boards)
                          b.build(context, {
                                'color': AppRole.surface,
                                'imageRank': RankingAssets.rankBoardImage,
                                'index': _boards.indexOf(b),
                                'legacyIndex': b.legacyIndex,
                                'rankController': _rankController,
                                'innerTabNotifier':
                                    RankScreenState.innerTabNotifier,
                                'isOld': false,
                                'innerTabBar':
                                    (TabController controller) =>
                                        RankPeriods(controller: controller),
                              }) ??
                              RankBoardView(
                                controller: _innerFor(b.legacyIndex)!,
                                rankController: _rankController,
                                legacyIndex: b.legacyIndex,
                                periods: _periodsOf(state, b.legacyIndex),
                              ),
                      ],
                    ),
                  ),
                ],
              ),
              // This bar is transparent ON PURPOSE and is not an AppTopBar: the page is drawn full-bleed over the ranking's own designed background (the stage,
              // or the picture the admin uploaded for the open board, RankStageBackground), which has to reach the top edge of the screen, and the title, the
              // arrow and the cup are written in the fixed light ink of that art (RankingColors.headerInk) over its scrim (RankHeaderScrim). A theme's header
              // gradient here would cut the picture and the theme's ink would not read on it. Locked by ranking_top_bar_over_art_test.dart.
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
                  actions: [
                    RankPrizesButton(
                      controller: _rankController,
                      legacyIndexes: [for (final b in _boards) b.legacyIndex],
                      innerTab: (legacy) => _innerFor(legacy)?.index ?? 0,
                      store: _prizes,
                    ),
                  ],
                ),
              ),
            ],
          ),
        );
      },
    );
  }

  /// The Naddy Star page: the picture of the board behind (the panel's upload, else the look's own), the boards in one light row with the gift, and each board under its capsule.
  Widget _naddyPage(BuildContext context, RankingStates state) {
    final legacy = [for (final b in _boards) b.legacyIndex];
    return AppScaffold(
      showAppBar: false,
      backgroundColor: ColorManager.transparent,
      body: Stack(
        children: [
          Positioned.fill(child: ColoredBox(color: RankingColors.underArt)),
          Positioned.fill(child: RankStageBackground(controller: _rankController, legacyIndexes: legacy, asset: RankingAssets.naddyStage)),
          Column(
            children: [
              NaddyTopBar(
                controller: _rankController,
                titleKeys: [for (final b in _boards) b.titleKey],
                prizes: RankPrizesButton(
                  controller: _rankController,
                  legacyIndexes: legacy,
                  innerTab: (l) => (_innerFor(l)?.index ?? 0) + _hourOffset,
                  store: _prizes,
                  tint: false,
                  fallback: (_) => Image.asset(RankingAssets.naddyGift, width: 34, height: 34),
                ),
              ),
              Expanded(
                child: AppTabPages(
                  controller: _rankController,
                  children: [
                    for (final b in _boards)
                      b.build(context, {
                            'color': AppRole.surface,
                            'imageRank': RankingAssets.rankBoardImage,
                            'index': _boards.indexOf(b),
                            'legacyIndex': b.legacyIndex,
                            'rankController': _rankController,
                            'innerTabNotifier': RankScreenState.innerTabNotifier,
                            'isOld': false,
                            'innerTabBar': (TabController controller) => NaddyPeriodCapsule(controller: controller),
                          }) ??
                          NaddyBoardView(
                            controller: _innerFor(b.legacyIndex)!,
                            rankController: _rankController,
                            legacyIndex: b.legacyIndex,
                            periods: _periodsOf(state, b.legacyIndex).sublist(1),
                          ),
                  ],
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
