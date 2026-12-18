// A phone updated from a build that kept no panel palette holds the colours stamp but no colours. It never reaches the splash in
// that state: AppBoot asks the panel for them before the first screen (test/core/boot/app_boot_test.dart). What the splash does
// afterwards is here: a phone that holds the colours and is not told they changed does not ask, and the colours flow keeps
// the answer it fetched.

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/cache_stamp.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/data/model/colors_model.dart';
import 'package:general/src/features/auth/data/model/config_model.dart';
import 'package:general/src/features/auth/domain/repository/base_auth_repository.dart';
import 'package:general/src/features/auth/domain/use_cases/config_app_uc.dart';
import 'package:general/src/features/auth/domain/use_cases/fetch_colors_uc.dart';
import 'package:general/src/features/auth/presentation/splash/colors_bloc/colors_bloc.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';

class _NoRepo implements BaseAuthenticationRepository {
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// The colours endpoint: answers a panel palette and counts how often it was asked.
class _Colors extends FetchColorsUc {
  _Colors() : super(_NoRepo());
  int calls = 0;

  @override
  ResultFuture<BaseResponse<ColorsModel>> call({bool forceRefresh = false}) async {
    calls++;
    return Right(BaseResponse(
      success: true,
      message: '',
      data: ColorsModel.fromJson(const {
        'palette': {
          'version': 'v9',
          'light': {'primary': '#C81E5A'},
          'dark': {'primary': '#C81E5A'},
        },
      }),
    ));
  }
}

class _Config extends GetConfigAppUseCase {
  _Config(this.answer) : super(repo: _NoRepo());
  final ConfigModel answer;

  @override
  ResultFuture<ConfigModel> call(ConfigModelBody params) async => Right(answer);
}

void main() {
  late Directory tmp;
  late _Colors colors;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_panel_upgrade');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.openBox(KeysManager.Last_Time_Cache_Box);
  });

  tearDownAll(() async {
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  setUp(() async {
    await Hive.box(KeysManager.USER_BOX).clear();
    await Hive.box(KeysManager.Last_Time_Cache_Box).clear();
    colors = _Colors();
    di.registerSingleton<ColorsBloc>(ColorsBloc(colors));
    try {
      await SecureTokenStore.savePrimaryToken('t');
    } catch (_) {}
  });

  tearDown(() async {
    await di.reset();
    try {
      await SecureTokenStore.savePrimaryToken('');
    } catch (_) {}
  });

  /// One launch with a token: the server says colours are NOT updated (the phone sent a stamp).
  Future<void> launch() async {
    final bloc = ConfigAppBloc(
      configAppUseCase: _Config(const ConfigModel(isColorUpdated: false)),
      colorsWait: const Duration(seconds: 5),
    );
    bloc.add(const ConfigAppEvent(versionApp: '1', devicePLATFORM: 'android'));
    await bloc.stream
        .firstWhere((s) => s.requestState != RequestState.loading)
        .timeout(const Duration(seconds: 10));
    await bloc.close();
  }

  test('the splash leaves the first ask to the boot: a stamped phone with no kept answer is not asked here, whatever the boot found', () async {
    await BaseStamps.colors.save();
    expect(PanelColors.isLoaded, isTrue, reason: 'the boot has put colours in force before any splash');
    expect(PanelColors.hasCachedAnswer, isFalse);

    await launch();

    expect(colors.calls, 0, reason: 'only the panel\'s own "updated" asks again; a missing kept answer is the boot\'s to fill');
    expect(PanelColors.hasCachedAnswer, isFalse);
  });

  test('a phone that holds the colours and is not updated does not ask', () async {
    await PanelColors.apply({
      'version': 'v9',
      'light': {'primary': '#C81E5A'},
      'dark': {'primary': '#C81E5A'},
    });
    expect(PanelColors.hasCachedAnswer, isTrue);
    await launch();
    expect(colors.calls, 0);
  });

  test('the colours flow keeps the answer it fetched (ColorsBloc applies the palette)', () async {
    expect(PanelColors.hasCachedAnswer, isFalse);
    await di<ColorsBloc>().fetchAndApplyColors();
    expect(PanelColors.hasCachedAnswer, isTrue);
    expect(PanelColors.version, 'v9');
  });
}
