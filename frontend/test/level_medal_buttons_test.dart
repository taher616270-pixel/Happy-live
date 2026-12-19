import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// أزرار المستوى والوسام يجب أن تفتح شاشة المستويات فعليًا،
/// لا رسالة «قريبًا» ولا زرًا صامتًا.
void main() {
  test('level and medal buttons open LevelsPage', () {
    final profile =
        File('lib/profile/profile_page.dart').readAsStringSync();
    expect(profile, contains('onLevel: () {'));
    expect(profile, contains('onMedals: () {'));
    expect(profile, isNot(contains("onSoon('الأوسمة')")));
    expect('LevelsPage('.allMatches(profile).length, greaterThanOrEqualTo(2));

    final levels = File('lib/levels/levels_page.dart').readAsStringSync();
    // شكل levels 2.22.1 الأصلي: الثراء والجاذبية منفصلان، جدول أيقونات
    // المستوى، وحالة فارغة أصلية — لا بيانات وهمية عند تأخر الخادم.
    expect(levels, contains("Tab(text: 'الثراء')"));
    expect(levels, contains("Tab(text: 'الجاذبية')"));
    expect(levels, contains("'أيقونات المستوى'"));
    expect(levels, contains("'لا توجد مستويات متاحة'"));
    expect(levels, contains("'/user-levels'"));
    expect(levels, contains("'/levels/badges'"));
    expect(levels, isNot(contains('i * i * 100')));

    final mall = File('lib/mall/mall_page.dart').readAsStringSync();
    // أسماء mall 2.1.136 الأصلية، ولا بقايا أسماء قديمة.
    for (final name in [
      'فقاعات الدردشة',
      'إطارات',
      'دخول',
      'إطار الملف الشخصي',
      'الوابل',
      'حقيبتي',
      'المتجر',
    ]) {
      expect(mall, contains(name));
    }
    for (final old in ['الحقيبة', 'دخوليات', 'بانر الدخول', 'بطاقة الملف']) {
      expect(mall, isNot(contains(old)));
    }

    final nav =
        File('lib/widgets/custom_bottom_nav.dart').readAsStringSync();
    // شريط صورة طاهر: حفلة/مباشر/اللحظات/فيديوهات/دردشة/أنا.
    expect(nav, contains("'حفلة'"));
    expect(nav, contains("'مباشر'"));
    expect(nav, contains("'دردشة'"));
    expect(nav, contains("'أنا'"));
    expect(nav, isNot(contains('الخاص بي')));

    final preview = File('web/preview/index.html').readAsStringSync();
    expect(preview, contains('data-goto="levels"'));
    expect(preview, contains("getElementById(el.getAttribute('data-goto'))"));
  });
}
