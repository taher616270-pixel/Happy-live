// The Laravel-style plural picker, and the time label in Arabic where the days/hours/minutes have four forms.
import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:intl/date_symbol_data_local.dart';

void main() {
  const en = '{1} a day ago|{count} days ago';
  const ar = '{1} منذ يوم|{2} منذ يومين|[3,10] منذ {count} أيام|[11,*] منذ {count} يوم';

  test('English: one, then the rest', () {
    expect(appPlural(en, 1), 'a day ago');
    expect(appPlural(en, 2), '2 days ago');
    expect(appPlural(en, 100), '100 days ago');
  });

  test('Arabic: exact counts and ranges', () {
    expect(appPlural(ar, 1), 'منذ يوم');
    expect(appPlural(ar, 2), 'منذ يومين');
    expect(appPlural(ar, 3), 'منذ 3 أيام');
    expect(appPlural(ar, 10), 'منذ 10 أيام');
    expect(appPlural(ar, 11), 'منذ 11 يوم');
    expect(appPlural(ar, 100), 'منذ 100 يوم');
  });

  test('plain forms follow the order: first for one, last for the rest', () {
    expect(appPlural('one|many {count}', 1), 'one');
    expect(appPlural('one|many {count}', 5), 'many 5');
  });

  test('a text with no bar is returned with the count filled in', () {
    expect(appPlural('{count} left', 7), '7 left');
    expect(appPlural('done', 7), 'done');
  });

  group('appTimeAgo in Arabic', () {
    setUpAll(() async {
      await initializeDateFormatting('ar');
      Localization.load(const Locale('ar'), translations: Translations({
        StringManager.timeMinutesAgo: '{1} منذ دقيقة|{2} منذ دقيقتين|[3,10] منذ {count} دقائق|[11,*] منذ {count} دقيقة',
        StringManager.timeHoursAgo: '{1} منذ ساعة|{2} منذ ساعتين|[3,10] منذ {count} ساعات|[11,*] منذ {count} ساعة',
        StringManager.timeDaysAgo: '{1} منذ يوم|{2} منذ يومين|[3,10] منذ {count} أيام|[11,*] منذ {count} يوم',
      }));
    });
    // The localization is a static: leave it empty (keys read as their English text) for whoever runs next.
    tearDownAll(() => Localization.load(const Locale('en'), translations: Translations({})));
    final now = DateTime(2026, 11, 1, 12);

    test('minutes, hours, days', () {
      expect(appTimeAgo(now.subtract(const Duration(minutes: 2)), now: now), 'منذ دقيقتين');
      expect(appTimeAgo(now.subtract(const Duration(minutes: 5)), now: now), 'منذ 5 دقائق');
      expect(appTimeAgo(now.subtract(const Duration(hours: 2)), now: now), 'منذ ساعتين');
      expect(appTimeAgo(now.subtract(const Duration(hours: 3)), now: now), 'منذ 3 ساعات');
      expect(appTimeAgo(now.subtract(const Duration(days: 3)), now: now), startsWith('منذ 3 أيام · '));
      expect(appTimeAgo(now.subtract(const Duration(days: 2)), now: now), startsWith('منذ يومين · '));
    });
  });
}
