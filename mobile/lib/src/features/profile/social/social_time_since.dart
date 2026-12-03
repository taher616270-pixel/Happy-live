import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/profile_time.dart';

/// How long ago a visitor came, in words the language carries ("5 minutes ago", "2 days ago · date"). The visitors list already comes in the phone's
/// own zone (the app's `tz` header), so the time is read as it stands. Empty when there is none.
String timeDifference(String dateString, {DateTime? now}) {
  final at = ProfileTime.localWallClock(dateString);
  return at == null ? '' : appTimeAgo(at, now: now);
}
