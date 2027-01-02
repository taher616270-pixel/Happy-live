import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart' show AppToast;
import 'package:general/src/features/family/family.dart';
import 'package:get_it/get_it.dart';

import 'family_walk_harness.dart';

/// What the server refuses is told as an error, never with the green tick of a success.
void main() {
  setUp(() {
    walkSetUp(familyId: 5);
    AppToast.resetForTest();
  });
  tearDown(walkTearDown);

  Finder inToast(IconData icon) => find.descendant(of: find.byKey(const ValueKey('app_toast_card')), matching: find.byIcon(icon));

  testWidgets('accepting a join request the server refuses shows an error toast', (t) async {
    answers['POST /families/take_action'] = envelope(null, message: 'family is full members', success: false);
    await pumpWalk(t, const FamilyRequestsPage(id: '5'));
    await settle(t);

    GetIt.instance<TakeActionBloc>().add(const FamilyTakeActionEvent(reqId: '1', status: '1', userId: '9', familyId: '5'));
    await settle(t);

    expect(sent.map((s) => s.call), contains('POST /families/take_action'));
    expect(inToast(Icons.error_rounded), findsOneWidget);
    expect(inToast(Icons.check_circle_rounded), findsNothing);

    await t.pump(const Duration(seconds: 5));
    await settle(t);
  });
}
