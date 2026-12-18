import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/auth_service.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/core/user_data/user_data_repository.dart';
import 'package:general/src/core/model/user_model.dart';

/// Answers like the real repository: while no token is saved the answer is the local "unauthorised" one
/// (no server call, an unreadable body); with a token it is the user.
class _Repo extends UserDataRepository {
  int calls = 0;

  @override
  ResultFuture<BaseResponse<MyDataModel>> getMyData() async {
    calls++;
    if (!AuthService().isAuthenticated) {
      return Left(NetworkExceptions.getDioException(StateError('no body')));
    }
    return Right(BaseResponse<MyDataModel>(
      success: true,
      message: '',
      data: MyDataModel.fromJson(const {'id': 7, 'name': 'user'}),
    ));
  }

  @override
  ResultFuture<BaseResponse<UserModel>> getUserData({required GetUserDataParameter params}) =>
      throw UnimplementedError();
}

Future<void> _saveToken(String token) async {
  try {
    await SecureTokenStore.savePrimaryToken(token);
  } catch (_) {
    // no secure-storage plugin in a unit test: the in-memory copy is what the request reads
  }
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late _Repo repo;
  late FetchUserDataBloc bloc;

  setUp(() async {
    await _saveToken('');
    FetchUserDataBloc.tokenWait = const Duration(seconds: 3);
    repo = _Repo();
    bloc = FetchUserDataBloc(FetchMyDataUseCase(repository: repo), FetchUserDataUseCase(repository: repo));
  });
  tearDown(() async {
    await bloc.close();
    await _saveToken('');
  });

  test('a fetch made before the token is saved is asked again once it is, and ends loaded', () async {
    bloc.add(const FetchMyDataEvent(isLoading: false));
    await Future<void>.delayed(const Duration(milliseconds: 500));
    expect(bloc.state.reqState.isError, isFalse, reason: 'not an error while the token is still being saved');
    await _saveToken('token');
    await Future<void>.delayed(const Duration(seconds: 1));
    expect(repo.calls, 2);
    expect(bloc.state.reqState.isLoaded, isTrue);
    expect(bloc.state.userEntity?.id, 7);
  });

}
