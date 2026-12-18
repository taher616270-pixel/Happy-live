import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/core/user_data/user_data_repository.dart';
import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/core/services/auth_service.dart';

/// Answers my-data with the user, or, while [fail] is set, with a dropped connection.
class _Repo extends UserDataRepository {
  bool fail = false;

  @override
  ResultFuture<BaseResponse<MyDataModel>> getMyData() async {
    if (fail) return const Left(NoInternetConnection());
    return Right(BaseResponse<MyDataModel>(success: true, message: '', data: MyDataModel.fromJson(const {'id': 7, 'name': 'user'})));
  }

  @override
  ResultFuture<BaseResponse<UserModel>> getUserData({required GetUserDataParameter params}) => throw UnimplementedError();
}

Future<void> _saveToken(String token) async {
  try {
    await SecureTokenStore.savePrimaryToken(token);
  } catch (_) {}
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late _Repo repo;
  late FetchUserDataBloc bloc;

  setUp(() async {
    await _saveToken('token');
    expect(AuthService().isAuthenticated, isTrue);
    repo = _Repo();
    bloc = FetchUserDataBloc(FetchMyDataUseCase(repository: repo), FetchUserDataUseCase(repository: repo));
  });
  tearDown(() async {
    await bloc.close();
    await _saveToken('');
  });

  Future<void> ask({required bool loading}) async {
    bloc.add(FetchMyDataEvent(isLoading: loading));
    await Future<void>.delayed(const Duration(milliseconds: 100));
  }

  test('a pull that fails while the page is drawn leaves the page drawn', () async {
    await ask(loading: false);
    expect(bloc.state.reqState.isLoaded, isTrue);
    repo.fail = true;
    await ask(loading: false);
    expect(bloc.state.reqState.isLoaded, isTrue, reason: 'one dropped request is not an error page');
    expect(bloc.state.userEntity?.id, 7);
    repo.fail = false;
    await ask(loading: false);
    expect(bloc.state.reqState.isLoaded, isTrue);
  });

  test('the retry button (a fetch that shows loading) still ends on the error when it fails', () async {
    await ask(loading: false);
    repo.fail = true;
    await ask(loading: true);
    expect(bloc.state.reqState.isOffline, isTrue);
  });

  test('a first fetch with nothing to draw still ends on the error', () async {
    repo.fail = true;
    await ask(loading: false);
    expect(bloc.state.userEntity, isNull);
    expect(bloc.state.reqState.isOffline, isTrue);
  });
}
