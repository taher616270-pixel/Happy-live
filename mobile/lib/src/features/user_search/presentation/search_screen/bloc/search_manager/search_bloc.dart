import 'package:general/src/features/user_search/domain/search_parameter.dart';
import 'dart:async';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/user_search/data/model/search_model.dart';
import 'package:general/src/features/user_search/domain/use_case/search_use_case.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_events.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_states.dart';

class SearchBloc extends Bloc<SearchEvents, SearchStates> {
  final SearchUseCase searchUseCase;

  // Latest query, so a stale response can't overwrite a newer keyword's results.
  String _latestSearchQuery = '';

  SearchBloc({
    required this.searchUseCase,
  }) : super(SearchStates(searchController: TextEditingController())) {
    on<SearchEvent>(search);
    on<UserSelectedEvent>(userSelect);
  }

  FutureOr<void> search(SearchEvent event, Emitter<SearchStates> emit) async {
    if (event.keyWord == '') {
      _latestSearchQuery = '';
      emit(state.copyWith(
          data: SearchModel(users: const []), reqState: RequestState.idle));
      return;
    }

    final String query = event.keyWord;
    _latestSearchQuery = query;
    if (event.loading ?? true) {
      emit(state.copyWith(reqState: RequestState.loading));
    }

    final result = await searchUseCase(
        SearchParameter(keyWord: query, scope: event.scope, page: '1'));

    if (_latestSearchQuery != query) return;

    result.fold(
      (l) => emit(state.copyWith(
          errorMsg: NetworkExceptions.getErrorMessage(l),
          reqState: RequestState.error)),
      (r) {
        final merged = SearchModel(
          users: handlePaginationResponse<UserEntity>(
            result: r.data?.users,
            currentList: state.data?.users ?? const [],
            currentPage: 1,
          ),
          extras: r.data?.extras ?? const {},
        );
        emit(state.copyWith(
          data: merged,
          reqState: handleLoadedResponse<List<UserEntity>>(merged.users),
        ));
      },
    );
  }

  FutureOr<void> userSelect(
      UserSelectedEvent event, Emitter<SearchStates> emit) {
    emit(state.copyWith(selectedUserId: event.userId));
  }
}
