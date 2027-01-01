import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/vip/vip_module.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/features/vip/vip_routes.dart';
import 'package:general/src/features/vip/vip_strings.dart';

/// The VIP row of the profile menu and the "Vip Privilege" settings row
/// are the VIP feature's: with the module they are registered, without it
/// there is nothing of them, the VIP row opens the VIP page, and the privilege page is the module's route.
void main() {
  tearDown(() async {
    profileMenuEntries.clear();
    settingsEntries.clear();
    await GetIt.instance.reset();
  });

  test('without the module there is no VIP row and no privilege row', () {
    expect(
      profileMenuEntriesAt(
          ProfileMenuSkin('classic'), ProfileMenuSpot.after('wallet')),
      isEmpty,
    );
    expect(settingsEntries.visible(), isEmpty);
  });

  test('with the module the VIP row sits after the wallet', () {
    VipModule().registerDependencies(GetIt.instance);
    final rows = profileMenuEntriesAt(
        ProfileMenuSkin('classic'), ProfileMenuSpot.after('wallet'));
    expect(rows.map((e) => e.id), contains(vipMenuEntryId));
    final e = rows.firstWhere((e) => e.id == vipMenuEntryId);
    expect(e.order, 2);
    expect(e.feature, 'vip');
    expect(e.titleKey, VipStrings.vip);
  });

  test('the VIP row draws nothing at its end: the pill is gone from the feature', () {
    final sources = Directory('lib/src/features/vip')
        .listSync(recursive: true)
        .whereType<File>()
        .where((f) => f.path.endsWith('.dart'))
        .map((f) => f.readAsStringSync())
        .join('\n');
    expect(sources, isNot(contains('BecomeVipPill')));
    expect(File('lib/src/features/vip/vip_module.dart').readAsStringSync(),
        isNot(contains('trailing:')));
  });

  testWidgets('the VIP row opens the VIP page', (tester) async {
    VipModule().registerDependencies(GetIt.instance);
    final row =
        profileMenuEntries.visible().firstWhere((e) => e.id == vipMenuEntryId);
    final opened = <String?>[];
    await tester.pumpWidget(MaterialApp(
      onGenerateRoute: (settings) {
        opened.add(settings.name);
        return MaterialPageRoute(
            settings: settings, builder: (_) => const SizedBox());
      },
      home: Builder(
        builder: (context) => TextButton(
            onPressed: () => row.onTap(context), child: const Text('VIP row')),
      ),
    ));

    await tester.tap(find.text('VIP row'));
    await tester.pumpAndSettle();

    expect(opened, contains(VipRoutes.vipScreen));
  });

  test('the settings screen has no VIP row any more: the privilege switches are VIP Settings, inside the VIP centre', () {
    VipModule().registerDependencies(GetIt.instance);
    expect(settingsEntries.visible(), isEmpty);
  });

  test('the four pages of the centre belong to the VIP module', () {
    for (final name in [VipRoutes.vipScreen, VipRoutes.settingsScreen, VipRoutes.bagScreen, VipRoutes.storeScreen]) {
      expect(VipModule().generateRoute(RouteSettings(name: name)), isNotNull, reason: name);
    }
  });
}
