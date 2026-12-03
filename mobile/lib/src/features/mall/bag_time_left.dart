import 'dart:core';
// the core's index exports a FormatException of its own (a network error), so the language's is asked for by its prefix
import 'dart:core' as core;

import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall_strings.dart';

/// The texts of one unit of time: the plain one (a count of one, and every count a language gives no other form), then the forms a language with a
/// dual and a plural of its own writes (Arabic: "شهران", "3 أشهر", "11 شهرًا").
typedef _Unit = ({String plain, String two, String few, String many});

const _months = (plain: MallStrings.timeLeftMonths, two: MallStrings.timeLeftMonthsTwo, few: MallStrings.timeLeftMonthsFew, many: MallStrings.timeLeftMonthsMany);
const _days = (plain: MallStrings.timeLeftDays, two: MallStrings.timeLeftDaysTwo, few: MallStrings.timeLeftDaysFew, many: MallStrings.timeLeftDaysMany);
const _hours = (plain: MallStrings.timeLeftHours, two: MallStrings.timeLeftHoursTwo, few: MallStrings.timeLeftHoursFew, many: MallStrings.timeLeftHoursMany);
const _minutes = (plain: MallStrings.timeLeftMinutes, two: MallStrings.timeLeftMinutesTwo, few: MallStrings.timeLeftMinutesFew, many: MallStrings.timeLeftMinutesMany);

/// [count] of [unit] in the language of the app: the form the language's own plural rules give that count, or the plain text when the language
/// has no text for that form (a key a language does not translate reads back as itself).
String _written(_Unit unit, int count, {String arg = 'count'}) {
  final form = Intl.pluralLogic<String>(count, two: 'two', few: 'few', many: 'many', other: 'plain', locale: AppLanguage.code);
  final key = switch (form) {
    'two' => unit.two,
    'few' => unit.few,
    'many' => unit.many,
    _ => unit.plain,
  };
  final args = {arg: '$count'};
  final text = key.tr(namedArgs: args);
  return text == key.replaceAll('{$arg}', '$count') ? unit.plain.tr(namedArgs: args) : text;
}

/// The time a worn item has left, from the date its clock ends (`yyyy-MM-dd HH:mm:ss`, UTC, as the server sends it): its two largest units
/// ("14 mo 1 d", "3 h 5 min"), each one a text of the feature's own file so the language of the app writes it, with the form of its own count. A month
/// is 30 days. A date that is past, or less than a minute away, reads "0 min". A text that is not a date reads as nothing.
String getTimeDifference(String dateString) {
  final DateTime end;
  try {
    end = DateFormat('yyyy-MM-dd HH:mm:ss').parseUtc(dateString);
  } on core.FormatException {
    return '';
  }
  final left = end.difference(DateTime.now().toUtc());
  final units = left.isNegative
      ? const <(_Unit, int)>[]
      : [
          (_months, left.inDays ~/ 30),
          (_days, left.inDays % 30),
          (_hours, left.inHours % 24),
          (_minutes, left.inMinutes % 60),
        ].where((u) => u.$2 > 0).take(2).toList();
  if (units.isEmpty) return _written(_minutes, 0);
  return units.map((u) => _written(u.$1, u.$2)).join(' ');
}

const _wareDays = (plain: MallStrings.daysWithValue, two: MallStrings.timeLeftDaysTwo, few: MallStrings.daysWithValueFew, many: MallStrings.daysWithValueMany);

/// The length a ware lasts, in days ("7 days"), in the form its count takes in the language of the app (Arabic: "يومان", "7 أيام", "30 يومًا").
String daysOfAWare(int days) => _written(_wareDays, days, arg: 'days');
