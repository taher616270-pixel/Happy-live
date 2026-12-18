/// Countries the app never shows, whatever the server or a package's table sends: the owner's standing rule is that Israel is not a country here
/// (Palestine is). Every country list, picker and flag passes through this one filter.
const List<String> kExcludedRegionIsos = ['IL'];

const List<String> _excludedIso3 = ['ISR'];
const List<String> _excludedDialCodes = ['972', '+972'];
const List<String> _excludedNames = ['israel', 'إسرائيل', 'اسرائيل'];

/// True when the country described by any of these is an excluded one.
bool isExcludedRegion({String? iso, String? name, String? nameEn, String? phoneCode}) {
  final code = (iso ?? '').trim().toUpperCase();
  if (kExcludedRegionIsos.contains(code) || _excludedIso3.contains(code)) return true;
  if (_excludedDialCodes.contains((phoneCode ?? '').trim())) return true;
  for (final n in [name, nameEn]) {
    final lower = (n ?? '').trim().toLowerCase();
    if (lower.isNotEmpty && _excludedNames.any(lower.contains)) return true;
  }
  return false;
}
