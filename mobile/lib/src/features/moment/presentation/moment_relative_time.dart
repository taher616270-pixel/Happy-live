import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/presentation/moment_posted_time.dart';

/// How long ago a moment was posted, in the reader's language: "5 min ago", "3 h ago", "2 d ago", then the day itself.
/// Arabic counts in four shapes (one: "منذ دقيقة", two: "منذ دقيقتين", 3 to 10: "منذ 5 دقائق", the rest: "منذ 12 دقيقة"), so it picks its own key.
String momentRelativeTime(String createdAt, {required String locale, DateTime? now}) {
  final DateTime? at = DateTime.tryParse(createdAt)?.toLocal();
  if (at == null) return '';
  final Duration ago = (now ?? DateTime.now()).difference(at);
  if (ago.inMinutes < 1) return MomentStrings.justNow.tr();
  if (ago.inMinutes < 60) return _count(ago.inMinutes, locale, MomentStrings.minuteAgoOne, MomentStrings.minutesAgoTwo, MomentStrings.minutesAgoFew, MomentStrings.minutesAgo);
  if (ago.inHours < 24) return _count(ago.inHours, locale, MomentStrings.hourAgoOne, MomentStrings.hoursAgoTwo, MomentStrings.hoursAgoFew, MomentStrings.hoursAgo);
  if (ago.inDays < 7) return _count(ago.inDays, locale, MomentStrings.dayAgoOne, MomentStrings.daysAgoTwo, MomentStrings.daysAgoFew, MomentStrings.daysAgo);
  return formatMomentDate(createdAt, locale: locale);
}

String _count(int n, String locale, String one, String two, String few, String many) {
  if (locale != 'ar') return many.tr(namedArgs: {'count': '$n'});
  if (n == 1) return one.tr();
  if (n == 2) return two.tr();
  return (n <= 10 ? few : many).tr(namedArgs: {'count': '$n'});
}
