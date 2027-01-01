import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/vip/vip_assets.dart';
import 'package:general/src/features/vip/vip_module.dart';

/// The VIP row of the profile menu is an icon the panel may swap: the entry names its key (the one the server's feature.json declares)
/// and the picture bundled under it stays the default the panel's upload replaces.
void main() {
  test('the VIP menu row declares the panel icon key the server declares', () {
    expect(vipMenuEntry.iconKey, 'vip.menu.icon');
  });

  test('the bundled default of that icon is a file of the app', () {
    expect(File(VipAssets.vip).existsSync(), isTrue);
  });
}
