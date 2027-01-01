import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/vip/presentation/center/vip_bag_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_store_screen.dart';
import 'package:general/src/features/vip/vip.dart';

import 'vip_screen_harness.dart';

/// The default "refresh" button of the empty state is gone, so the only way to load the VIP centre, store and bag again from an empty or a failed
/// screen is a pull down. Each test drags the empty panel down and expects the screen to ask its bloc again.
void main() {
  late Directory hiveFolder;
  setUpAll(() async => hiveFolder = await initVipTestHive());
  tearDownAll(() async {
    await Hive.close();
    if (hiveFolder.existsSync()) hiveFolder.deleteSync(recursive: true);
  });
  tearDown(() async {
    Places.clear();
    await GetIt.instance.reset();
  });

  Future<void> pullDown(WidgetTester t) async {
    await t.fling(find.byType(Scrollable).first, const Offset(0, 400), 1000);
    await t.pump();
    await t.pump(const Duration(seconds: 1));
    await t.pump(const Duration(seconds: 1));
  }

  int count<T>(FakeVipCenter c) => c.events.whereType<T>().length;

  testWidgets('the centre with no levels loads them again on a pull down', (t) async {
    final r = registerVipScreenBlocs();
    r.center.show(const VipStates(requestState: RequestState.loaded, requestStateVipBag: RequestState.loaded));
    await showVipScreen(t, const VipCenterScreen(), dark: true, then: () async {
      final before = count<GetVipCenterEvent>(r.center);
      await pullDown(t);
      expect(count<GetVipCenterEvent>(r.center), before + 1);
    });
  });

  testWidgets('the centre whose levels failed loads them again on a pull down', (t) async {
    final r = registerVipScreenBlocs();
    r.center.show(const VipStates(requestState: RequestState.error, requestStateVipBag: RequestState.loaded));
    await showVipScreen(t, const VipCenterScreen(), dark: true, then: () async {
      final before = count<GetVipCenterEvent>(r.center);
      await pullDown(t);
      expect(count<GetVipCenterEvent>(r.center), before + 1);
    });
  });

  testWidgets('the store with no levels loads them again on a pull down', (t) async {
    final r = registerVipScreenBlocs();
    r.center.show(const VipStates(requestState: RequestState.loaded, requestStateVipBag: RequestState.loaded));
    await showVipScreen(t, const VipStoreScreen(), dark: true, then: () async {
      final before = count<GetVipCenterEvent>(r.center);
      await pullDown(t);
      expect(count<GetVipCenterEvent>(r.center), before + 1);
    });
  });

  testWidgets('an empty bag loads the bag again on a pull down', (t) async {
    final r = registerVipScreenBlocs();
    r.center.show(const VipStates(requestState: RequestState.loaded, requestStateVipBag: RequestState.loaded));
    await showVipScreen(t, const VipBagScreen(), dark: true, then: () async {
      final before = count<GetVipBagEvent>(r.center);
      await pullDown(t);
      expect(count<GetVipBagEvent>(r.center), before + 1);
    });
  });

  testWidgets('a bag that failed to load loads it again on a pull down', (t) async {
    final r = registerVipScreenBlocs();
    r.center.show(const VipStates(requestState: RequestState.loaded, requestStateVipBag: RequestState.error));
    await showVipScreen(t, const VipBagScreen(), dark: true, then: () async {
      final before = count<GetVipBagEvent>(r.center);
      await pullDown(t);
      expect(count<GetVipBagEvent>(r.center), before + 1);
    });
  });
}
