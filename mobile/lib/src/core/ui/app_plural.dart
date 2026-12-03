/// Picks the form of a translated text that fits [count], in the Laravel choice format the server translations use:
/// `{1} one form|{2} two|[3,10] few|[11,*] many`. A segment with no selector takes the plain forms in order (the first
/// for one, the last for the rest). `{count}` in the picked form becomes [count]. A text with no `|` is returned as is.
String appPlural(String translated, int count) {
  final forms = translated.split('|');
  final plain = <String>[];
  String? picked;
  for (final form in forms) {
    final match = _selector.firstMatch(form);
    if (match == null) {
      plain.add(form);
      continue;
    }
    final body = form.substring(match.end).trimLeft();
    final exact = match.group(1);
    if (exact != null) {
      if (int.parse(exact) == count) picked ??= body;
    } else {
      final from = int.parse(match.group(2)!);
      final to = match.group(3) == '*' ? null : int.parse(match.group(3)!);
      if (count >= from && (to == null || count <= to)) picked ??= body;
    }
  }
  picked ??= plain.isEmpty ? forms.last : (count == 1 ? plain.first : plain.last);
  return picked.replaceAll('{count}', '$count');
}

final RegExp _selector = RegExp(r'^\s*(?:\{(\d+)\}|\[(\d+),(\d+|\*)\])');
