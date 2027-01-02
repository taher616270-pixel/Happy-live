// Reporting a family end to end: the menu entry, the reasons, the call (`POST /families/report` with `family_id` and `reason`), the
// server's message back as a toast, a refusal as a toast, and the entry that is NOT offered on the reader's own family.

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/family/presentation/family_screen/view/family_screen.dart';

import 'family_walk_harness.dart';

Map<String, Object?> _family() => {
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

Future<void> _openMenu(WidgetTester t, {int myFamily = 0}) async {
  walkSetUp(familyId: myFamily);
  answers['GET /families/show/5'] = _family();
  await pumpWalk(t, const FamilyScreen(familyId: '5'));
  await settle(t);
  await t.tap(find.byIcon(Icons.more_vert));
  await settle(t);
}

List<({String call, Object? body})> _reports() => sent.where((c) => c.call == 'POST /families/report').toList();

void main() {
  tearDown(walkTearDown);

  testWidgets('the five reasons are offered, and each one is sent with the family id', (t) async {
    const reasons = {
      'Abuse': 'abuse',
      'Inappropriate content': 'inappropriate_content',
      'Fraud': 'fraud',
      'Spam': 'spam',
      'Other': 'other',
    };
    for (final entry in reasons.entries) {
      await _openMenu(t);
      answers['POST /families/report'] = <String, Object?>{};
      await t.tap(find.text('Report Family'));
      await settle(t);
      expect(find.text('Why are you reporting this family?'), findsOneWidget);
      for (final label in reasons.keys) {
        expect(find.text(label), findsOneWidget);
      }
      await t.tap(find.text(entry.key));
      await settle(t);
      final calls = _reports();
      expect(calls, hasLength(1), reason: entry.key);
      expect(calls.single.body, {'family_id': 5, 'reason': entry.value});
      await walkTearDown();
    }
  });

  testWidgets("the server's own message is the success toast", (t) async {
    await _openMenu(t);
    answers['POST /families/report'] = envelope(null, message: 'Thanks, we will look into it');
    await t.tap(find.text('Report Family'));
    await settle(t);
    await t.tap(find.text('Spam'));
    await settle(t);
    expect(find.text('Thanks, we will look into it'), findsOneWidget);
  });

  testWidgets('a refusal shows an error toast and the sheet is gone', (t) async {
    await _openMenu(t);
    answers['POST /families/report'] = envelope(null, message: 'You already reported this family', success: false);
    await t.tap(find.text('Report Family'));
    await settle(t);
    await t.tap(find.text('Fraud'));
    await settle(t);
    expect(_reports(), hasLength(1));
    expect(find.text('Why are you reporting this family?'), findsNothing);
    expect(find.text('You already reported this family'), findsOneWidget);
  });

  testWidgets('a member of another family may report this one', (t) async {
    await _openMenu(t, myFamily: 9);
    expect(find.text('Report Family'), findsOneWidget);
  });

  testWidgets('a member of THIS family has no report entry and sends no call', (t) async {
    await _openMenu(t, myFamily: 5);
    expect(find.text('Report Family'), findsNothing);
    expect(_reports(), isEmpty);
  });
}
