import 'package:intl/intl.dart';

/// Time today, month and day this year, else the full date, all in the reader's language.
String formatMomentPostedDateTime(String dateTimeStr, {String locale = 'en'}) {
  final now = DateTime.now();
  final dateTime = DateTime.parse(dateTimeStr);
  if (now.difference(dateTime).inDays == 0) {
    return DateFormat.Hm(locale).format(dateTime);
  }
  if (dateTime.year == now.year) {
    return DateFormat.MMMd(locale).add_Hm().format(dateTime);
  }
  return DateFormat.yMMMd(locale).add_Hm().format(dateTime);
}

/// The day of a moment or comment, in the reader's language and the language's own order.
String formatMomentDate(String dateTimeStr, {String locale = 'en'}) => DateFormat.yMMMMd(locale).format(DateTime.parse(dateTimeStr));
