// How a notification says when it came: relative under a day, relative plus the date after it.
import 'dart:io';

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:intl/date_symbol_data_local.dart';

void main() {
  late Directory tmp;
  setUpAll(() async {
    await initializeDateFormatting('en');
    tmp = await Directory.systemTemp.createTemp('appgo_time_ago');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });
  tearDownAll(() async {
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });
  // Another test file may have left Arabic loaded; these expectations read the English keys.
  setUp(() => Localization.load(const Locale('en'), translations: Translations({})));
  final now = DateTime(2026, 11, 1, 12);

  test('under a minute is "Just now", and so is a time in the future', () {
    expect(appTimeAgo(now.subtract(const Duration(seconds: 20)), now: now), StringManager.timeJustNow);
    expect(appTimeAgo(now.add(const Duration(minutes: 3)), now: now), StringManager.timeJustNow);
  });

  test('minutes and hours carry the count and no date', () {
    final minutes = appTimeAgo(now.subtract(const Duration(minutes: 5)), now: now);
    expect(minutes, contains('5'));
    expect(minutes, contains('minutes'));
    expect(minutes, isNot(contains('·')));
    final hours = appTimeAgo(now.subtract(const Duration(hours: 3, minutes: 59)), now: now);
    expect(hours, contains('3'));
    expect(hours, contains('hours'));
  });

  test('a day or older adds the date after the days', () {
    final text = appTimeAgo(DateTime(2026, 10, 29, 11), now: now);
    expect(text, contains('3'));
    expect(text, contains('days'));
    expect(text, contains('·'));
    expect(text, contains('2026'));
  });

  test('23 hours is still hours; 25 hours is a day with its date', () {
    expect(appTimeAgo(now.subtract(const Duration(hours: 23)), now: now), isNot(contains('·')));
    final day = appTimeAgo(now.subtract(const Duration(hours: 25)), now: now);
    expect(day, contains('a day ago'));
    expect(day, contains('·'));
  });

  test('the server date is read as UTC and turned to local; a bare time of day is not read', () {
    final at = Methods.parseUtcToLocal('2026-10-29 10:00:00');
    expect(at, DateTime.utc(2026, 10, 29, 10).toLocal());
    expect(Methods.parseUtcToLocal('02:30:45 PM'), isNull);
    expect(Methods.parseUtcToLocal(''), isNull);
    expect(Methods.utcToLocal('02:30:45 PM'), '02:30:45 PM');
  });

  test('a language the panel serves that Flutter has no date data for still reads, in English digits and month', () async {
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'zz');
    addTearDown(() => Hive.box(KeysManager.USER_BOX).clear());
    final text = appTimeAgo(DateTime(2026, 10, 29, 11), now: now);
    expect(text, contains('2026'));
    expect(Methods.utcToLocal('2026-10-29 10:00:00', format: 'yyyy-MM-dd'), contains('2026'));
    expect(Methods.deviceZonedToText('2026-10-29 10:00:00', format: 'yyyy-MM-dd'), contains('2026'));
    expect(AppLanguage.dateLocale, 'en');
  });
}
