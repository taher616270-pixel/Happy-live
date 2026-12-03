import 'package:general/src/core/index.dart';
import 'package:intl/intl.dart' as intl;

/// How long ago [at] was, for a notification or a feed line: "Just now", "5 minutes ago", "3 hours ago", "2 days ago".
/// Past a day the date follows it ("2 days ago · Oct 29, 2026"). A time in the future reads as "Just now".
String appTimeAgo(DateTime at, {DateTime? now}) {
  final diff = (now ?? DateTime.now()).difference(at);
  if (diff.inMinutes < 1) return StringManager.timeJustNow.tr();
  if (diff.inHours < 1) {
    return appPlural(StringManager.timeMinutesAgo.tr(), diff.inMinutes);
  }
  if (diff.inDays < 1) {
    return appPlural(StringManager.timeHoursAgo.tr(), diff.inHours);
  }
  final ago = appPlural(StringManager.timeDaysAgo.tr(), diff.inDays);
  return '$ago · ${intl.DateFormat.yMMMd(AppLanguage.dateLocale).format(at)}';
}
