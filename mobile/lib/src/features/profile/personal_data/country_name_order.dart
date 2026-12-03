/// The order of a country list: alphabetical by the name the person reads, letters that differ only by a mark counting as the same letter
/// (an Arabic alef with a hamza or a madda is an alef, a Latin letter with an accent is the letter), so "آيسلندا" does not jump ahead of
/// "أذربيجان" and "Åland" sits with the A's.
const Map<String, String> _folded = {
  'أ': 'ا', 'إ': 'ا', 'آ': 'ا', 'ٱ': 'ا', 'ى': 'ي', 'ئ': 'ي', 'ؤ': 'و', 'ة': 'ه',
  'á': 'a', 'à': 'a', 'â': 'a', 'ä': 'a', 'ã': 'a', 'å': 'a', 'ç': 'c', 'é': 'e', 'è': 'e', 'ê': 'e', 'ë': 'e',
  'í': 'i', 'î': 'i', 'ï': 'i', 'ñ': 'n', 'ó': 'o', 'ô': 'o', 'ö': 'o', 'õ': 'o', 'ú': 'u', 'û': 'u', 'ü': 'u', 'ý': 'y',
};

final RegExp _marks = RegExp('[\u064B-\u065F\u0670\u0640]');

String countryNameSortKey(String name) {
  final lower = name.trim().toLowerCase().replaceAll(_marks, '');
  final out = StringBuffer();
  for (final rune in lower.runes) {
    final ch = String.fromCharCode(rune);
    out.write(_folded[ch] ?? ch);
  }
  return out.toString();
}

/// [countries] ordered by [nameOf] (a copy; the list that came in stays as it is).
List<T> sortedByCountryName<T>(Iterable<T> countries, String Function(T) nameOf) {
  final keyed = [for (final c in countries) MapEntry(countryNameSortKey(nameOf(c)), c)];
  keyed.sort((a, b) => a.key.compareTo(b.key));
  return [for (final e in keyed) e.value];
}
