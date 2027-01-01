// The VIP center handler must not finish before the extras stamp is on disk.
//
// A fire-and-forget `vipStamp.save()` let the handler (and whoever waits on
// it: a close, a logout teardown, a test tearDown) run ahead of the Hive write.
//
// The stamps box is left closed on purpose: the save then has to open it
// (real file IO), so a handler that does not wait for the save is seen
// finishing with the box still closed. The check runs inside `onDone`, the
// moment the handler completes, and covers the memory box and the .hive file.
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/vip/domain/use_case/get_vip_center_use_case.dart';
import 'package:general/src/features/vip/domain/use_case/get_vip_user_bag_uc.dart';
import 'package:general/src/features/vip/domain/use_case/send_vip_uc.dart';
import 'package:general/src/features/vip/domain/use_case/use_vip.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_stamp.dart';

class _FakeRepo implements VipBaseRepository {
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);

  @override
  ResultFuture<BaseResponse<List<VipCatalogModel>>> getVipCenter() async =>
      const Right(BaseResponse<List<VipCatalogModel>>(
        success: true,
        message: '',
        data: [VipCatalogModel(id: 1, targetId: 3, isBuy: true)],
      ));
}

class _Seen {
  bool done = false;
  Object? error;
  bool stampsBoxOpen = false;
  int? stamp;
  bool fileHasStamp = false;
}

class _ObservedBloc extends VipCenterBloc {
  _ObservedBloc(_FakeRepo repo, this.seen, this.dir)
      : super(
          fetchVipCenterUseCase: GetVipCenterUseCase(vipBaseRepository: repo),
          useVipUseCase: UseVipUseCase(vipBaseRepository: repo),
          sendVips: SendVipUc(vipBaseRepository: repo),
          getVipMyBag: GetVipUserBagUc(vipBaseRepository: repo),
        );
  final _Seen seen;
  final Directory dir;

  @override
  void onDone(VipCenterEvents event, [Object? error, StackTrace? stackTrace]) {
    super.onDone(event, error, stackTrace);
    final name = KeysManager.Last_Time_Cache_Box.toLowerCase();
    final file = File('${dir.path}/$name.hive');
    seen
      ..done = true
      ..error = error
      ..stampsBoxOpen = Hive.isBoxOpen(KeysManager.Last_Time_Cache_Box)
      ..stamp = seen.stampsBoxOpen
          ? Hive.box(KeysManager.Last_Time_Cache_Box).get(vipStamp.key) as int?
          : null
      ..fileHasStamp = file.existsSync() && file.lengthSync() > 0;
  }
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  late Directory tempDir;

  setUp(() async {
    tempDir = await Directory.systemTemp.createTemp('vip_stamp_await');
    Hive.init(tempDir.path);
    expect(Hive.isBoxOpen(KeysManager.Last_Time_Cache_Box), isFalse,
        reason: 'precondition: the save must open the stamps box itself');
  });

  tearDown(() async {
    await Hive.close();
    await tempDir.delete(recursive: true);
  });

  test('handler completes only after the vip stamp is saved', () async {
    final seen = _Seen();
    final before = DateTime.now().toUtc().millisecondsSinceEpoch ~/ 1000;
    final bloc = _ObservedBloc(_FakeRepo(), seen, tempDir);

    bloc.add(const GetVipCenterEvent());
    while (!seen.done) {
      await Future<void>.delayed(const Duration(milliseconds: 5));
    }

    expect(seen.error, isNull);
    expect(bloc.state.requestState, RequestState.loaded);
    expect(seen.stampsBoxOpen, isTrue,
        reason: 'the handler finished before the stamp save opened its box');
    expect(seen.stamp, isNotNull,
        reason: 'the handler finished before the stamp was written');
    expect(seen.stamp, greaterThanOrEqualTo(before));
    expect(seen.fileHasStamp, isTrue,
        reason: 'the .hive file must hold the stamp when the handler ends');

    await bloc.close();
  });
}
