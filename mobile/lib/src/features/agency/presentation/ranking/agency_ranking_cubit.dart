import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/agency_ranking_entity.dart';
import 'package:general/src/features/agency/domain/use_case/fetch_agency_ranking_uc.dart';
import 'package:general/src/components/ranking_kit/top_parameter.dart';

/// The four periods of the agencies board. The value is the `type` the server
/// takes for a period.
enum AgencyRankPeriod { hour, day, week, month }

class AgencyRankingState extends Equatable {
  const AgencyRankingState({
    this.states = const {},
    this.lists = const {},
  });

  final Map<AgencyRankPeriod, RequestState> states;
  final Map<AgencyRankPeriod, List<AgencyRankingEntity>?> lists;

  RequestState stateOf(AgencyRankPeriod p) => states[p] ?? RequestState.idle;

  List<AgencyRankingEntity>? listOf(AgencyRankPeriod p) => lists[p];

  AgencyRankingState with_(AgencyRankPeriod p, RequestState s,
          [List<AgencyRankingEntity>? list]) =>
      AgencyRankingState(
        states: {...states, p: s},
        lists: list == null ? lists : {...lists, p: list},
      );

  @override
  List<Object?> get props => [states, lists];
}

/// Owns the agencies board's data: it was four events in the ranking screen's
/// bloc; the feature that owns agencies owns it now.
class AgencyRankingCubit extends Cubit<AgencyRankingState> {
  AgencyRankingCubit(this._fetch) : super(const AgencyRankingState());

  final FetchAgencyRankingUC _fetch;

  static const _type = {
    AgencyRankPeriod.hour: '0',
    AgencyRankPeriod.day: '1',
    AgencyRankPeriod.week: '2',
    AgencyRankPeriod.month: '3',
  };

  /// First open of the board: every period that is neither loaded nor loading.
  void loadMissing() {
    for (final p in AgencyRankPeriod.values) {
      final s = state.stateOf(p);
      if (s != RequestState.loaded && s != RequestState.loading) fetch(p);
    }
  }

  Future<void> fetch(AgencyRankPeriod period) async {
    final result = await _fetch(
        TopParameter(sendOrReceiver: '5', isHome: '0', date: _type[period]!));
    if (isClosed) return;
    result.fold(
      (failure) => emit(state.with_(period, handleErrorResponse(failure))),
      (success) => emit(state.with_(
          period, handleLoadedResponse(success.data), success.data)),
    );
  }
}
