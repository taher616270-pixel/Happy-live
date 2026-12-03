/// The `tz` request header: the phone's UTC offset as `+03:00`. `timeZoneName` is an
/// abbreviation that means different things in different countries ("IST") or is not
/// a zone at all ("GMT+3"), and the server hands the header straight to PHP's timezone parser.
String timeZoneHeaderValue([Duration? offset]) {
  final value = offset ?? DateTime.now().timeZoneOffset;
  final minutes = value.inMinutes.abs();
  final hh = (minutes ~/ 60).toString().padLeft(2, '0');
  final mm = (minutes % 60).toString().padLeft(2, '0');
  return '${value.isNegative ? '-' : '+'}$hh:$mm';
}
