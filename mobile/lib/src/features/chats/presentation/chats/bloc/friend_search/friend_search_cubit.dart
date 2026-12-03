import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/user_search/domain/use_case/search_use_case.dart';
import 'package:general/src/features/user_search/domain/search_parameter.dart';

class FriendSearchState extends Equatable {
  const FriendSearchState({
    this.reqState = RequestState.idle,
    this.users = const <UserEntity>[],
  });

  final RequestState reqState;
  final List<UserEntity> users;

  @override
  List<Object?> get props => [reqState, users];
}

class FriendSearchCubit extends Cubit<FriendSearchState> {
  FriendSearchCubit(this._search) : super(const FriendSearchState());

  final SearchUseCase _search;

  String _latest = '';

  Future<void> search(String keyWord) async {
    _latest = keyWord;
    if (keyWord.isEmpty) {
      emit(const FriendSearchState(reqState: RequestState.empty));
      return;
    }
    emit(FriendSearchState(reqState: RequestState.loading, users: state.users));
    final result = await _search(
        SearchParameter(keyWord: keyWord));
    if (isClosed || _latest != keyWord) return;
    result.fold(
      (l) => emit(const FriendSearchState(reqState: RequestState.error)),
      (r) {
        final users = r.data?.users ?? const <UserEntity>[];
        emit(FriendSearchState(
          reqState: handleLoadedResponse<List<UserEntity>>(users),
          users: users,
        ));
      },
    );
  }
}
