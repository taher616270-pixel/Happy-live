/// Prices arrive as int, numeric string or double depending on the endpoint. A numeric 0 is a genuine "free"; anything that is not a
/// number, or is negative, is "unknown" (null) - never free.
int? parseVipPrice(Object? raw) {
  if (raw == null) return null;
  final num? value =
      raw is num ? raw : num.tryParse(raw.toString().replaceAll(',', '').trim());
  if (value == null || value < 0) return null;
  return value.ceil();
}
