// The colors handler must not finish before the colors and ground stamps are on disk.
//
// A fire-and-forget `BaseStamps.colors.save()` let the handler run ahead of the Hive write, so a close right after it left the
// cache to be read back empty or stale. The stamps box is left closed on purpose: the save has to open it (real file IO), so a
// handler that does not wait is seen finishing with the box still closed. The check runs inside `onDone`.

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/cache_stamp.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/data/model/colors_model.dart';
import 'package:general/src/features/auth/domain/repository/base_auth_repository.dart';
import 'package:general/src/features/auth/domain/use_cases/fetch_colors_uc.dart';
import 'package:general/src/features/auth/presentation/splash/colors_bloc/colors_bloc.dart';

class _NoRepo implements BaseAuthenticationRepository {
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _Colors extends FetchColorsUc {
  _Colors() : super(_NoRepo());

  @override
  ResultFuture<BaseResponse<ColorsModel>> call({bool forceRefresh = false}) async => Right(BaseResponse(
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

class _Seen {
  bool done = false;
  bool boxOpen = false;
  int? colors;
  int? ground;
  bool colorsOnDisk = false;
  bool groundOnDisk = false;
}

class _ObservedBloc extends ColorsBloc {
  _ObservedBloc(super.uc, this.seen, this.dir);
  final _Seen seen;
  final Directory dir;

  @override
  void onDone(ColorsEvent event, [Object? error, StackTrace? stackTrace]) {
    super.onDone(event, error, stackTrace);
    seen.boxOpen = Hive.isBoxOpen(KeysManager.Last_Time_Cache_Box);
    if (seen.boxOpen) {
      final box = Hive.box(KeysManager.Last_Time_Cache_Box);
      seen.colors = box.get(BaseStamps.colors.key) as int?;
      seen.ground = box.get(BaseStamps.ground.key) as int?;
      // What the file holds right now: a put that is still queued is in memory only.
      final file = File('${dir.path}/${KeysManager.Last_Time_Cache_Box}.hive');
      final onDisk = file.existsSync() ? String.fromCharCodes(file.readAsBytesSync()) : '';
      seen.colorsOnDisk = onDisk.contains(BaseStamps.colors.key);
      seen.groundOnDisk = onDisk.contains(BaseStamps.ground.key);
    }
    seen.done = true;
  }
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late Directory tmp;

  setUp(() async {
    tmp = await Directory.systemTemp.createTemp('colors_stamp_await');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
    expect(Hive.isBoxOpen(KeysManager.Last_Time_Cache_Box), isFalse);
  });

  tearDown(() async {
    await Hive.close();
    await tmp.delete(recursive: true);
  });

  test('handler completes only after the colors and ground stamps are saved', () async {
    final seen = _Seen();
    final bloc = _ObservedBloc(_Colors(), seen, tmp);
    bloc.add(const FetchColorsEvent());
    while (!seen.done) {
      await Future<void>.delayed(const Duration(milliseconds: 5));
    }
    expect(seen.boxOpen, isTrue, reason: 'handler finished before the stamp save opened its box');
    expect(seen.colors, isNotNull, reason: 'handler finished before the colors stamp was written');
    expect(seen.ground, isNotNull, reason: 'handler finished before the ground stamp was written');
    expect(seen.colorsOnDisk, isTrue, reason: 'the colors stamp was not in the file when the handler finished');
    expect(seen.groundOnDisk, isTrue, reason: 'the ground stamp was not in the file when the handler finished');
    await bloc.close();
  });
}
