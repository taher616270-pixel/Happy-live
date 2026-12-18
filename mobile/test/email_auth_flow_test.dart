
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/data/data_source/email_auth_remote_data_source.dart';
import 'package:general/src/features/auth/domain/entities/email_auth_params.dart';
import 'package:general/src/features/auth/domain/repository/email_auth_repository.dart';
import 'package:general/src/features/auth/domain/use_cases/email_auth_use_cases.dart';
import 'package:general/src/features/auth/presentation/email/bloc/email_auth_bloc.dart';
import 'package:general/src/features/auth/presentation/email/email_session.dart';
import 'package:general/src/features/auth/data/model/login_result_model.dart';
import 'package:shared_preferences/shared_preferences.dart';

const _pass = 'Correct-Horse-1';

/// The base signs in by email and password: register, confirm with the code,
/// sign in, forgot, reset. Every step has its own check, and the password of
/// sign-up must reach the confirm request without being kept on the device.

class _CapturingDio implements DioFactory {
  final List<({String path, Map<String, dynamic> body})> calls = [];
  int ensured = 0;
  final List<int> ensuredBeforeCall = [];

  @override
  Future<String> ensureDeviceId({int attemptsPerCall = 3}) async {
    ensured++;
    return 'dev-1';
  }

  @override
  Future<Response<dynamic>> post(
    String path, {
    dynamic data,
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    ProgressCallback? onSendProgress,
  }) async {
    ensuredBeforeCall.add(ensured);
    calls.add((path: path, body: Map<String, dynamic>.from(data as Map)));
    final isSession = path == EndPoints.login || path == EndPoints.emailVerify;
    return Response<dynamic>(
      requestOptions: RequestOptions(path: path),
      data: <String, dynamic>{
        'success': true,
        'message': 'ok',
        'data': isSession
            ? <String, dynamic>{'id': 7, 'is_first': true, 'auth_token': 't0k'}
            : null,
      },
    );
  }

  @override
  dynamic noSuchMethod(Invocation invocation) =>
      throw UnimplementedError('${invocation.memberName}');
}

class _FakeRepo implements EmailAuthRepository {
  final List<String> calls = [];
  EmailVerifyParams? verified;
  EmailResetParams? reset_;
  EmailCredentials? registered;
  EmailCredentials? loggedIn;
  String? forgotten;
  NetworkExceptions? failWith;

  /// Only the sign-in fails (the sign-up itself answered success).
  NetworkExceptions? failLoginWith;

  static const session =
      LoginResultModel(id: 7, isFirst: true, authToken: 't0k');

  Either<NetworkExceptions, T> _answer<T>(T ok) =>
      failWith != null ? Left(failWith!) : Right(ok);

  @override
  ResultFuture<BaseResponse<LoginResultModel>> login(
      EmailCredentials c) async {
    calls.add('login');
    loggedIn = c;
    if (failLoginWith != null) return Left(failLoginWith!);
    return _answer(const BaseResponse(
        success: true, message: 'ok', data: session));
  }

  @override
  ResultFuture<BaseResponse<String>> register(EmailCredentials c) async {
    calls.add('register');
    registered = c;
    return _answer(const BaseResponse(success: true, message: 'sent', data: null));
  }

  @override
  ResultFuture<BaseResponse<LoginResultModel>> verify(
      EmailVerifyParams p) async {
    calls.add('verify');
    verified = p;
    return _answer(const BaseResponse(
        success: true, message: 'ok', data: session));
  }

  @override
  ResultFuture<BaseResponse<String>> forgot(String email) async {
    calls.add('forgot');
    forgotten = email;
    return _answer(const BaseResponse(success: true, message: 'sent', data: null));
  }

  EmailCredentials? restored;

  @override
  ResultFuture<BaseResponse<LoginResultModel>> restore(EmailCredentials c) async {
    calls.add('restore');
    restored = c;
    return _answer(const BaseResponse(success: true, message: 'back', data: session));
  }

  @override
  ResultFuture<BaseResponse<String>> reset(EmailResetParams p) async {
    calls.add('reset');
    reset_ = p;
    return _answer(const BaseResponse(success: true, message: 'ok', data: null));
  }
}

EmailAuthBloc _bloc(_FakeRepo repo) => EmailAuthBloc(
      loginUC: EmailLoginUC(repo),
      registerUC: EmailRegisterUC(repo),
      verifyUC: EmailVerifyUC(repo),
      forgotUC: EmailForgotUC(repo),
      resetUC: EmailResetUC(repo),
      restoreUC: EmailRestoreUC(repo),
    );

void main() {
  final opened = <LoginResultModel>[];
  setUp(() {
    SharedPreferences.setMockInitialValues({});
    opened.clear();
    emailSessionOpener = (_, session) async => opened.add(session);
  });

  group('what each step sends', () {
    late _CapturingDio dio;
    late EmailAuthRemoteDataSourceImp remote;

    setUp(() {
      dio = _CapturingDio();
      remote = EmailAuthRemoteDataSourceImp(dio: dio);
    });

    test('login: email_pass with the email trimmed and lower-cased', () async {
      final r = await remote.login(
          const EmailCredentials(email: '  Me@Example.TEST ', password: _pass));
      expect(dio.calls.single.path, EndPoints.login);
      expect(dio.calls.single.body, {
        'type': 'email_pass',
        'email': 'me@example.test',
        'password': _pass,
        'device_token': 'dev-1',
        'is_multi': false,
      });
      expect(r.data?.authToken, 't0k');
    });

  });

  group('a deleted account that can come back', () {
    test('restoring brings the account back and opens the session (the answer is a sign-in)', () async {
      final repo = _FakeRepo();
      final bloc = _bloc(repo);
      bloc.add(const EmailRestoreSubmitted(email: 'a@b.test', password: _pass));
      final state = await bloc.stream.firstWhere((s) => s.requestState == RequestState.loaded);
      expect(repo.calls, ['restore']);
      expect(repo.restored!.email, 'a@b.test');
      expect(state.session, isNotNull);
      await bloc.close();
    });

  });

  group('the bloc, step by step', () {
    test('login: opens a session', () async {
      final repo = _FakeRepo();
      final bloc = _bloc(repo)
        ..add(const EmailLoginSubmitted(email: 'a@b.test', password: _pass));
      final done = await bloc.stream.firstWhere((s) => !s.isLoading);
      expect(done.succeeded(EmailAuthStep.login), isTrue);
      expect(done.session?.authToken, 't0k');
      expect(repo.loggedIn?.password, _pass);
      await bloc.close();
    });

  });

  group('the password stays off the device', () {
    test('sign-up then confirm leaves nothing in preferences or state',
        () async {
      final repo = _FakeRepo();
      final bloc = _bloc(repo);
      final seen = <EmailAuthState>[];
      final sub = bloc.stream.listen(seen.add);
      bloc.add(const EmailRegisterSubmitted(email: 'a@b.test', password: _pass));
      await bloc.stream.firstWhere((s) => s.succeeded(EmailAuthStep.register));
      bloc.add(const EmailVerifySubmitted(
          email: 'a@b.test', code: '123456', password: _pass));
      await bloc.stream.firstWhere((s) => s.succeeded(EmailAuthStep.verify));
      await sub.cancel();

      final prefs = await SharedPreferences.getInstance();
      for (final key in prefs.getKeys()) {
        expect('$key=${prefs.get(key)}', isNot(contains(_pass)));
      }
      for (final s in [...seen, bloc.state]) {
        expect(s.props.join('|'), isNot(contains(_pass)));
      }
      await bloc.close();
    });

  });

}
