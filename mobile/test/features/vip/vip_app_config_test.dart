import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/features/vip/presentation/bloc/vip_center/vip_center_bloc.dart';
import 'package:general/src/features/vip/vip_module.dart';

class _VipSpy extends Fake implements VipCenterBloc {
  final events = <Object>[];
  @override
  void add(event) => events.add(event);
}


/// The module reacts to the base's app-check signal (split out of core/app_hooks_test).
void main() {
  final di = GetIt.instance;

  tearDown(() async => di.reset());

  test('the VIP center refreshes on its own signal only', () async {
    final vip = _VipSpy();
    di.registerSingleton<VipCenterBloc>(vip);
    await VipModule().onAppConfig(const AppConfigSnapshot(refresh: {'gift'}));
    expect(vip.events, isEmpty);
    await VipModule().onAppConfig(const AppConfigSnapshot(refresh: {'extras'}));
    expect(vip.events, hasLength(1));
  });
}
