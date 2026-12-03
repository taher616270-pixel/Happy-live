import 'package:general/src/core/utils/app_num.dart';

/// Prices arrive as int, numeric string or double depending on the endpoint. A numeric 0 is a genuine "free"; anything that is not a
/// number, or is negative, is "unknown" (null) - never free.
int? parsePrice(Object? raw) {
  if (raw == null) return null;
  final text = raw is String ? raw.replaceAll(',', '').trim() : raw;
  // The whole part is read exactly (a price past 2^53 would lose units through a double); a fraction rounds up.
  final whole = AppNum.toInt64OrNull(text);
  if (whole == null) return null;
  final num? approx = text is num ? text : num.tryParse('$text');
  if (approx != null && approx < 0) return null;
  if (approx is double && approx.isFinite && approx != approx.truncateToDouble() && whole < 9007199254740991) return whole + 1;
  return whole;
}
