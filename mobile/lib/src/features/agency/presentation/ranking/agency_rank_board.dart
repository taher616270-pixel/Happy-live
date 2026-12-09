import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:flutter/material.dart' show TabController;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/presentation/ranking/agency_ranking_cubit.dart';
import 'package:general/src/features/agency/presentation/ranking/old/old_rank_agency_body.dart';
import 'package:general/src/features/agency/presentation/ranking/rank_agency_body.dart';

/// What the rankings screen lends a board (its ink, background, the controller that swipes between boards, the notifier
/// the inner period tabs report to), read out of the values it hands to the `ranking.tab` builder.
class AgencyRankScope {
  AgencyRankScope(Map<String, Object?> values)
      : color = values['color'] as Color,
        imageRank = values['imageRank'] as String,
        index = values['index'] as int,
        legacyIndex = values['legacyIndex'] as int,
        rankController = values['rankController'] as TabController,
        innerTabNotifier = values['innerTabNotifier'] as ValueNotifier<int>,
        isOld = values['isOld'] == true,
        innerTabBar = values['innerTabBar'] as Widget Function(TabController);

  final Color color;
  final String imageRank;
  final int index;
  final int legacyIndex;
  final TabController rankController;
  final ValueNotifier<int> innerTabNotifier;
  final bool isOld;
  final Widget Function(TabController controller) innerTabBar;
}

/// The agencies board of the rankings screen. It owns its data
/// ([AgencyRankingCubit]) and its period tabs; the screen only lends its look
/// and the controller that swipes between boards ([AgencyRankScope]).
class AgencyRankBoard extends StatefulWidget {
  const AgencyRankBoard({super.key, required this.scope});

  final AgencyRankScope scope;

  @override
  State<AgencyRankBoard> createState() => _AgencyRankBoardState();
}

class _AgencyRankBoardState extends State<AgencyRankBoard>
    with SingleTickerProviderStateMixin {
  late final TabController _periods = TabController(length: 4, vsync: this);
  late final AgencyRankingCubit _cubit = di<AgencyRankingCubit>();

  AgencyRankScope get _scope => widget.scope;

  @override
  void initState() {
    super.initState();
    _scope.rankController.addListener(_loadWhenOpened);
    _loadWhenOpened();
  }

  /// The screen used to fetch when the user landed on the board; the board
  /// does the same on its own.
  void _loadWhenOpened() {
    if (_scope.rankController.index == _scope.index) _cubit.loadMissing();
  }

  @override
  void dispose() {
    _scope.rankController.removeListener(_loadWhenOpened);
    _periods.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<AgencyRankingCubit, AgencyRankingState>(
      bloc: _cubit,
      builder: (context, state) {
        final isPhoto = _scope.rankController.index != _scope.index;
        VoidCallback reload(AgencyRankPeriod p) => () => _cubit.fetch(p);
        if (_scope.isOld) {
          return OldRankAgencyBody(
            controller: _periods,
            rankController: _scope.rankController,
            reqStateHour: state.stateOf(AgencyRankPeriod.hour),
            reqStateDay: state.stateOf(AgencyRankPeriod.day),
            reqStateWeak: state.stateOf(AgencyRankPeriod.week),
            reqStateMonth: state.stateOf(AgencyRankPeriod.month),
            usersAgencyRankHour: state.listOf(AgencyRankPeriod.hour),
            usersAgencyRankDay: state.listOf(AgencyRankPeriod.day),
            usersAgencyRankWeek: state.listOf(AgencyRankPeriod.week),
            usersAgencyRankMonth: state.listOf(AgencyRankPeriod.month),
            index: _scope.legacyIndex,
            imageRank: _scope.imageRank,
            color: _scope.color,
            onTapHour: reload(AgencyRankPeriod.hour),
            onTapDay: reload(AgencyRankPeriod.day),
            onTapWeek: reload(AgencyRankPeriod.week),
            onTapMonthly: reload(AgencyRankPeriod.month),
            isPhoto: isPhoto,
            innerTabNotifier: _scope.innerTabNotifier,
            innerTabBar: _scope.innerTabBar,
          );
        }
        return RankAgencyBody(
          controller: _periods,
          rankController: _scope.rankController,
          reqStateHour: state.stateOf(AgencyRankPeriod.hour),
          reqStateDay: state.stateOf(AgencyRankPeriod.day),
          reqStateWeak: state.stateOf(AgencyRankPeriod.week),
          reqStateMonth: state.stateOf(AgencyRankPeriod.month),
          usersAgencyRankHour: state.listOf(AgencyRankPeriod.hour),
          usersAgencyRankDay: state.listOf(AgencyRankPeriod.day),
          usersAgencyRankWeek: state.listOf(AgencyRankPeriod.week),
          usersAgencyRankMonth: state.listOf(AgencyRankPeriod.month),
          index: _scope.legacyIndex,
          imageRank: _scope.imageRank,
          color: _scope.color,
          onTapHour: reload(AgencyRankPeriod.hour),
          onTapDay: reload(AgencyRankPeriod.day),
          onTapWeek: reload(AgencyRankPeriod.week),
          onTapMonthly: reload(AgencyRankPeriod.month),
          isPhoto: isPhoto,
          innerTabNotifier: _scope.innerTabNotifier,
          innerTabBar: _scope.innerTabBar,
        );
      },
    );
  }
}
