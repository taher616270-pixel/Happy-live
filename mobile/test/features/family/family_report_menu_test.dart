import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/family/presentation/family_screen/view/family_screen.dart';

import 'family_walk_harness.dart';

const _family = {
  'id': 5,
  'name': 'Desert Eagles',
  'introduce': 'Chat every evening',
  'image': '',
  'max_num_of_members': 50,
  'num_of_members': 1,
  'am_i_admin': false,
  'am_i_owner': false,
  'am_i_member': false,
  'requested': false,
  'num_of_requests': 0,
};

void main() {
  tearDown(walkTearDown);

  testWidgets('a user outside the family finds Report Family in its menu', (t) async {
    walkSetUp();
    answers['GET /families/show/5'] = _family;
    await pumpWalk(t, const FamilyScreen(familyId: '5'));
    await settle(t);
    await t.tap(find.byIcon(Icons.more_vert));
    await settle(t);
    expect(find.text('Report Family'), findsOneWidget);
    expect(find.text('Edit'), findsNothing);
  });
}
