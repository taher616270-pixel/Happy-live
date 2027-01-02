import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/invitation/invitation_assets.dart';
import 'package:general/src/features/invitation/invitation_module.dart';

/// The invitation row of the profile menu is an icon the panel may swap: the entry names its key (the one the server's feature.json declares)
/// and the picture bundled under it stays the default the panel's upload replaces.
void main() {
  test('the invitation menu row declares the panel icon key the server declares', () {
    expect(inviteCodeMenuEntry.iconKey, 'invite_code.menu.icon');
  });

  test('the bundled default of that icon is a file of the app', () {
    expect(File(InvitationAssets.inviteCode).existsSync(), isTrue);
  });
}
