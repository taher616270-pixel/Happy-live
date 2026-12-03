/// Renders an experience figure the way a person reads it: a whole number
/// shows without ".0" ("8050", not "8050.0"); a real fraction keeps its digits.
/// Accepts the num/String shapes the API sends; anything else renders empty.
String formatExp(Object? value) {
  final num? n = value is num ? value : num.tryParse('${value ?? ''}'.trim());
  if (n == null) return '';
  if (n is double && (n.isNaN || n.isInfinite)) return '';
  return n == n.truncate() ? n.truncate().toString() : n.toString();
}
