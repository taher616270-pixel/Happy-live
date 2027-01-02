import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart' show AppErrorView;
import 'package:general/src/features/family/family.dart';

import 'family_walk_harness.dart';

/// A page of the families whose request failed shows the error with a way to ask again, and asking again loads it.
void main() {
  setUp(() => walkSetUp(familyId: 5));
  tearDown(walkTearDown);

  Future<void> check(WidgetTester t, Widget page, String path) async {
    answers.updateAll((_, __) => null);
    answers[path] = envelope(null, message: 'down', success: false);
    await pumpWalk(t, page);
    await settle(t);
    final error = find.byType(AppErrorView);
    expect(error, findsOneWidget);
    expect(t.widget<AppErrorView>(error).onRetry, isNotNull, reason: 'the error offers a retry');

    final before = sent.where((s) => s.call == path).length;
    t.widget<AppErrorView>(error).onRetry!();
    await settle(t);
    expect(sent.where((s) => s.call == path).length, greaterThan(before), reason: 'the retry asks the server again');
  }

  testWidgets('the page of a family', (t) => check(t, const FamilyScreen(familyId: '5'), 'GET /families/show/5'));

  testWidgets('the members of a family', (t) async {
    await check(t, const FamilyMemberPage(param: MemberFamilyParam(familyId: 5)), 'POST /families/getMembersList');
  });
}
