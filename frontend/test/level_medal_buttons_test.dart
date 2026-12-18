import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// أزرار المستوى والوسام يجب أن تفتح شاشة المستويات فعليًا،
/// لا رسالة «قريبًا» ولا زرًا صامتًا.
void main() {
  test('level and medal buttons open LevelsPage', () {
    final profile =
        File('lib/pages/profile_page.dart').readAsStringSync();
    expect(profile, contains('onLevel: () {'));
    expect(profile, contains('onMedals: () {'));
    expect(profile, isNot(contains("onSoon('الأوسمة')")));
    expect('LevelsPage('.allMatches(profile).length, greaterThanOrEqualTo(2));

    final levels = File('lib/levels/levels_page.dart').readAsStringSync();
    // الشاشة تفتح بشكلها الكامل حتى لو تأخر الخادم.
    expect(levels, contains('_error != null && _ladder.isEmpty'));
    // كل شارة قابلة للضغط وتفتح تفاصيلها.
    expect(levels, contains('onTap: () => _badgeSheet(badge)'));

    final preview = File('web/preview/index.html').readAsStringSync();
    expect(preview, contains('data-goto="levels"'));
    expect(preview, contains("getElementById(el.getAttribute('data-goto'))"));
  });
}
