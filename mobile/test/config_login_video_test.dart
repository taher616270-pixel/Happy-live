import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/login_video_store.dart';
import 'package:general/src/features/auth/data/model/config_model.dart';
import 'package:general/src/features/auth/domain/repository/base_auth_repository.dart';
import 'package:general/src/features/auth/domain/use_cases/config_app_uc.dart';
import 'package:general/src/features/auth/presentation/splash/colors_bloc/colors_bloc.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';

/// App-check carries `login_background_video` (+ version); the model
/// parses it (older servers send nothing), the config handler hands it to the
/// store, and a slow download never holds the splash.
class _Colors implements ColorsBloc {
  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

class _NoRepo implements BaseAuthenticationRepository {
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _Uc extends GetConfigAppUseCase {
  _Uc(this.config) : super(repo: _NoRepo());
  final ConfigModel config;
  @override
  ResultFuture<ConfigModel> call(ConfigModelBody params) async => Right(config);
}

/// The store works after the handler returned (it is not awaited): wait for it, not for a fixed time.
Future<void> until(bool Function() done) async {
  for (var i = 0; i < 100 && !done(); i++) {
    await Future<void>.delayed(const Duration(milliseconds: 20));
  }
}

void main() {
  late Directory tmp;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_config_login_video_test');
    Hive.init('${tmp.path}/hive');
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  setUp(() async {
    await Hive.box(KeysManager.USER_BOX).clear();
    LoginVideoStore.current.value = null;
    EndPoints.setStorageBaseUrl('https://cdn.example/files/');
    di.registerSingleton<ColorsBloc>(_Colors());
  });

  tearDown(() async => di.reset());

  group('the config handler', () {
    Future<void> receive(ConfigModel config) async {
      final bloc = ConfigAppBloc(configAppUseCase: _Uc(config));
      bloc.add(
        const ConfigAppEvent(versionApp: '1', devicePLATFORM: 'android'),
      );
      await bloc.stream
          .firstWhere((s) => s.requestState != RequestState.loading)
          .timeout(const Duration(seconds: 10));
      await bloc.close();
    }

    test(
      'hands the url to the store, which downloads and publishes it',
      () async {
        final fetched = <String>[];
        LoginVideoStore.fetch = (url) async {
          fetched.add(url);
          final f = File('${tmp.path}/login.mp4');
          await f.writeAsBytes([1, 2, 3]);
          return f;
        };

        await receive(
          const ConfigModel(
            loginBackgroundVideo: 'https://cdn.example/files/login-video/a.mp4',
            loginBackgroundVideoVersion: 7,
          ),
        );
        await until(() => LoginVideoStore.current.value != null);

        expect(fetched, ['https://cdn.example/files/login-video/a.mp4']);
        expect(LoginVideoStore.current.value, isNotNull);
      },
    );

  });
}
