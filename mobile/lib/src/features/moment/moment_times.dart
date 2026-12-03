import 'package:general/src/core/index.dart';

String timeAgo(DateTime dateTime) {
  final Duration difference = DateTime.now().difference(dateTime);
  if (difference.inSeconds < 60) {
    return '${difference.inSeconds} seconds ago';
  } else if (difference.inMinutes < 60) {
    return '${difference.inMinutes} minutes ago';
  } else if (difference.inHours < 24) {
    return '${difference.inHours} hours ago';
  } else if (difference.inDays < 7) {
    return '${difference.inDays} days ago';
  } else if (difference.inDays < 30) {
    return '${(difference.inDays / 7).floor()} weeks ago';
  } else if (difference.inDays < 365) {
    return '${(difference.inDays / 30).floor()} months ago';
  } else {
    return '${(difference.inDays / 365).floor()} years ago';
  }
}

/// Formats [date] in the app's current language, falling back to English
/// when intl has no data loaded yet for that locale (e.g. a language just
/// added to the panel).
String formatWithAppLanguage(String format, DateTime date) {
  try {
    return DateFormat(format, AppLanguage.code).format(date);
  } catch (_) {
    return DateFormat(format, AppLanguage.fallbackCode).format(date);
  }
}
