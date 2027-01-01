// A user can own several VIP levels but wear exactly one. After `/vips/use`
// succeeds the VIP bag is updated locally (LocalChangVipDataEvent) instead of
// re-fetched, so this local merge IS what the screen shows: if it leaves two
// items marked "used", the bag lies until the next cold fetch.
//
// It also has to survive the bag being replaced mid-flight: a VIP purchase
// fires GetVipBagEvent, and an unuse reply for an item that is no longer in the
// list used to throw RangeError (`result[-1]`) after a successful server call.
import 'package:general/src/features/vip/vip_parameters.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/vip/data/models/vip_bag_item_model.dart';
import 'package:general/src/features/vip/domain/use_case/get_vip_center_use_case.dart';
import 'package:general/src/features/vip/domain/use_case/get_vip_user_bag_uc.dart';
import 'package:general/src/features/vip/domain/use_case/send_vip_uc.dart';
import 'package:general/src/features/vip/domain/use_case/use_vip.dart';
import 'package:general/src/features/vip/vip.dart';

void main() {
  group('VipCenterBloc bag', () {
    test('fetching the bag goes loading -> loaded with the server items',
        () async {
      final bloc = _bloc(_bagOf([1, 2, 3]));
      final states = <VipStates>[];
      final sub = bloc.stream.listen(states.add);

      bloc.add(const GetVipBagEvent());
      await _settle();

      expect(states.map((s) => s.requestStateVipBag).toList(),
          [RequestState.loading, RequestState.loaded]);
      expect(states.last.vipBag.map((e) => e.targetId), [1, 2, 3]);

      await sub.cancel();
      await bloc.close();
    });

    test('an empty bag is reported as empty, not loaded', () async {
      final bloc = _bloc(_bagOf(const []));

      bloc.add(const GetVipBagEvent());
      await _settle();

      expect(bloc.state.requestStateVipBag, RequestState.empty);
      await bloc.close();
    });

    test('a failed bag fetch keeps the previous bag and carries the message',
        () async {
      final repo = _FakeVipRepository(_bagOf([1]));
      final bloc = _blocWith(repo);
      bloc.add(const GetVipBagEvent());
      await _settle();

      repo.bag = const Left(BadRequest('vip service down'));
      bloc.add(const GetVipBagEvent());
      await _settle();

      expect(bloc.state.requestStateVipBag, RequestState.error);
      expect(bloc.state.vipBagMessage, 'vip service down');
      expect(bloc.state.vipBag.map((e) => e.targetId), [1]);
      await bloc.close();
    });
  });

  group('VipCenterBloc local use/unuse merge', () {
    test('using one VIP marks it used and every other item unused', () async {
      final bloc = await _loadedBag(
        [1, 2, 3],
        usedTargetId: 1,
      );

      bloc.add(const LocalChangVipDataEvent(targetId: '2', useType: true));
      await _settle();

      final byId = {for (final e in bloc.state.vipBag) e.targetId: e};
      expect(byId[2]!.isUsed, isTrue);
      expect(byId[2]!.using, isTrue);
      expect(byId[1]!.isUsed, isFalse,
          reason: 'the previously worn VIP must be released');
      expect(byId[3]!.isUsed, isFalse);
      expect(bloc.state.vipBag.where((e) => e.isUsed == true), hasLength(1));
      await bloc.close();
    });

    test('unusing a VIP clears only that item', () async {
      final bloc = await _loadedBag([1, 2], usedTargetId: 2);

      bloc.add(const LocalChangVipDataEvent(targetId: '2', useType: false));
      await _settle();

      expect(bloc.state.vipBag.every((e) => e.isUsed == false), isTrue);
      expect(bloc.state.vipBag.map((e) => e.targetId), [1, 2]);
      await bloc.close();
    });

    test('unusing an item that left the bag mid-flight changes nothing',
        () async {
      final bloc = await _loadedBag([1, 2], usedTargetId: 1);
      final before = bloc.state.vipBag;

      bloc.add(const LocalChangVipDataEvent(targetId: '99', useType: false));
      await _settle();

      expect(bloc.state.vipBag, before);
      await bloc.close();
    });
  });

  group('VipCatalogModel.fromJson (catalog /vips/list)', () {
    test('reads is_bought / is_used and the catalog image key', () {
      final model = VipCatalogModel.fromJson(const {
        'id': '5',
        'level': 3,
        'name': 'Gold',
        'img': 'vip/gold.png',
        'vip_img': 'should-not-be-read.png',
        'price': '1200',
        'target_id': 42,
        'is_bought': 1,
        'is_used': 'false',
        'privilegs': [
          {'id': 1, 'name': 'badge', 'active': '1'},
          'garbage',
        ],
      });

      expect(model.id, 5);
      expect(model.price, 1200);
      expect(model.targetId, 42);
      expect(model.img1, 'vip/gold.png');
      expect(model.isBuy, isTrue);
      expect(model.isUsed, isFalse);
      expect(model.privilgesData, hasLength(1),
          reason: 'non-map entries are dropped, not thrown on');
      expect(model.privilgesData!.single.active, isTrue);
    });

    test('a non-list privilegs field yields an empty list', () {
      final model = VipCatalogModel.fromJson(const {'privilegs': 'n/a'});

      expect(model.privilgesData, isEmpty);
      expect(model.isBuy, isFalse);
    });
  });
}

Either<NetworkExceptions, BaseResponse<List<VipBagItemModel>>> _bagOf(
  List<int> targetIds, {
  int? usedTargetId,
}) =>
    Right(BaseResponse<List<VipBagItemModel>>(
      success: true,
      message: '',
      data: [
        for (final id in targetIds)
          VipBagItemModel(
            targetId: id,
            isBuyed: true,
            isUsed: id == usedTargetId,
            using: id == usedTargetId,
          ),
      ],
    ));

Future<VipCenterBloc> _loadedBag(List<int> ids, {int? usedTargetId}) async {
  final bloc = _bloc(_bagOf(ids, usedTargetId: usedTargetId));
  bloc.add(const GetVipBagEvent());
  await _settle();
  expect(bloc.state.vipBag.map((e) => e.targetId), ids,
      reason: 'fixture: the bag must be loaded before the local merge');
  return bloc;
}

VipCenterBloc _bloc(
        Either<NetworkExceptions, BaseResponse<List<VipBagItemModel>>> bag) =>
    _blocWith(_FakeVipRepository(bag));

VipCenterBloc _blocWith(_FakeVipRepository repo) => VipCenterBloc(
      fetchVipCenterUseCase: GetVipCenterUseCase(vipBaseRepository: repo),
      useVipUseCase: UseVipUseCase(vipBaseRepository: repo),
      sendVips: SendVipUc(vipBaseRepository: repo),
      getVipMyBag: GetVipUserBagUc(vipBaseRepository: repo),
    );

Future<void> _settle() async {
  for (var i = 0; i < 10; i++) {
    await Future<void>.delayed(Duration.zero);
  }
}

class _FakeVipRepository implements VipBaseRepository {
  _FakeVipRepository(this.bag);

  Either<NetworkExceptions, BaseResponse<List<VipBagItemModel>>> bag;

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);

  @override
  ResultFuture<BaseResponse<List<VipBagItemModel>>> getBoughtVip() async =>
      bag;

  @override
  ResultFuture<BaseResponse<List<VipCatalogModel>>> getVipCenter() =>
      throw UnimplementedError();

  @override
  ResultFuture<String> buyVip(BuyVipParameter buyVipParameter) =>
      throw UnimplementedError();

  @override
  ResultFuture<String> useVip(BuyVipParameter buyVipParameter) =>
      throw UnimplementedError();

  @override
  ResultFuture<String> sendVip(BuyVipParameter buyVipParameter) =>
      throw UnimplementedError();

  @override
  ResultFuture<BaseResponse<List<VipThemeSetting>>> getVipThemeSettings() =>
      throw UnimplementedError();
}
