import 'package:country_flags/country_flags.dart';

/// True when an ISO code is not a country flag code (for example, a region
/// aggregate). Unknown/missing codes are left visible so server-provided
/// country entries are not silently removed.
bool isExcludedRegion({
  String? iso,
  String? name,
  String? nameEn,
  String? phoneCode,
}) {
  final code = iso?.trim().toUpperCase() ?? '';
  if (code.isEmpty) return false;
  return FlagCode.fromCountryCode(code) == null;
}
